<?php

namespace App\Filament\Resources\BranchRates;

use App\Filament\MasterResource;
use App\Models\BranchRate;
use App\Models\Exam;
use App\Models\ExamProfile;
use App\Services\Pricing;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class BranchRateResource extends MasterResource
{
    protected static ?string $model = BranchRate::class;

    protected static ?string $slug = 'tarifas';

    protected static ?string $modelLabel = 'Tarifa';

    protected static ?string $pluralModelLabel = 'Tarifas por sede';

    protected static string|\UnitEnum|null $navigationGroup = 'Tarifas';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-currency-dollar';

    protected static ?int $navigationSort = 20;

    protected const string PERMISSION = 'rates.manage';

    public static function getPages(): array
    {
        return ['index' => Pages\ListBranchRates::route('/')];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('branch_id', static::context()->site->id);
    }

    protected static function saveItem(array $data, ?Model $record): void
    {
        app(Pricing::class)->save(static::$model, $data, $record?->id);
    }

    protected const string REVIEW = 'rates.quote';

    protected static function fields(): array
    {
        return [Select::make('exam_id')->label('Examen')->required()->searchable()->options(Exam::forOrg(static::org())->pluck('name', 'id')), DatePicker::make('starts_on')->label('Desde')->required(), DatePicker::make('ends_on')->label('Hasta'), TextInput::make('special_price')->label('Precio especial')->prefix('Q')->numeric()->minValue(0), Toggle::make('enabled')->label('Habilitado')];
    }

    protected static function columns(): array
    {
        return [TextColumn::make('exam.name')->label('Examen')->searchable(), TextColumn::make('starts_on')->label('Desde'), TextColumn::make('ends_on')->label('Hasta'), TextColumn::make('special_price')->label('Especial')->prefix('Q '), IconColumn::make('enabled')->label('Habilitado')->boolean()];
    }

    protected static function headers(): array
    {
        return [Action::make('quote')->label('Simular tarifa')->visible(static::context()->allows('rates.quote'))->schema(fn () => [
            Select::make('exams')->label('Exámenes')->multiple()->options(Exam::forOrg(static::org())->whereActive(true)->pluck('name', 'id')),
            Select::make('profiles')->label('Perfiles')->multiple()->options(ExamProfile::forOrg(static::org())->whereActive(true)->pluck('name', 'id')),
            Select::make('mode')->label('Tarifa')->default('auto')->required()->options(['auto' => 'Automática', 'regular' => 'Ordinaria', 'special' => 'Especial'])->visible(static::context()->allows('rates.override')),
            TextInput::make('reason')->label('Motivo del cambio')->visible(static::context()->allows('rates.override')),
        ])->action(function (array $data) {
            try {
                $q = app(Pricing::class)->quote($data['exams'] ?? [], $data['profiles'] ?? [], null, $data['mode'] ?? 'auto', $data['reason'] ?? null);
            } catch (ValidationException $e) {
                Notification::make()->danger()->title($e->validator->errors()->first())->send();
                throw $e;
            }
            Notification::make()->title('Total Q '.$q['total'])->body('Exámenes con tarifa especial: '.count(array_filter($q['lines'], fn ($l) => $l['special'])))->send();
        })];
    }
}
