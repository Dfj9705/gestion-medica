<?php

namespace App\Http\Controllers;

use App\Services\BranchAccess;
use App\Services\StructureManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManagementController extends Controller
{
    public function select(Request $request, BranchAccess $access): RedirectResponse
    {
        $id = $request->validate(['branch' => 'required|integer|min:1'])['branch'];
        abort_unless($access->available($request->user())->whereKey($id)->exists(), 403);
        session(['branch' => (int) $id]);

        return to_route('filament.admin.pages.dashboard');
    }

    public function structure(Request $request, string $kind, int $id = 0): RedirectResponse
    {
        app(StructureManager::class)->structure($request->user(), $kind, $request->all(), $id, $request->isMethod('delete'));

        return to_route('filament.admin.pages.dashboard')->with('status', 'Configuración guardada.');
    }

    public function settingsForSite(Request $request, BranchAccess $access): RedirectResponse
    {
        app(StructureManager::class)->settingsForSite($request->user(), $request->attributes->get('activeBranch'), $request->all());

        return to_route('filament.admin.pages.dashboard')->with('status', 'Datos de la sede actualizados.');
    }

    public function logo(Request $request): StreamedResponse
    {
        $site = $request->attributes->get('activeBranch');
        abort_unless($site->logo, 404);

        return Storage::disk('local')->response($site->logo, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
