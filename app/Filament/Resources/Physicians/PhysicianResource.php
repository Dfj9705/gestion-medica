<?php

namespace App\Filament\Resources\Physicians;

use App\Filament\MasterResource;
use App\Models\Clinic;
use App\Models\Physician;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PhysicianResource extends MasterResource
{
    protected static ?string $model = Physician::class;

    protected static ?string $slug = 'medicos';

    protected static ?string $modelLabel = 'Médico';

    protected static ?string $pluralModelLabel = 'Médicos referentes';

    protected static string|\UnitEnum|null $navigationGroup = 'Directorio';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static ?int $navigationSort = 13;

    protected const string PERMISSION = 'directory.manage';

    public static function getPages(): array
    {
        return ['index' => Pages\ListPhysicians::route('/')];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereHas('branches', fn (Builder $q) => $q->whereKey(static::context()->site->id));
    }

    protected static function fields(): array
    {
        return [...parent::fields(), TextInput::make('license')->label('Colegiado'), TextInput::make('specialty')->label('Especialidad'), ...static::contacts(),
            Select::make('clinics')->label('Clínicas')->multiple()->options(fn () => Clinic::forOrg(static::org())->pluck('name', 'id'))->searchable(),
            Select::make('branches')->label('Sucursales')->multiple()->options(fn () => static::context()->sites->filter(fn ($b) => $b->brand->organization_id === static::org())->pluck('name', 'id'))->default([static::context()->site->id])->required(),
            TextInput::make('justification')->label('Justificación si coincide el nombre')];
    }

    protected static function preset(Model $record): array
    {
        return parent::preset($record) + ['branches' => $record->branches->modelKeys(), 'clinics' => $record->clinics->modelKeys()];
    }

    protected static function columns(): array
    {
        return [...parent::columns(), TextColumn::make('license')->label('Colegiado')->searchable(), TextColumn::make('specialty')->label('Especialidad')->searchable()];
    }
}
