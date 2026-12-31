<?php

namespace App\Filament\Resources\LabSamples;

use App\Filament\MasterResource;
use App\Models\Branch;
use App\Models\LabSample;
use App\Models\LabTask;
use App\Services\LabPrint;
use App\Services\LabWorkflow;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LabSampleResource extends MasterResource
{
    protected static ?string $model = LabSample::class;

    protected static ?string $slug = 'muestras-orden';

    protected static ?string $modelLabel = 'Muestra';

    protected static ?string $pluralModelLabel = 'Muestras de órdenes';

    protected static string|\UnitEnum|null $navigationGroup = 'Recepción';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-beaker';

    protected static ?int $navigationSort = 23;

    protected const string PERMISSION = 'samples.manage';

    public static function getPages(): array
    {
        return ['index' => Pages\ListLabSamples::route('/')];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('branch_id', static::context()->site->id);
    }

    protected static function editable(Model $record): bool
    {
        return false;
    }

    protected static function creatable(): bool
    {
        return false;
    }

    protected static function columns(): array
    {
        return [TextColumn::make('number')->label('Muestra')->searchable(), TextColumn::make('order.number')->label('Orden'), TextColumn::make('order.patient.number')->label('Expediente'), TextColumn::make('additional_task_id')->label('Adicional para')->formatStateUsing(fn ($state) => LabTask::find($state)?->name), TextColumn::make('type')->label('Tipo'), TextColumn::make('status')->label('Estado'), TextColumn::make('created_at')->label('Creación')->dateTime()];
    }

    protected static function actions(): array
    {
        $actions = [Action::make('label')->label('Etiqueta')->action(fn ($record) => app(LabPrint::class)->label($record)), Action::make('history')->label('Historial')->modalContent(fn ($record) => view('panel.lab-history', ['record' => $record]))->modalSubmitAction(false)];
        foreach (['Agregar' => ['Pendiente', 'Recolectada', 'Recibida'], 'Procesada' => ['Recibida'], 'Recolectada' => ['Pendiente'], 'Recibida' => ['Recolectada'], 'Rechazada' => ['Recolectada', 'Recibida'], 'En traslado' => ['Recolectada', 'Recibida'], 'Separar' => ['Pendiente']] as $action => $states) {
            $actions[] = Action::make(str_replace(' ', '', $action))->label($action)->visible(fn ($record) => in_array($record->status, $states) && (! $record->additional_task_id || ! in_array($action, ['Agregar', 'Separar'])))->requiresConfirmation()->schema(fn ($record) => match ($action) {
                'Rechazada' => [TextInput::make('reason')->label('Motivo')->required()],
                'En traslado' => [Select::make('destination_id')->label('Destino')->required()->options(Branch::operational()->whereKeyNot(static::context()->site->id)->whereHas('brand', fn ($q) => $q->whereOrganizationId(static::org()))->get()->filter(fn ($b) => $b->enabled('laboratory'))->pluck('name', 'id'))],
                'Agregar' => [Select::make('task_id')->label('Examen para muestra adicional')->required()->options($record->tasks()->whereIn('status', ['Pendiente', 'En proceso'])->pluck('name', 'id'))],
                'Separar' => [Select::make('task_id')->label('Examen para nueva muestra')->required()->options($record->tasks()->whereStatus('Pendiente')->pluck('name', 'id'))],default => []
            })
                ->action(fn ($record, array $data) => static::applyChange(fn () => app(LabWorkflow::class)->sample($record->id, $action, $data)));
        }

        return $actions;
    }
}
