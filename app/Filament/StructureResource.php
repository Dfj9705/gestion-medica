<?php

namespace App\Filament;

use App\Services\StructureManager;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

abstract class StructureResource extends PanelResource
{
    protected const string KIND = '';

    protected static function permitted(BranchContext $context): bool
    {
        return $context->central;
    }

    abstract protected static function fields(bool $creating): array;

    abstract protected static function columns(): array;

    protected static function schema(bool $creating): array
    {
        return [
            TextInput::make('name')->label('Nombre')->required()->maxLength(120),
            ...static::fields($creating),
            Toggle::make('active')->label('Activo')->default(true),
        ];
    }

    protected static function save(array $data, ?Model $record = null, bool $delete = false): void
    {
        $context = static::context();
        $manager = app(StructureManager::class);
        if (! $context->central) {
            abort_unless(! $delete && $record?->is($context->site), 403);
            $manager->settingsForSite($context->user, $context->site, $data);

            return;
        }
        $manager->structure($context->user, static::KIND, $data, $record?->getKey() ?? 0, $delete);
    }

    public static function table(Table $table): Table
    {
        $ctx = static::context();
        $manage = $ctx->central && (static::KIND !== 'organization' || $ctx->technical);

        return $table->columns([
            TextColumn::make('name')->label('Nombre')->searchable()->sortable(),
            ...static::columns(),
            IconColumn::make('active')->label('Activo')->boolean(),
        ])->headerActions([
            Action::make('add')->label('Crear '.mb_strtolower(static::getModelLabel()))->visible($manage)
                ->schema(fn () => static::schema(true))
                ->action(fn (array $data) => static::applyChange(fn () => static::save($data))),
        ])->recordActions([
            Action::make('modify')->label('Editar')->icon('heroicon-o-pencil-square')
                ->fillForm(fn (Model $record) => $record->only(['name', 'tax_id', 'active', 'modules', 'address', 'hours', 'header', 'phone']))
                ->schema(fn () => static::schema(false))
                ->action(fn (Model $record, array $data) => static::applyChange(fn () => static::save($data, $record))),
            Action::make('remove')->label('Eliminar')->icon('heroicon-o-trash')->requiresConfirmation()
                ->visible($manage)->action(fn (Model $record) => static::applyChange(fn () => static::save([], $record, true))),
        ]);
    }
}
