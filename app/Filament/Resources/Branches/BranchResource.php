<?php

namespace App\Filament\Resources\Branches;

use App\Filament\BranchContext;
use App\Filament\Resources\Brands\BrandResource;
use App\Filament\StructureResource;
use App\Models\Branch;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;

class BranchResource extends StructureResource
{
    protected static ?string $model = Branch::class;

    protected static ?string $slug = 'sucursales';

    protected static ?string $modelLabel = 'Sucursal';

    protected static ?string $pluralModelLabel = 'Sucursales';

    protected static string|\UnitEnum|null $navigationGroup = 'Estructura';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?int $navigationSort = 3;

    public static function getPages(): array
    {
        return ['index' => Pages\ListBranches::route('/')];
    }

    protected const string KIND = 'branch';

    protected static function permitted(BranchContext $context): bool
    {
        return $context->central || ($context->site?->enabled('administration') && $context->allows('branch.edit'));
    }

    public static function getEloquentQuery(): Builder
    {
        $c = static::context();
        $query = parent::getEloquentQuery();
        if (! $c->central) {
            return $query->whereKey($c->site->id);
        }

        return $query->when(! $c->technical, fn (Builder $q) => $q->whereHas('brand', fn (Builder $b) => $b->where('organization_id', $c->user->organization_id)));
    }

    protected static function columns(): array
    {
        return [
            TextColumn::make('brand.name')->label('Marca'),
            TextColumn::make('phone')->label('Teléfono')->placeholder('Sin teléfono'),
            TextColumn::make('modules')->label('Módulos')->badge()->formatStateUsing(fn (string $state) => config('access.modules.'.$state)),
        ];
    }

    protected static function schema(bool $creating): array
    {
        return static::context()->central ? parent::schema($creating) : static::fields(false);
    }

    protected static function fields(bool $creating): array
    {
        $fields = [];
        if ($creating) {
            $fields[] = Select::make('parent')->label('Marca')->options(fn () => BrandResource::getEloquentQuery()->pluck('name', 'id'))->required()->searchable();
        }
        foreach (['header' => 'Encabezado', 'address' => 'Dirección', 'phone' => 'Teléfono', 'hours' => 'Horario'] as $field => $label) {
            $fields[] = TextInput::make($field)->label($label)->maxLength(255);
        }
        $fields[] = FileUpload::make('logo')->label('Nuevo logotipo')->image()->storeFiles(false)->maxSize(2048);
        if (static::context()->central) {
            $fields[] = CheckboxList::make('modules')->label('Módulos habilitados')->options(config('access.modules'));
        }

        return $fields;
    }
}
