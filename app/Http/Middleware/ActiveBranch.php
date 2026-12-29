<?php

namespace App\Http\Middleware;

use App\Services\BranchAccess;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ActiveBranch
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user?->canAccessPanel(Filament::getPanel('admin')), 403);
        if ($request->routeIs('site.*')) {
            $branch = app(BranchAccess::class)->available($user)->whereKey((int) session('branch'))->first();
            abort_unless($branch && $branch->id === (int) $request->route('site'), 403);
            $request->attributes->set('activeBranch', $branch);
        }

        return $next($request);
    }
}
