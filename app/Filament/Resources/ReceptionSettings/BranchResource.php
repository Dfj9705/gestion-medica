<?php

namespace App\Filament\Resources\ReceptionSettings;

use App\Filament\MasterResource;
use App\Models\Branch;
use App\Services\Reception;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BranchResource extends MasterResource
{
    protected static ?string $model = Branch::class;

    protected static ?string $slug = 'configuracion-recepcion';

    protected static ?string $modelLabel = 'Configuración';

    protected static ?string $pluralModelLabel = 'Configuración de recepción';

    protected static string|\UnitEnum|null $navigationGroup = 'Recepción';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?int $navigationSort = 27;

    protected const string PERMISSION = 'orders.settings';

    public static function getPages(): array
    {
        return ['index' => Pages\ListReceptionSettings::route('/')];
    }

    public static function getEloquentQuery(): Builder
    {
        abort_unless(static::canViewAny(), 403);

        return Branch::whereKey(static::context()->site->id);
    }

    protected static function creatable(): bool
    {
        return false;
    }

    protected static function columns(): array
    {
        return [TextColumn::make('name')->label('Sucursal')];
    }

    protected static function preset(Model $record): array
    {
        return Reception::settings($record);
    }

    protected static function fields(): array
    {
        return [Select::make('channels')->label('Canales')->multiple()->required()->options(Reception::CHANNELS), Select::make('format')->label('Comprobante')->options(['letter' => 'Carta', 'ticket' => 'Ticket de 80 mm'])->required(), Select::make('label')->label('Etiqueta')->options(['both' => 'Ambos', 'bar' => 'Código de barras', 'qr' => 'QR'])->required()];
    }

    protected static function saveItem(array $data, ?Model $record): void
    {
        app(Reception::class)->configure($data);
    }
}
