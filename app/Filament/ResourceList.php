<?php

namespace App\Filament;

use Filament\Resources\Pages\ListRecords;
use Filament\Support\Components\Attributes\Unexposed;
use Livewire\Attributes\Locked;

abstract class ResourceList extends ListRecords
{
    #[Locked]
    public ?int $originalBranch = null;

    #[Unexposed]
    public function mount(): void
    {
        parent::mount();
        $this->originalBranch = BranchContext::current()->site?->id;
    }

    #[Unexposed]
    public function hydrate(): void
    {
        parent::hydrate();
        abort_unless($this->originalBranch === BranchContext::current()->site?->id, 403);
    }
}
