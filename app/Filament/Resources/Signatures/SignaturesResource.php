<?php

namespace App\Filament\Resources\Signatures;

use App\Filament\MasterResource;
use App\Models\ReportProfile;
use App\Services\Reports;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SignaturesResource extends MasterResource
{
    protected static ?string $model = ReportProfile::class;

    protected static ?string $slug = 'mi-firma';

    protected static ?string $modelLabel = 'Mi firma y sello';

    protected static ?string $pluralModelLabel = 'Mi firma y sello';

    protected static string|\UnitEnum|null $navigationGroup = 'Resultados';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static ?int $navigationSort = 33;

    protected const string PERMISSION = 'reports.sign';

    protected const string REVIEW = '';

    public static function getPages(): array
    {
        return ['index' => Pages\ListSignatures::route('/')];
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

        return $q->whereKind('professional')->whereUserId(auth()->id());
    }

    protected static function columns(): array
    {
        return [TextColumn::make('kind')->label('Configuración')->formatStateUsing(fn () => static::getModelLabel()), TextColumn::make('updated_at')->label('Último cambio')->dateTime()];
    }

    protected static function headers(): array
    {
        $photo = fn ($key, $label) => FileUpload::make($key)->label($label)->image()->acceptedFileTypes(['image/png', 'image/jpeg'])->maxSize(1024)->storeFiles(false)->helperText('Deje vacío para conservar la imagen actual.');

        return [Action::make('setup')->label('Configurar')->fillForm(fn () => array_diff_key(static::getEloquentQuery()->first()?->details ?? [], array_flip(['signature', 'seal', 'logo'])))->schema([TextInput::make('title')->label('Título profesional')->required(), TextInput::make('registration')->label('Colegiado')->required(), $photo('signature', 'Firma'), $photo('seal', 'Sello')])->action(fn (array $data) => static::applyChange(fn () => app(Reports::class)->profile('professional', $data)))];
    }
}
