<?php

namespace App\Providers;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\PrivateDocument;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(Login::class, function (Login $event) {
            session()->forget('branch');
            Audit::record('login', $event->user, $event->user->id);
        });
        foreach ([User::class, Organization::class, Brand::class, Branch::class, Membership::class, PrivateDocument::class] as $model) {
            foreach (['created', 'updated', 'deleted'] as $action) {
                $model::$action(fn ($record) => Audit::record($action, $record));
            }
        }
    }
}
