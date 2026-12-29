<?php

namespace App\Filament;

use App\Models\Branch;
use App\Models\User;
use App\Services\BranchAccess;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Collection;

final class BranchContext
{
    public readonly Collection $sites;

    public readonly ?Branch $site;

    public readonly bool $central;

    public readonly bool $technical;

    public readonly array $grants;

    private function __construct(public readonly User $user, BranchAccess $access)
    {
        abort_unless($user->canAccessPanel(Filament::getPanel('admin')), 403);
        $this->sites = $access->available($user)->with('brand')->orderBy('name')->get();
        $this->site = $this->sites->count() === 1 ? $this->sites->first() : $this->sites->find(session('branch'));
        if ($this->site) {
            session(['branch' => $this->site->id]);
        } else {
            session()->forget('branch');
        }
        $this->technical = $user->access === 'technical';
        $this->central = $this->technical || $user->access === 'owner';
        $this->grants = $this->site ? $access->grants($user, $this->site) : [];
    }

    public static function current(): self
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        $attributes = request()->attributes;
        if (! $attributes->has(self::class)) {
            $attributes->set(self::class, new self($user, app(BranchAccess::class)));
        }

        return $attributes->get(self::class);
    }

    public function ready(): bool
    {
        return $this->site !== null || $this->sites->isEmpty();
    }

    public function allows(string $permission): bool
    {
        return in_array($permission, $this->grants, true);
    }
}
