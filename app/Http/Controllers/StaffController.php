<?php

namespace App\Http\Controllers;

use App\Services\BranchAccess;
use App\Services\StaffManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StaffController extends Controller
{
    public function roles(Request $request): RedirectResponse
    {
        app(StaffManager::class)->roles($request->user(), $request->attributes->get('activeBranch'), $request->all());

        return to_route('filament.admin.pages.dashboard')->with('status', 'Permisos del rol actualizados.');
    }

    public function save(Request $request, BranchAccess $access): RedirectResponse
    {
        app(StaffManager::class)->save($request->user(), $request->attributes->get('activeBranch'), $request->all(), $request->isMethod('delete'));

        return to_route('filament.admin.pages.dashboard')->with('status', 'Asignación actualizada.');
    }

    public function account(Request $request, int $site, int $employee): RedirectResponse
    {
        app(StaffManager::class)->account($request->user(), $request->attributes->get('activeBranch'), $employee, $request->all());

        return to_route('filament.admin.pages.dashboard')->with('status', 'Cuenta actualizada.');
    }
}
