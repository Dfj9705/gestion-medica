<?php

namespace App\Filament\Resources\Letterheads;

use App\Filament\MasterResource;
use App\Models\ReportProfile;
use App\Services\Reports;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LetterheadsResource extends MasterResource
{
    protected static ?string $model = ReportProfile::class;

    protected static ?string $slug = 'membrete';

    protected static ?string $modelLabel = 'Plantilla institucional';

    protected static ?string $pluralModelLabel = 'Plantilla institucional';

    protected static string|\UnitEnum|null $navigationGroup = 'Resultados';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    protected static ?int $navigationSort = 34;

    protected const string PERMISSION = 'reports.design';

    protected const string REVIEW = '';

    public static function getPages(): array
    {
        return ['index' => Pages\ListLetterheads::route('/')];
    }

    protected static function editable(Model $record): bool
    {
        return false;
    }

    protected static function creatable(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $q = parent::getEloquentQuery()->where('branch_id', static::context()->site->id);

        return $q->whereKind('institution');
    }

    protected static function columns(): array
    {
        return [TextColumn::make('kind')->label('Configuración')->formatStateUsing(fn () => static::getModelLabel()), TextColumn::make('updated_at')->label('Último cambio')->dateTime()];
    }

    protected static function headers(): array
    {
        $photo = fn ($key, $label) => FileUpload::make($key)->label($label)->image()->acceptedFileTypes(['image/png', 'image/jpeg'])->maxSize(1024)->storeFiles(false)->helperText('Deje vacío para conservar la imagen actual.');

        return [Action::make('setup')->label('Configurar')->fillForm(fn () => array_diff_key(static::getEloquentQuery()->first()?->details ?? [], array_flip(['signature', 'seal', 'logo'])))->schema([ColorPicker::make('color')->label('Color institucional')->default('#173659')->required(), TextInput::make('header')->label('Encabezado'), TextInput::make('footer')->label('Pie de página'), TextInput::make('contact')->label('Datos de contacto'), $photo('logo', 'Logotipo')])->action(fn (array $data) => static::applyChange(fn () => app(Reports::class)->profile('institution', $data)))];
    }
}
