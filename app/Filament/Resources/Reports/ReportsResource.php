<?php

namespace App\Filament\Resources\Reports;

use App\Filament\MasterResource;
use App\Models\ClinicalReport;
use App\Models\ClinicalResult;
use App\Services\Reception;
use App\Services\Reports;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ReportsResource extends MasterResource
{
    protected static ?string $model = ClinicalReport::class;

    protected static ?string $slug = 'informes';

    protected static ?string $modelLabel = 'Informes';

    protected static ?string $pluralModelLabel = 'Informes';

    protected static string|\UnitEnum|null $navigationGroup = 'Resultados';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?int $navigationSort = 32;

    protected const string PERMISSION = 'reports.deliver';

    protected const string REVIEW = '';

    public static function getPages(): array
    {
        return ['index' => Pages\ListReports::route('/')];
    }

    protected static function editable(Model $record): bool
    {
        return false;
    }

    protected static function creatable(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $q = parent::getEloquentQuery()->where('branch_id', static::context()->site->id);

        return $q->with('order.patient');
    }

    protected static function columns(): array
    {
        return [TextColumn::make('number')->label('Informe')->formatStateUsing(fn ($record) => $record->code())->searchable(), TextColumn::make('order.number')->label('Orden'), TextColumn::make('order.patient.number')->label('Expediente'), TextColumn::make('order.payment')->label('Pago'), TextColumn::make('created_at')->label('Emisión')->dateTime(), TextColumn::make('revoked_at')->label('Revocación')->dateTime()];
    }

    protected static function actions(): array
    {
        $available = fn ($record) => ! $record->revoked_at && $record->order->deliverable();

        return [
            Action::make('pdf')->label('Descargar PDF')->visible($available)->action(fn ($record) => app(Reports::class)->download($record->id)),
            Action::make('original')->label('Originales')->visible($available)->schema(function ($record) {
                $files = [];
                foreach (ClinicalResult::whereKey($record->result_ids)->get() as $r) {
                    foreach ($r->payload['values'] as $i => $row) {
                        if (isset($row['file'])) {
                            $files[$row['file']] = $r->definition['name'].' · '.$r->definition['parameters'][$i]['name'];
                        }
                    }
                }

                return [Select::make('file')->label('Archivo original')->required()->options($files)];
            })->action(fn ($record, array $data) => app(Reports::class)->download($record->id, (int) $data['file'])),
            Action::make('deliver')->label('Registrar entrega')->visible($available)->schema(fn ($record) => [Select::make('index')->label('Destinatario')->required()->options(collect($record->order->input['recipients'])->map(fn ($r) => $r['kind'].' '.($r['name'] ?? $r['email'] ?? ''))->all()), Select::make('channel')->label('Canal utilizado')->required()->options(Reception::CHANNELS)])->action(fn ($record, array $data) => static::applyChange(fn () => app(Reports::class)->deliver($record->id, (int) $data['index'], $data['channel'])))];
    }
}
