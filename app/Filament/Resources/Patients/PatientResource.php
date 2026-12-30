<?php

namespace App\Filament\Resources\Patients;

use App\Filament\MasterResource;
use App\Models\Patient;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;

class PatientResource extends MasterResource
{
    protected static ?string $model = Patient::class;

    protected static ?string $slug = 'pacientes';

    protected static ?string $modelLabel = 'Paciente';

    protected static ?string $pluralModelLabel = 'Pacientes';

    protected static string|\UnitEnum|null $navigationGroup = 'Directorio';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static ?int $navigationSort = 10;

    protected const string PERMISSION = 'patients.manage';

    public static function getPages(): array
    {
        return ['index' => Pages\ListPatients::route('/')];
    }

    protected static function fields(): array
    {
        return [
            TextInput::make('name')->label('Nombres')->required(), TextInput::make('surname')->label('Apellidos')->required(),
            TextInput::make('sex')->label('Sexo')->required()->maxLength(32),
            DatePicker::make('birth_date')->label('Fecha de nacimiento')->maxDate(today('America/Guatemala'))->live(),
            TextInput::make('age_value')->label('Edad declarada')->integer()->minValue(0)->hidden(fn ($get) => filled($get('birth_date')))->required(),
            Select::make('age_unit')->label('Unidad de edad')->options(['años' => 'Años', 'meses' => 'Meses', 'días' => 'Días'])->hidden(fn ($get) => filled($get('birth_date')))->required(),
            DatePicker::make('declared_on')->label('Fecha de declaración')->default(today('America/Guatemala'))->hidden(fn ($get) => filled($get('birth_date')))->required(),
            Select::make('document_type')->label('Tipo de documento')->options(['DPI' => 'DPI (CUI)', 'Pasaporte' => 'Pasaporte', 'Partida' => 'Partida de nacimiento', 'Otro' => 'Otro']),
            TextInput::make('document')->label('Documento'),
            ...array_slice(static::contacts(), 0, 3), TextInput::make('justification')->label('Justificación si coincide con otro paciente')];
    }

    protected static function editable(Model $record): bool
    {
        return ! $record->merged_into;
    }

    protected static function columns(): array
    {
        return [
            TextColumn::make('number')->label('Expediente')->searchable(),
            TextColumn::make('surname')->label('Apellidos')->searchable()->sortable(),
            TextColumn::make('name')->label('Nombres')->searchable(),
            TextColumn::make('document')->label('Documento')->searchable(),
            TextColumn::make('age')->label('Edad')->getStateUsing(fn (Patient $record) => $record->age()),
            TextColumn::make('canonical.number')->label('Fusionado en')->placeholder('—')];
    }
}
