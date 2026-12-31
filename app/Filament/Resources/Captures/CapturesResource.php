<?php

namespace App\Filament\Resources\Captures;

use App\Filament\MasterResource;
use App\Models\LabTask;
use App\Services\Results;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CapturesResource extends MasterResource
{
    protected static ?string $model = LabTask::class;

    protected static ?string $slug = 'captura';

    protected static ?string $modelLabel = 'Captura de resultados';

    protected static ?string $pluralModelLabel = 'Captura de resultados';

    protected static string|\UnitEnum|null $navigationGroup = 'Resultados';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-pencil-square';

    protected static ?int $navigationSort = 30;

    protected const string PERMISSION = 'results.capture';

    protected const string REVIEW = 'results.supervise';

    public static function getPages(): array
    {
        return ['index' => Pages\ListCaptures::route('/'), 'capture' => Pages\Capture::route('/{task}/captura')];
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
        $q->whereStatus('En proceso');
        if (! static::context()->allows('results.supervise')) {
            $q->where('assignee_id', auth()->id());
        }

        return $q->with(['currentResult.locker', 'order.patient']);
    }

    protected static function columns(): array
    {
        return [TextColumn::make('order.number')->label('Orden'), TextColumn::make('order.patient.number')->label('Expediente'), TextColumn::make('name')->label('Examen')->searchable(), TextColumn::make('assignee.name')->label('Responsable'), TextColumn::make('currentResult.status')->label('Resultado'), TextColumn::make('currentResult.locker.name')->label('En edición por')->formatStateUsing(fn ($state, $record) => $record->currentResult->busy() ? $state : 'Disponible'), TextColumn::make('currentResult.updated_at')->label('Actualizado')->dateTime()];
    }

    protected static function actions(): array
    {
        return [
            Action::make('capture')->label('Capturar')->url(fn ($record) => static::getUrl('capture', ['task' => $record->id]))->visible(fn ($record) => ! $record->currentResult?->busy() || $record->currentResult->locked_by === auth()->id()),
            Action::make('unlock')->label('Desbloquear')->visible(fn ($record) => static::context()->allows('results.supervise') && $record->currentResult?->busy())->schema([TextInput::make('reason')->label('Motivo')->required()])->action(fn ($record, array $data) => static::applyChange(fn () => app(Results::class)->unlock($record->currentResult->id, $data['reason'])))];
    }
}
