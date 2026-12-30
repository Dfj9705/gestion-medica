<?php

namespace App\Filament\Resources\SpecimenTypes;

use App\Filament\MasterResource;
use App\Models\SpecimenType;
use App\Services\Catalog;
use Filament\Tables\Filters\TernaryFilter;
use Illuminate\Database\Eloquent\Model;

class SpecimenTypeResource extends MasterResource
{
    protected static ?string $model = SpecimenType::class;

    protected static ?string $slug = 'muestras';

    protected static ?string $modelLabel = 'Tipo de muestra';

    protected static ?string $pluralModelLabel = 'Tipos de muestra';

    protected static string|\UnitEnum|null $navigationGroup = 'Catálogo clínico';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-beaker';

    protected static ?int $navigationSort = 15;

    protected const string PERMISSION = 'catalog.manage';

    public static function getPages(): array
    {
        return ['index' => Pages\ListSpecimenTypes::route('/')];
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
