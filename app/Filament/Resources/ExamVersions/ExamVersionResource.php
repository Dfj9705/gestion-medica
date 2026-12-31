<?php

namespace App\Filament\Resources\ExamVersions;

use App\Filament\MasterResource;
use App\Models\Exam;
use App\Models\ExamVersion;
use App\Models\MeasureUnit;
use App\Models\SpecimenType;
use App\Services\Catalog;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;

class ExamVersionResource extends MasterResource
{
    protected static ?string $model = ExamVersion::class;

    protected static ?string $slug = 'versiones';

    protected static ?string $modelLabel = 'Versión';

    protected static ?string $pluralModelLabel = 'Versiones clínicas';

    protected static string|\UnitEnum|null $navigationGroup = 'Catálogo clínico';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-duplicate';

    protected static ?int $navigationSort = 18;

    protected const string PERMISSION = 'catalog.manage';

    public static function getPages(): array
    {
        return ['index' => Pages\ListExamVersions::route('/')];
    }

    protected const string REVIEW = 'catalog.approve';

    protected static function editable(Model $record): bool
    {
        return false;
    }

    protected static function saveItem(array $data, ?Model $record): void
    {
        app(Catalog::class)->propose($data);
    }

    protected static function columns(): array
    {
        return [
            TextColumn::make('exam.name')->label('Examen')->searchable(), TextColumn::make('revision')->label('Versión'),
            TextColumn::make('definition.type')->label('Formato')->formatStateUsing(fn ($state) => Catalog::TYPES[$state]),
            TextColumn::make('price')->label('Precio')->prefix('Q '),
            TextColumn::make('starts_on')->label('Vigente desde')->date('d/m/Y'),
            TextColumn::make('approved_at')->label('Aprobación')->dateTime('d/m/Y H:i', 'America/Guatemala')->placeholder('Pendiente')];
    }

    protected static function fields(): array
    {
        return [
            Select::make('exam_id')->label('Examen')->required()->options(fn () => Exam::forOrg(static::org())->pluck('name', 'id'))->searchable(),
            TextInput::make('price')->label('Precio ordinario')->prefix('Q')->numeric()->minValue(0)->required(),
            DatePicker::make('starts_on')->label('Vigencia desde')->required(),
            Select::make('specimen_type_id')->label('Tipo de muestra')->required()->options(fn () => SpecimenType::forOrg(static::org())->whereActive(true)->pluck('name', 'id')),
            Select::make('type')->label('Tipo de resultado')->options(Catalog::TYPES)->required()->live(),
            Repeater::make('parameters')->label('Parámetros en orden de impresión')->hidden(fn ($get) => $get('type') === 'file')->defaultItems(0)->schema([
                TextInput::make('name')->label('Parámetro')->required(),
                TextInput::make('group')->label('Grupo'),
                Select::make('type')->label('Formato')->options(array_diff_key(Catalog::TYPES, ['multiple' => true]))->required()->live(),
                Select::make('unit_id')->label('Unidad')->options(fn () => MeasureUnit::forOrg(static::org())->whereActive(true)->pluck('name', 'id')),
                TagsInput::make('options')->label('Opciones permitidas')->visible(fn ($get) => $get('type') === 'choice')->required(),
                Toggle::make('optional')->label('Opcional'), TextInput::make('comment')->label('Comentario'),
                Repeater::make('ranges')->label('Referencias')->defaultItems(0)->schema([
                    TextInput::make('sex')->label('Sexo, si aplica'),
                    Select::make('age_unit')->label('Unidad de edad')->options(['días' => 'Días', 'meses' => 'Meses', 'años' => 'Años'])->required(),
                    TextInput::make('min_age')->label('Edad mínima')->integer()->minValue(0),
                    TextInput::make('max_age')->label('Edad máxima')->integer()->minValue(0),
                    TextInput::make('low')->numeric()->label('Límite inferior'), TextInput::make('high')->numeric()->label('Límite superior'), TextInput::make('critical_low')->numeric()->label('Crítico inferior'), TextInput::make('critical_high')->numeric()->label('Crítico superior'), TextInput::make('reference')->label('Intervalo o texto de referencia')->required(),
                ])->columns(2)->columnSpanFull(),
            ])->columns(2),
        ];
    }

    private static function copy(ExamVersion $v): array
    {
        return $v->only(['exam_id', 'price', 'starts_on']) + array_intersect_key($v->definition, array_flip(['type', 'specimen_type_id', 'parameters']));
    }

    protected static function actions(): array
    {
        return [
            Action::make('inspect')->label('Consultar')->modalContent(fn (ExamVersion $record) => view('panel.definition', ['version' => $record]))->modalSubmitAction(false),
            Action::make('revise')->label('Nueva revisión')->visible(static::context()->allows(static::PERMISSION))->schema(fn () => static::fields())->fillForm(fn (ExamVersion $record) => static::copy($record))->action(fn (array $data) => static::applyChange(fn () => static::saveItem($data, null))),
            Action::make('approve')->label('Aprobar')->visible(fn (ExamVersion $record) => static::context()->allows(static::REVIEW) && ! $record->approved_at && $record->author_id !== auth()->id())->requiresConfirmation()->modalContent(fn (ExamVersion $record) => view('panel.definition', ['version' => $record]))->action(fn (ExamVersion $record) => static::applyChange(fn () => app(Catalog::class)->approve($record->id))),
        ];
    }
}
