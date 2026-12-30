<?php

namespace App\Filament\Resources\ExamProfiles;

use App\Filament\MasterResource;
use App\Models\Exam;
use App\Models\ExamProfile;
use App\Services\Catalog;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Illuminate\Database\Eloquent\Model;

class ExamProfileResource extends MasterResource
{
    protected static ?string $model = ExamProfile::class;

    protected static ?string $slug = 'perfiles';

    protected static ?string $modelLabel = 'Perfil';

    protected static ?string $pluralModelLabel = 'Perfiles';

    protected static string|\UnitEnum|null $navigationGroup = 'Catálogo clínico';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?int $navigationSort = 19;

    protected const string PERMISSION = 'catalog.manage';

    public static function getPages(): array
    {
        return ['index' => Pages\ListExamProfiles::route('/')];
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
        return [...parent::fields(), TextInput::make('code')->label('Código')->required(),
            Select::make('components')->label('Exámenes incluidos')->required()->multiple()->searchable()->options(fn () => Exam::forOrg(static::org())->pluck('name', 'id')),
            TextInput::make('price')->label('Precio propio')->prefix('Q')->numeric()->minValue(0)->helperText('Vacío para sumar los precios de los exámenes.')];
    }

    protected static function columns(): array
    {
        return [TextColumn::make('code')->label('Código')->searchable(), ...parent::columns(), TextColumn::make('price')->label('Precio')->prefix('Q ')->placeholder('Suma de componentes')];
    }
}
