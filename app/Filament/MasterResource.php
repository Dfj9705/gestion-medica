<?php

namespace App\Filament;

use App\Services\Directory;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

abstract class MasterResource extends PanelResource
{
    protected const string PERMISSION = '';

    protected const string REVIEW = '';

    protected static function permitted(BranchContext $context): bool
    {
        return $context->site?->enabled('laboratory') && ($context->allows(static::PERMISSION) || $context->allows(static::REVIEW));
    }

    protected static function org(): int
    {
        return static::context()->site->brand->organization_id;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->forOrg(static::org());
    }

    protected static function fields(): array
    {
        return [TextInput::make('name')->label('Nombre')->required()->maxLength(120), Toggle::make('active')->label('Activo')->default(false)];
    }

    protected static function columns(): array
    {
        return [TextColumn::make('name')->label('Nombre')->searchable()->sortable(), IconColumn::make('active')->label('Activo')->boolean()];
    }

    protected static function contacts(): array
    {
        return [TextInput::make('phone')->label('Teléfono')->tel(), TextInput::make('email')->label('Correo')->email(), TextInput::make('address')->label('Dirección'), TextInput::make('notes')->label('Observaciones')];
    }

    protected static function saveItem(array $data, ?Model $record): void
    {
        app(Directory::class)->save(static::$model, $data, $record?->id);
    }

    protected static function preset(Model $record): array
    {
        return $record->attributesToArray();
    }

    protected static function editable(Model $record): bool
    {
        return true;
    }

    protected static function filters(): array
    {
        return [];
    }

    protected static function actions(): array
    {
        return [];
    }

    protected static function creatable(): bool
    {
        return true;
    }

    protected static function headers(): array
    {
        return [];
    }

    public static function table(Table $table): Table
    {
        $write = static::context()->allows(static::PERMISSION);

        return $table->columns(static::columns())->filters(static::filters())->defaultSort('id', 'desc')->headerActions([
            Action::make('add')->label('Crear '.mb_strtolower(static::getModelLabel()))->visible($write && static::creatable())->schema(fn () => static::fields())->action(fn (array $data) => static::applyChange(fn () => static::saveItem($data, null))), ...static::headers(),
        ])->recordActions([
            Action::make('modify')->label('Editar')->visible(fn (Model $record) => $write && static::editable($record))->fillForm(fn (Model $record) => static::preset($record))->schema(fn () => static::fields())->action(fn (Model $record, array $data) => static::applyChange(fn () => static::saveItem($data, $record))),
            ...static::actions()]);
    }
}
