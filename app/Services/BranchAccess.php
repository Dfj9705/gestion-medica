<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Role;

class BranchAccess
{
    public function available(User $user): Builder
    {
        $query = Branch::query()->operational();
        if (! $user->active || ($user->email === 'demo@example.test' && ! app()->environment('local', 'testing'))) {
            return $query->whereRaw('1=0');
        }
        if ($user->access === 'technical') {
            return $query;
        }
        $query->whereHas('brand', fn (Builder $brand) => $brand->where('organization_id', $user->organization_id));
        if ($user->access !== 'owner') {
            $query->whereHas('memberships', fn (Builder $m) => $m->where('user_id', $user->id));
        }

        return $query;
    }

    public function roleGrants(Branch $branch): array
    {
        $defaults = Role::where('guard_name', 'web')->with('permissions')->get()->mapWithKeys(fn ($role) => [$role->name => $role->permissions->pluck('name')->all()])->all();

        return array_replace($defaults, $branch->role_grants ?? []);
    }

    public function implied(Branch $branch, array $roles): array
    {
        $map = $this->roleGrants($branch);

        return collect($roles)->flatMap(fn ($role) => $map[$role] ?? [])->unique()->values()->all();
    }

    public function assigned(Branch $branch, Membership $membership): array
    {
        return array_merge($membership->permissions->pluck('name')->all(), $this->implied($branch, $membership->roles->pluck('name')->all()));
    }

    public function grants(User $user, Branch $branch): array
    {
        if (! $this->available($user)->whereKey($branch)->exists()) {
            return [];
        }
        $membership = $branch->memberships()->where('user_id', $user->id)->first();
        $permissions = $membership ? $this->assigned($branch, $membership) : [];
        if (in_array($user->access, ['technical', 'owner'], true)) {
            $permissions[] = 'staff.manage';
            $permissions[] = 'branch.edit';
        }
        if ($user->access === 'owner') {
            $permissions = array_merge($permissions, ['clinical.history', 'results.history', 'documents.read']);
        }

        return array_values(array_unique($permissions));
    }

    public function allows(User $user, Branch $branch, string $permission, ?string $module = null): bool
    {
        if ($module !== null && ! $branch->enabled($module)) {
            return false;
        }

        return in_array($permission, $this->grants($user, $branch), true);
    }

    public function mayApprove(User $user, Branch $branch, string $module, int $authorId): bool
    {
        return $authorId !== $user->id && $this->allows($user, $branch, 'operations.approve', $module);
    }
}
