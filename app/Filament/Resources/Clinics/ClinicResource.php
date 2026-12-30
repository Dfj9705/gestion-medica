<?php

namespace App\Filament\Resources\Clinics;

use App\Filament\MasterResource;
use App\Models\Clinic;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;

class ClinicResource extends MasterResource
{
    protected static ?string $model = Clinic::class;

    protected static ?string $slug = 'clinicas';

    protected static ?string $modelLabel = 'Clínica';

    protected static ?string $pluralModelLabel = 'Clínicas';

    protected static string|\UnitEnum|null $navigationGroup = 'Directorio';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?int $navigationSort = 12;

    protected const string PERMISSION = 'directory.manage';

    public static function getPages(): array
    {
        return ['index' => Pages\ListClinics::route('/')];
    }

    protected static function fields(): array
    {
        return [...parent::fields(), ...static::contacts(), TextInput::make('town')->label('Municipio'), TextInput::make('department')->label('Departamento'), TextInput::make('contact')->label('Persona de contacto')];
    }

    protected static function columns(): array
    {
        return [...parent::columns(), TextColumn::make('town')->label('Municipio')->searchable(), TextColumn::make('phone')->label('Teléfono')];
    }
}
