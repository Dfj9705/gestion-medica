<?php

namespace App\Filament\Resources\ExamCategories;

use App\Filament\MasterResource;
use App\Models\ExamCategory;
use App\Services\Catalog;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Illuminate\Database\Eloquent\Model;

class ExamCategoryResource extends MasterResource
{
    protected static ?string $model = ExamCategory::class;

    protected static ?string $slug = 'categorias';

    protected static ?string $modelLabel = 'Categoría';

    protected static ?string $pluralModelLabel = 'Categorías';

    protected static string|\UnitEnum|null $navigationGroup = 'Catálogo clínico';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?int $navigationSort = 14;

    protected const string PERMISSION = 'catalog.manage';

    public static function getPages(): array
    {
        return ['index' => Pages\ListExamCategories::route('/')];
    }

    protected static function saveItem(array $data, ?Model $record): void
    {
        app(Catalog::class)->save(static::$model, $data, $record?->id);
    }

    protected static function filters(): array
    {
        return [TernaryFilter::make('active')->label('Activo')];
    }

    protected static function fields(): array
    {
        return [...parent::fields(), TextInput::make('prefix')->label('Prefijo para códigos')->required()->maxLength(12)];
    }

    protected static function columns(): array
    {
        return [...parent::columns(), TextColumn::make('prefix')->label('Prefijo')];
    }
}
