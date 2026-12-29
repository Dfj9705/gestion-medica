<?php

namespace App\Filament\Resources\Roles;

use App\Filament\BranchContext;
use App\Filament\PanelResource;
use App\Services\BranchAccess;
use App\Services\StaffManager;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Role;

class RoleResource extends PanelResource
{
    protected static ?string $model = Role::class;

    protected static ?string $slug = 'roles';

    protected static ?string $modelLabel = 'Rol';

    protected static ?string $pluralModelLabel = 'Roles y permisos';

    protected static string|\UnitEnum|null $navigationGroup = 'Seguridad';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-key';

    protected static ?int $navigationSort = 5;

    public static function getPages(): array
    {
        return ['index' => Pages\ListRoles::route('/')];
    }

    protected static function permitted(BranchContext $context): bool
    {
        return $context->central && $context->site !== null;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('guard_name', 'web')->whereIn('name', array_keys(config('access.roles')));
    }

    public static function table(Table $table): Table
    {
        $c = static::context();
        $map = app(BranchAccess::class)->roleGrants($c->site);

        return $table->columns([
            TextColumn::make('name')->label('Rol')->formatStateUsing(fn (string $state) => config('access.roles.'.$state)),
            TextColumn::make('grants')->label('Permisos de la sede')->getStateUsing(fn (Role $record) => count($map[$record->name] ?? [])),
        ])->recordActions([
            Action::make('configure')->label('Configurar permisos')->schema([
                CheckboxList::make('permissions')->label('Permisos del rol')->options(config('access.permissions'))->columns(2),
            ])->fillForm(fn (Role $record) => ['permissions' => $map[$record->name] ?? []])
                ->action(fn (Role $record, array $data) => static::applyChange(fn () => app(StaffManager::class)->roles($c->user, $c->site, ['role' => $record->name, 'permissions' => $data['permissions'] ?? []]))),
        ]);
    }
}
