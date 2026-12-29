<?php

namespace App\Filament;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Organization;
use App\Models\User;
use App\Services\BranchAccess;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;

class Dashboard extends \Filament\Pages\Dashboard
{
    protected string $view = 'panel.dashboard';

    protected static ?string $title = 'Centro de trabajo';

    protected function getViewData(): array
    {
        $user = auth()->user();
        abort_unless($user?->canAccessPanel(Filament::getPanel('admin')), 403);
        $access = app(BranchAccess::class);
        $sites = $access->available($user)->with('brand')->orderBy('name')->get();
        $site = $sites->count() === 1 ? $sites->first() : $sites->firstWhere('id', session('branch'));
        if ($site) {
            session(['branch' => $site->id]);
        } else {
            session()->forget('branch');
        }
        $technical = $user->access === 'technical';
        $central = $technical || $user->access === 'owner';
        $grants = $site ? $access->grants($user, $site) : [];
        $entries = $technical && ($site || $sites->isEmpty()) ? DB::table('audit_entries')->latest('id')->paginate(25) : null;

        $structure = [];
        if ($central && ($site || $sites->isEmpty())) {
            $organizations = Organization::when(! $technical, fn ($q) => $q->whereKey($user->organization_id))->get();
            $brands = Brand::with('organization')->whereIn('organization_id', $organizations->modelKeys())->get();
            $structure = ['organization' => $organizations, 'brand' => $brands, 'branch' => Branch::with('brand')->whereIn('brand_id', $brands->modelKeys())->get()];
        }
        $employees = null;
        $assignments = collect();
        if ($site && ($central || ($site->enabled('administration') && in_array('staff.manage', $grants, true)))) {
            $assignments = $site->memberships()->with(['roles', 'permissions'])->get()->keyBy('user_id');
            $employees = User::where('organization_id', $site->brand->organization_id)->where('id', '!=', $user->id)
                ->when(! $technical, fn ($q) => $q->where('access', 'staff'))->when(! $central, fn ($q) => $q->whereIn('id', $assignments->keys()))->orderBy('name')->get();
        }

        $documents = collect();
        if ($site && in_array('documents.read', $grants, true)) {
            $documents = $site->documents()->whereIn('module', $site->modules)->latest('id')->get(['id', 'name', 'module', 'created_at'])->groupBy('module');
        }

        $roleGrants = $central && $site ? $access->roleGrants($site) : [];

        return compact('roleGrants', 'documents', 'structure', 'employees', 'assignments', 'sites', 'site', 'user', 'central', 'technical', 'grants', 'entries');
    }
}
