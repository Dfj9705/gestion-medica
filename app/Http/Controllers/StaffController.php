<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\BranchAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class StaffController extends Controller
{
    public function save(Request $request, BranchAccess $access): RedirectResponse
    {
        $branch = $request->attributes->get('activeBranch');
        $actor = $request->user();
        $central = in_array($actor->access, ['technical', 'owner'], true);
        abort_unless($central || $access->allows($actor, $branch, 'staff.manage', 'administration'), 403);
        $organization = $branch->brand->organization_id;
        $input = $request->validate([
            'user_id' => 'nullable|integer|min:1',
            'roles' => 'sometimes|array', 'roles.*' => ['string', 'distinct', Rule::in(array_keys(config('access.roles')))],
            'permissions' => 'sometimes|array', 'permissions.*' => ['string', 'distinct', Rule::in(array_keys(config('access.permissions')))],
        ]);
        $roles = $input['roles'] ?? [];
        $permissions = $input['permissions'] ?? [];
        DB::transaction(function () use ($actor, $branch, $organization, $request, $input, $roles, $permissions, $central, $access) {
            if (isset($input['user_id'])) {
                $target = User::where('organization_id', $organization)->lockForUpdate()->findOrFail($input['user_id']);
                abort_if($target->is($actor) || ($actor->access !== 'technical' && $target->access !== 'staff'), 403);
            } else {
                abort_if($request->isMethod('delete'), 404);
                $data = $request->validate(['name' => 'required|string|max:120', 'email' => 'required|email|max:255|unique:users,email', 'username' => 'required|alpha_dash:ascii|max:64|unique:users,username', 'password' => 'required|string|min:12|max:72', 'access' => Rule::in($actor->access === 'technical' ? ['staff', 'owner', 'technical'] : ['staff'])]);
                $target = new User;
                $target->forceFill($data + ['organization_id' => $organization])->save();
            }
            $membership = $branch->memberships()->where('user_id', $target->id)->lockForUpdate()->first();
            if (! $central) {
                abort_if(isset($input['user_id']) && ! $membership, 403);
                $allowed = $access->grants($actor, $branch);
                $implied = Role::whereIn('name', $roles)->with('permissions')->get()->flatMap->permissions->pluck('name')->all();
                $existing = $membership?->getAllPermissions()->pluck('name')->all() ?? [];
                abort_if(in_array('branch-admin', $roles, true) || $membership?->hasRole('branch-admin') || array_diff([...$permissions, ...$implied, ...$existing], $allowed), 403);
            }
            if ($request->isMethod('delete')) {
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

        return to_route('filament.admin.pages.dashboard')->with('status', 'Asignación actualizada.');
    }

    public function account(Request $request, int $site, int $employee): RedirectResponse
    {
        $actor = $request->user();
        abort_unless(in_array($actor->access, ['technical', 'owner'], true), 403);
        $branch = $request->attributes->get('activeBranch');
        $target = User::where('organization_id', $branch->brand->organization_id)->findOrFail($employee);
        abort_if($actor->is($target) || $target->access !== 'staff', 403);
        $data = $request->validate(['name' => 'required|string|max:120', 'active' => 'required|boolean', 'password' => 'nullable|string|min:12|max:72']);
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

        return to_route('filament.admin.pages.dashboard')->with('status', 'Cuenta actualizada.');
    }
}
