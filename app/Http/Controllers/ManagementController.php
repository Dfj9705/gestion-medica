<?php

namespace App\Http\Controllers;

use App\Services\BranchAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ManagementController extends Controller
{
    public function select(Request $request, BranchAccess $access): RedirectResponse
    {
        $id = $request->validate(['branch' => 'required|integer|min:1'])['branch'];
        abort_unless($access->available($request->user())->whereKey($id)->exists(), 403);
        session(['branch' => (int) $id]);

        return to_route('filament.admin.pages.dashboard');
    }
}
