<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StaffManager
{
    public function roles(User $user, Branch $branch, array $values): void
    {

        abort_unless(in_array($user->access, ['technical', 'owner'], true), 403);
        $data = validator($values, ['role' => ['required', 'string', Rule::in(array_keys(config('access.roles')))], 'permissions' => 'sometimes|array', 'permissions.*' => ['string', 'distinct', Rule::in(array_keys(config('access.permissions')))]])->validate();
        DB::transaction(function () use ($branch, $data, $user) {
            $branch = Branch::lockForUpdate()->findOrFail($branch->id);
            abort_if($branch->memberships()->where('user_id', $user->id)->first()?->hasRole($data['role']), 403);
            $map = $branch->role_grants ?? [];
            $map[$data['role']] = $data['permissions'] ?? [];
            $branch->role_grants = $map;
            $branch->save();
        });

    }

    public function save(User $actor, Branch $branch, array $values, bool $delete = false): void
    {

        $access = app(BranchAccess::class);
        $central = in_array($actor->access, ['technical', 'owner'], true);
        abort_unless($central || $access->allows($actor, $branch, 'staff.manage', 'administration'), 403);
        $organization = $branch->brand->organization_id;
        $input = validator($values, [
            'user_id' => 'nullable|integer|min:1',
            'roles' => 'sometimes|array', 'roles.*' => ['string', 'distinct', Rule::in(array_keys(config('access.roles')))],
            'permissions' => 'sometimes|array', 'permissions.*' => ['string', 'distinct', Rule::in(array_keys(config('access.permissions')))],
        ])->validate();
        $roles = $input['roles'] ?? [];
        $permissions = $input['permissions'] ?? [];
        DB::transaction(function () use ($actor, $branch, $organization, $values, $delete, $input, $roles, $permissions, $central, $access) {
            if (isset($input['user_id'])) {
                $target = User::where('organization_id', $organization)->lockForUpdate()->findOrFail($input['user_id']);
                abort_if($target->is($actor) || ($actor->access !== 'technical' && $target->access !== 'staff'), 403);
            } else {
                abort_if($delete, 404);
                $data = validator($values, ['name' => 'required|string|max:120', 'email' => 'required|email|max:255|unique:users,email', 'username' => 'required|alpha_dash:ascii|max:64|unique:users,username', 'password' => 'required|string|min:12|max:72', 'access' => Rule::in($actor->access === 'technical' ? ['staff', 'owner', 'technical'] : ['staff'])])->validate();
                $target = new User;
                $target->forceFill($data + ['organization_id' => $organization])->save();
            }
            $membership = $branch->memberships()->where('user_id', $target->id)->lockForUpdate()->first();
            if (! $central) {
                abort_if(isset($input['user_id']) && ! $membership, 403);
                $allowed = $access->grants($actor, $branch);
                $implied = $access->implied($branch, $roles);
                $existing = $membership ? $access->assigned($branch, $membership) : [];
                abort_if(in_array('branch-admin', $roles, true) || $membership?->hasRole('branch-admin') || array_diff([...$permissions, ...$implied, ...$existing], $allowed), 403);
            }
            if ($delete) {
                abort_unless($membership, 404);
                $membership->delete();

                return;
            }
            $membership ??= $branch->memberships()->create(['user_id' => $target->id]);
            $membership->syncRoles($roles);
            $membership->syncPermissions($permissions);
            if (! $membership->wasRecentlyCreated) {
                Audit::record('updated', $membership);
            }
        });

    }

    public function account(User $actor, Branch $branch, int $employee, array $values): void
    {

        abort_unless(in_array($actor->access, ['technical', 'owner'], true), 403);

        $target = User::where('organization_id', $branch->brand->organization_id)->findOrFail($employee);
        abort_if($actor->is($target) || $target->access !== 'staff', 403);
        $data = validator($values, ['name' => 'required|string|max:120', 'active' => 'required|boolean', 'password' => 'nullable|string|min:12|max:72'])->validate();
        if (empty($data['password'])) {
            unset($data['password']);
        }
        DB::transaction(function () use ($target, $data) {
            $target->forceFill($data)->save();
            if (! $target->active || isset($data['password'])) {
                $target->setRememberToken(null);
                $target->save();
                if (config('session.driver') === 'database') {
                    DB::table('sessions')->where('user_id', $target->id)->delete();
                }
            }
        });

    }
}
