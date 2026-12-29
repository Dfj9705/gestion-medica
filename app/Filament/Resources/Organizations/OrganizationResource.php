<?php

namespace App\Filament\Resources\Organizations;

use App\Filament\StructureResource;
use App\Models\Organization;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;

class OrganizationResource extends StructureResource
{
    protected static ?string $model = Organization::class;

    protected static ?string $slug = 'organizaciones';

    protected static ?string $modelLabel = 'Organización';

    protected static ?string $pluralModelLabel = 'Organizaciones';

    protected static string|\UnitEnum|null $navigationGroup = 'Estructura';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    protected static ?int $navigationSort = 1;

    public static function getPages(): array
    {
        return ['index' => Pages\ListOrganizations::route('/')];
    }

    protected const string KIND = 'organization';

    public static function getEloquentQuery(): Builder
    {
        $c = static::context();

        return parent::getEloquentQuery()->when(! $c->technical, fn (Builder $q) => $q->whereKey($c->user->organization_id));
    }

    protected static function columns(): array
    {
        return [TextColumn::make('tax_id')->label('NIT')->searchable()];
    }

    protected static function fields(bool $creating): array
    {
        return [TextInput::make('tax_id')->label('NIT')->required()->maxLength(30)];
    }
}
