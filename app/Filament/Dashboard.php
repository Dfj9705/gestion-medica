<?php

namespace App\Filament;

class Dashboard extends \Filament\Pages\Dashboard
{
    protected string $view = 'panel.dashboard';

    protected static ?string $title = 'Inicio';

    protected function getViewData(): array
    {
        $context = BranchContext::current();

        return ['sites' => $context->sites, 'site' => $context->site];
    }
}
