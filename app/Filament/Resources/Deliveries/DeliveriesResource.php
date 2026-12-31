<?php

namespace App\Filament\Resources\Deliveries;

use App\Filament\MasterResource;
use App\Models\ReportDelivery;
use App\Services\Reception;
use App\Services\Reports;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DeliveriesResource extends MasterResource
{
    protected static ?string $model = ReportDelivery::class;

    protected static ?string $slug = 'entregas';

    protected static ?string $modelLabel = 'Entregas y avisos';

    protected static ?string $pluralModelLabel = 'Entregas y avisos';

    protected static string|\UnitEnum|null $navigationGroup = 'Resultados';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    protected static ?int $navigationSort = 35;

    protected const string PERMISSION = 'reports.deliver';

    protected const string REVIEW = '';

    public static function getPages(): array
    {
        return ['index' => Pages\ListDeliveries::route('/')];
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

        return $q;
    }

    protected static function columns(): array
    {
        return [TextColumn::make('report.number')->label('Informe')->formatStateUsing(fn ($record) => $record->report->code()), TextColumn::make('recipient.kind')->label('Destinatario')->getStateUsing(fn ($record) => $record->recipient['kind'].' '.($record->recipient['name'] ?? $record->recipient['email'] ?? '')), TextColumn::make('channel')->label('Canal')->formatStateUsing(fn ($state) => Reception::CHANNELS[$state]), TextColumn::make('created_at')->label('Entrega')->dateTime(), TextColumn::make('notice_required_at')->label('Aviso requerido')->dateTime(), TextColumn::make('notified_at')->label('Aviso registrado')->dateTime()];
    }

    protected static function actions(): array
    {
        return [Action::make('notice')->label('Confirmar aviso realizado')->requiresConfirmation()->visible(fn ($record) => $record->notice_required_at && ! $record->notified_at)->action(fn ($record) => static::applyChange(fn () => app(Reports::class)->notified($record->id)))];
    }
}
