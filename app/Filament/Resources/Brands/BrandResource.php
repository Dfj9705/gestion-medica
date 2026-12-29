<?php

namespace App\Filament\Resources\Brands;

use App\Filament\Resources\Organizations\OrganizationResource;
use App\Filament\StructureResource;
use App\Models\Brand;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;

class BrandResource extends StructureResource
{
    protected static ?string $model = Brand::class;

    protected static ?string $slug = 'marcas';

    protected static ?string $modelLabel = 'Marca';

    protected static ?string $pluralModelLabel = 'Marcas';

    protected static string|\UnitEnum|null $navigationGroup = 'Estructura';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static ?int $navigationSort = 2;

    public static function getPages(): array
    {
        return ['index' => Pages\ListBrands::route('/')];
    }

    protected const string KIND = 'brand';

    public static function getEloquentQuery(): Builder
    {
        $c = static::context();

        return parent::getEloquentQuery()->when(! $c->technical, fn (Builder $q) => $q->where('organization_id', $c->user->organization_id));
    }

    protected static function columns(): array
    {
        return [TextColumn::make('organization.name')->label('Organización')];
    }

    protected static function fields(bool $creating): array
    {
        return $creating ? [Select::make('parent')->label('Organización')->options(fn () => OrganizationResource::getEloquentQuery()->pluck('name', 'id'))->required()->searchable()] : [];
    }
}
