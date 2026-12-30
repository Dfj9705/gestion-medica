<?php

namespace App\Filament\Resources\LabOrders;

use App\Filament\MasterResource;
use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\ExamProfile;
use App\Models\LabOrder;
use App\Models\Patient;
use App\Models\Physician;
use App\Services\LabPrint;
use App\Services\LabWorkflow;
use App\Services\Reception;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class LabOrderResource extends MasterResource
{
    protected static ?string $model = LabOrder::class;

    protected static ?string $slug = 'ordenes';

    protected static ?string $modelLabel = 'Orden';

    protected static ?string $pluralModelLabel = 'Órdenes';

    protected static string|\UnitEnum|null $navigationGroup = 'Recepción';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?int $navigationSort = 22;

    protected const string PERMISSION = 'orders.manage';

    public static function getPages(): array
    {
        return ['index' => Pages\ListLabOrders::route('/')];
    }

    public static function getEloquentQuery(): Builder
    {
        $q = parent::getEloquentQuery()->where('branch_id', static::context()->site->id);
        if (! static::context()->allows('orders.resume')) {
            $q->where(fn ($b) => $b->whereNotNull('number')->orWhere('creator_id', auth()->id()));
        }

        return $q;
    }

    protected static function preset(Model $record): array
    {
        return $record->input + ['revision' => $record->revision];
    }

    protected static function editable(Model $record): bool
    {
        return ! $record->number;
    }

    protected static function saveItem(array $data, ?Model $record): void
    {
        app(Reception::class)->draft($data, $record?->id);
    }

    protected static function fields(): array
    {
        $org = static::org();
        $site = static::context()->site;
        $exams = Exam::forOrg($org)->whereActive(true)->pluck('name', 'id');

        return [
            Hidden::make('revision'),
            Select::make('patient_id')->label('Paciente')->required()->searchable()->getSearchResultsUsing(fn (string $search) => Patient::forOrg($org)->whereNull('merged_into')->where(fn ($q) => $q->where('name', 'like', "%$search%")->orWhere('surname', 'like', "%$search%")->orWhere('number', 'like', "%$search%"))->limit(40)->get()->mapWithKeys(fn ($p) => [$p->id => "$p->number · $p->name $p->surname"]))->getOptionLabelUsing(function ($value) use ($org) {
                $p = Patient::forOrg($org)->find($value);

                return $p ? "$p->number · $p->name $p->surname" : null;
            }),
            Select::make('physician_id')->label('Médico referente')->searchable()->options(Physician::forOrg($org)->whereActive(true)->whereHas('branches', fn ($q) => $q->whereKey($site->id))->pluck('name', 'id')),
            Select::make('priority')->label('Prioridad')->options(Reception::PRIORITY)->required()->default(3),
            Select::make('exams')->label('Exámenes')->multiple()->options(ExamCategory::forOrg($org)->whereActive(true)->with('exams')->get()->mapWithKeys(fn ($c) => [$c->name => $c->exams->where('active', true)->pluck('name', 'id')->all()])->all()),
            Select::make('profiles')->label('Perfiles')->multiple()->options(ExamProfile::forOrg($org)->whereActive(true)->pluck('name', 'id')),
            Select::make('mode')->label('Tarifa')->default('auto')->options(['auto' => 'Automática', 'regular' => 'Ordinaria', 'special' => 'Especial'])->visible(static::context()->allows('rates.override')),
            TextInput::make('reason')->label('Motivo del cambio de tarifa')->visible(static::context()->allows('rates.override')),
            Repeater::make('recipients')->label('Destinatarios')->defaultItems(0)->schema([
                Select::make('kind')->label('Destinatario')->options(array_combine($k = ['Paciente', 'Médico', 'Clínica', 'Tercero'], $k))->required(),
                TextInput::make('name')->label('Nombre de clínica o tercero'),
                TextInput::make('identity')->label('Identificación del tercero'), TextInput::make('authorization')->label('Autorización del tercero'),
                Select::make('channels')->label('Canales')->multiple()->required()->options(array_intersect_key(Reception::CHANNELS, array_flip(Reception::settings($site)['channels']))),
                TextInput::make('email')->label('Correo electrónico')->email()])->columns(2),
            Repeater::make('discounts')->label('Descuentos')->visible(static::context()->allows('orders.discount'))->defaultItems(0)->schema([
                Select::make('exam_id')->label('Examen')->placeholder('General')->options($exams)->searchable(),
                Select::make('kind')->label('Tipo')->options(['fixed' => 'Quetzales', 'percent' => 'Porcentaje'])->required(),
                TextInput::make('value')->label('Valor')->numeric()->required(), TextInput::make('reason')->label('Motivo')->required()])->columns(2)];
    }

    protected static function columns(): array
    {
        return [
            TextColumn::make('number')->label('Orden')->placeholder('Sin número')->searchable(),
            TextColumn::make('patient.name')->label('Paciente')->formatStateUsing(fn ($record) => $record->patient->name.' '.$record->patient->surname)->searchable(),
            TextColumn::make('priority')->label('Prioridad')->formatStateUsing(fn ($state) => Reception::PRIORITY[$state]),
            TextColumn::make('status')->label('Estado'), TextColumn::make('payment')->label('Pago'), TextColumn::make('quote.total')->label('Total')->prefix('Q '), TextColumn::make('confirmed_at')->label('Confirmada')->dateTime()];
    }

    protected static function actions(): array
    {
        return [
            Action::make('preview')->label('Revisar y confirmar')->visible(fn ($record) => ! $record->number)->fillForm(function ($record) {
                try {
                    $q = app(Reception::class)->preview($record);
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title($e->validator->errors()->first())->send();

                    return ['detail' => $e->validator->errors()->first()];
                }

                return ['revision' => $record->revision, 'expected' => $q['total'], 'detail' => collect($q['lines'])->map(fn ($l) => $l['code'].' · '.($l['included'] ? 'Incluido' : ($l['special'] ? 'Especial' : 'Ordinaria')).' Q '.$l['price'])->concat(collect($q['packages'])->filter(fn ($p) => isset($p['price']))->map(fn ($p) => $p['code'].' Q '.$p['price']))->implode("\n")."\nSubtotal Q ".$q['subtotal']."\nTotal Q ".$q['total']];
            })->schema([Textarea::make('detail')->label('Detalle')->rows(7)->disabled(), Hidden::make('revision')->required(), Hidden::make('expected')->required()])->modalSubmitActionLabel('Confirmar orden')->action(fn ($record, array $data) => static::applyChange(fn () => app(Reception::class)->confirm($record->id, $data['revision'], $data['expected']))),
            Action::make('receipt')->label('Comprobante')->visible(fn ($record) => $record->number !== null)->action(fn ($record) => app(LabPrint::class)->receipt($record)),
            Action::make('cancel')->label('Anular')->visible(fn ($record) => static::context()->allows('orders.cancel') && $record->number && $record->status !== 'Cancelada')->schema(fn ($record) => [
                Select::make('lab_task_id')->label('Examen')->placeholder('Orden completa')->options($record->tasks()->where('status', '!=', 'Anulado')->pluck('name', 'id')),
                TextInput::make('reason')->label('Motivo')->required(), Select::make('resolution')->label('Ajuste solicitado para pagos')->options(['Devolución' => 'Devolución', 'Saldo a favor' => 'Saldo a favor'])])->action(fn ($record, array $data) => static::applyChange(fn () => app(LabWorkflow::class)->cancel($record->id, $data)))];
    }
}
