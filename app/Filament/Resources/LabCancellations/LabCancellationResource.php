<?php

namespace App\Filament\Resources\LabCancellations;

use App\Filament\MasterResource;
use App\Models\LabCancellation;
use App\Models\LabTask;
use App\Models\User;
use App\Services\LabWorkflow;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LabCancellationResource extends MasterResource
{
    protected static ?string $model = LabCancellation::class;

    protected static ?string $slug = 'anulaciones';

    protected static ?string $modelLabel = 'Anulación';

    protected static ?string $pluralModelLabel = 'Anulaciones';

    protected static string|\UnitEnum|null $navigationGroup = 'Recepción';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-x-circle';

    protected static ?int $navigationSort = 26;

    protected const string PERMISSION = 'orders.approve';

    public static function getPages(): array
    {
        return ['index' => Pages\ListLabCancellations::route('/')];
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

    protected const string REVIEW = 'orders.cancel';

    protected static function columns(): array
    {
        return [TextColumn::make('order.number')->label('Orden'), TextColumn::make('lab_task_id')->label('Examen')->formatStateUsing(fn ($state) => LabTask::find($state)?->name)->placeholder('Orden completa'), TextColumn::make('reason')->label('Motivo'), TextColumn::make('resolution')->label('Ajuste solicitado'), TextColumn::make('creator_id')->label('Solicitante')->formatStateUsing(fn ($state) => User::find($state)?->name), TextColumn::make('approved_at')->label('Autorización')->dateTime()];
    }

    protected static function actions(): array
    {
        return [Action::make('approve')->label('Autorizar')->requiresConfirmation()->visible(fn ($record) => static::context()->allows('orders.approve') && ! $record->approved_at && $record->creator_id !== auth()->id())->action(fn ($record) => static::applyChange(fn () => app(LabWorkflow::class)->approve($record->id)))];
    }
}
