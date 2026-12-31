<?php

namespace App\Filament\Resources\LabTransfers;

use App\Filament\MasterResource;
use App\Models\Branch;
use App\Models\LabTransfer;
use App\Models\User;
use App\Services\LabWorkflow;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LabTransferResource extends MasterResource
{
    protected static ?string $model = LabTransfer::class;

    protected static ?string $slug = 'traslados';

    protected static ?string $modelLabel = 'Traslado';

    protected static ?string $pluralModelLabel = 'Traslados';

    protected static string|\UnitEnum|null $navigationGroup = 'Recepción';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?int $navigationSort = 25;

    protected const string PERMISSION = 'samples.manage';

    public static function getPages(): array
    {
        return ['index' => Pages\ListLabTransfers::route('/')];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where(fn ($q) => $q->where('branch_id', static::context()->site->id)->orWhere('destination_id', static::context()->site->id));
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
        return [TextColumn::make('sample.number')->label('Muestra'), TextColumn::make('branch_id')->label('Origen')->formatStateUsing(fn ($state) => Branch::find($state)?->name), TextColumn::make('destination_id')->label('Destino')->formatStateUsing(fn ($state) => Branch::find($state)?->name), TextColumn::make('sender_id')->label('Remitente')->formatStateUsing(fn ($state) => User::find($state)?->name), TextColumn::make('created_at')->label('Despacho')->dateTime(), TextColumn::make('receiver_id')->label('Recibió')->formatStateUsing(fn ($state) => User::find($state)?->name), TextColumn::make('received_at')->label('Recepción')->dateTime()];
    }

    protected static function actions(): array
    {
        return [Action::make('receive')->label('Recibir')->requiresConfirmation()->visible(fn ($record) => ! $record->received_at && $record->destination_id === static::context()->site->id && $record->sample->status === 'En traslado')->action(fn ($record) => static::applyChange(fn () => app(LabWorkflow::class)->receive($record->id)))];
    }
}
