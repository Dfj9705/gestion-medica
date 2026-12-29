@auth
    @if ($active = \App\Filament\BranchContext::current()->site)
        <x-filament::link :href="route('filament.admin.pages.dashboard')" icon="heroicon-o-building-office-2">
            {{ $active->name }}
        </x-filament::link>
    @endif
@endauth
