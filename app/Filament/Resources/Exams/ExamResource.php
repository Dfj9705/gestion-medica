<?php

namespace App\Filament\Resources\Exams;

use App\Filament\MasterResource;
use App\Models\Exam;
use App\Models\ExamCategory;
use App\Services\Catalog;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Illuminate\Database\Eloquent\Model;

class ExamResource extends MasterResource
{
    protected static ?string $model = Exam::class;

    protected static ?string $slug = 'examenes';

    protected static ?string $modelLabel = 'Examen';

    protected static ?string $pluralModelLabel = 'Exámenes';

    protected static string|\UnitEnum|null $navigationGroup = 'Catálogo clínico';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?int $navigationSort = 17;

    protected const string PERMISSION = 'catalog.manage';

    public static function getPages(): array
    {
        return ['index' => Pages\ListExams::route('/')];
    }

    protected static function saveItem(array $data, ?Model $record): void
    {
        app(Catalog::class)->save(static::$model, $data, $record?->id);
    }

    protected static function fields(): array
    {
        return [...parent::fields(), TextInput::make('code')->label('Código')->helperText('Se genera por categoría si se deja vacío al crear.'),
            Select::make('exam_category_id')->label('Categoría')->searchable()->required()->options(fn () => ExamCategory::forOrg(static::org())->pluck('name', 'id')),
            TextInput::make('sample_group')->label('Grupo compatible de muestra')->helperText('Solo se agrupan exámenes del mismo tipo de muestra y grupo. Vacío para separar.'), TextInput::make('notes')->label('Observaciones')];
    }

    protected static function columns(): array
    {
        return [TextColumn::make('code')->label('Código')->searchable()->sortable(), ...parent::columns(), TextColumn::make('category.name')->label('Categoría'), TextColumn::make('versions_count')->counts('versions')->label('Versiones')];
    }

    protected static function filters(): array
    {
        return [TernaryFilter::make('active')->label('Activo'), SelectFilter::make('exam_category_id')->label('Categoría')->options(fn () => ExamCategory::forOrg(static::org())->pluck('name', 'id'))];
    }
}
