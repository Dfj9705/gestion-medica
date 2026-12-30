<?php

namespace App\Filament\Resources\RateWindows;

use App\Filament\MasterResource;
use App\Models\RateWindow;
use App\Services\Pricing;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class RateWindowResource extends MasterResource
{
    protected static ?string $model = RateWindow::class;

    protected static ?string $slug = 'horarios';

    protected static ?string $modelLabel = 'Horario';

    protected static ?string $pluralModelLabel = 'Horarios especiales';

    protected static string|\UnitEnum|null $navigationGroup = 'Tarifas';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clock';

    protected static ?int $navigationSort = 21;

    protected const string PERMISSION = 'rates.manage';

    public static function getPages(): array
    {
        return ['index' => Pages\ListRateWindows::route('/')];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('branch_id', static::context()->site->id);
    }

    protected static function saveItem(array $data, ?Model $record): void
    {
        app(Pricing::class)->save(static::$model, $data, $record?->id);
    }

    private const DAYS = [1 => 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

    protected static function fields(): array
    {
        return [Select::make('weekday')->label('Día semanal')->options(self::DAYS), DatePicker::make('holiday')->label('Festivo')->helperText('Elija fecha o día semanal, solo uno.'), TimePicker::make('start_time')->label('Desde')->seconds(false)->required(), TimePicker::make('end_time')->label('Hasta')->seconds(false)->required(), Toggle::make('active')->label('Activo')->default(true)];
    }

    protected static function columns(): array
    {
        return [TextColumn::make('weekday')->label('Día')->formatStateUsing(fn ($state) => self::DAYS[$state]), TextColumn::make('holiday')->label('Festivo'), TextColumn::make('start_time')->label('Desde'), TextColumn::make('end_time')->label('Hasta'), IconColumn::make('active')->label('Activo')->boolean()];
    }
}
