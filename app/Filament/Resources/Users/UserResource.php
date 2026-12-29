<?php

namespace App\Filament\Resources\Users;

use App\Filament\BranchContext;
use App\Filament\PanelResource;
use App\Models\User;
use App\Services\BranchAccess;
use App\Services\StaffManager;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UserResource extends PanelResource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'usuarios';

    protected static ?string $modelLabel = 'Usuario';

    protected static ?string $pluralModelLabel = 'Usuarios';

    protected static string|\UnitEnum|null $navigationGroup = 'Seguridad';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 4;

    public static function getPages(): array
    {
        return ['index' => Pages\ListUsers::route('/')];
    }

    protected static function permitted(BranchContext $context): bool
    {
        return $context->site && ($context->central || ($context->site->enabled('administration') && $context->allows('staff.manage')));
    }

    public static function getEloquentQuery(): Builder
    {
        $c = static::context();

        return parent::getEloquentQuery()->where('organization_id', $c->site->brand->organization_id)
            ->where('id', '!=', $c->user->id)
            ->when(! $c->technical, fn (Builder $q) => $q->where('access', 'staff'))
            ->when(! $c->central, fn (Builder $q) => $q->whereIn('id', $c->site->memberships()->select('user_id')));
    }

    private static function permissions(): array
    {
        $c = static::context();
        $roles = config('access.roles');
        $permissions = config('access.permissions');
        if (! $c->central) {
            unset($roles['branch-admin']);
            $permissions = array_intersect_key($permissions, array_flip($c->grants));
            $map = app(BranchAccess::class)->roleGrants($c->site);
            $roles = array_filter($roles, fn (string $role) => ! array_diff($map[$role] ?? [], $c->grants), ARRAY_FILTER_USE_KEY);
        }

        return [
            CheckboxList::make('roles')->label('Roles en esta sucursal')->options($roles)->columns(2),
            CheckboxList::make('permissions')->label('Permisos directos adicionales')->options($permissions)->columns(2),
        ];
    }

    private static function assign(array $data, ?User $record = null, bool $remove = false): void
    {
        $c = static::context();
        if ($record) {
            $data['user_id'] = $record->id;
        }
        static::applyChange(fn () => app(StaffManager::class)->save($c->user, $c->site, $data, $remove));
    }

    public static function table(Table $table): Table
    {
        $c = static::context();
        $members = $c->site->memberships()->with(['roles', 'permissions'])->get()->keyBy('user_id');

        return $table->columns([
            TextColumn::make('name')->label('Nombre')->searchable()->sortable(),
            TextColumn::make('username')->label('Usuario')->searchable(),
            TextColumn::make('email')->label('Correo')->searchable(),
            TextColumn::make('access')->label('Perfil')->formatStateUsing(fn (string $state) => ['staff' => 'Personal', 'owner' => 'Propietario', 'technical' => 'Superadministrador'][$state]),
            TextColumn::make('assignment')->label('Asignación local')->getStateUsing(fn (User $record) => $members->has($record->id) ? 'Asignado' : 'Sin asignar')->badge(),
            IconColumn::make('active')->label('Activo')->boolean(),
        ])->headerActions([
            Action::make('add')->label('Crear usuario')->schema(fn () => [
                TextInput::make('name')->label('Nombre')->required()->maxLength(120),
                TextInput::make('email')->label('Correo electrónico')->email()->required()->unique(User::class, 'email'),
                TextInput::make('username')->label('Usuario')->required()->maxLength(64)->unique(User::class, 'username'),
                TextInput::make('password')->label('Contraseña inicial')->password()->required()->minLength(12)->maxLength(72)->autocomplete('new-password'),
                Select::make('access')->label('Perfil')->options(['staff' => 'Personal', 'owner' => 'Propietario', 'technical' => 'Superadministrador'])->default('staff')->required()->visible($c->technical),
                ...static::permissions(),
            ])->action(fn (array $data) => static::assign($data)),
        ])->recordActions([
            Action::make('assign')->label('Asignar permisos')->schema(fn () => static::permissions())
                ->fillForm(function (User $record) use ($members) {
                    $m = $members->get($record->id);

                    return ['roles' => $m?->roles->pluck('name')->all() ?? [], 'permissions' => $m?->permissions->pluck('name')->all() ?? []];
                })
                ->action(fn (User $record, array $data) => static::assign($data, $record)),
            Action::make('account')->label('Editar cuenta')->visible(fn (User $record) => $c->central && $record->access === 'staff')
                ->fillForm(fn (User $record) => $record->only(['name', 'active']))
                ->schema([TextInput::make('name')->label('Nombre')->required()->maxLength(120), Toggle::make('active')->label('Cuenta activa en todas las sedes'), TextInput::make('password')->label('Nueva contraseña opcional')->password()->minLength(12)->maxLength(72)->autocomplete('new-password')])
                ->action(fn (User $record, array $data) => static::applyChange(fn () => app(StaffManager::class)->account($c->user, $c->site, $record->id, $data))),
            Action::make('detachSite')->label('Quitar asignación')->requiresConfirmation()->visible(fn (User $record) => $members->has($record->id))
                ->action(fn (User $record) => static::assign([], $record, true)),
        ]);
    }
}
