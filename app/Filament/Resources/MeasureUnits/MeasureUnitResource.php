<?php

namespace App\Filament\Resources\MeasureUnits;

use App\Filament\MasterResource;
use App\Models\MeasureUnit;
use App\Services\Catalog;
use Filament\Tables\Filters\TernaryFilter;
use Illuminate\Database\Eloquent\Model;

class MeasureUnitResource extends MasterResource
{
    protected static ?string $model = MeasureUnit::class;

    protected static ?string $slug = 'unidades';

    protected static ?string $modelLabel = 'Unidad';

    protected static ?string $pluralModelLabel = 'Unidades';

    protected static string|\UnitEnum|null $navigationGroup = 'Catálogo clínico';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static ?int $navigationSort = 16;

    protected const string PERMISSION = 'catalog.manage';

    public static function getPages(): array
    {
        return ['index' => Pages\ListMeasureUnits::route('/')];
    }

    protected static function saveItem(array $data, ?Model $record): void
    {
        app(Catalog::class)->save(static::$model, $data, $record?->id);
    }

    protected static function filters(): array
    {
        return [TernaryFilter::make('active')->label('Activo')];
    }
}
