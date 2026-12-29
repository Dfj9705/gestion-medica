<?php

namespace App\Filament;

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

        return compact('sites', 'site', 'user', 'central', 'technical', 'grants', 'entries');
    }
}
