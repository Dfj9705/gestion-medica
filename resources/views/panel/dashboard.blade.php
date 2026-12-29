<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">{{ $site ? 'Sucursal activa' : ($sites->isEmpty() ? 'Sin sucursales activas' : 'Selecciona una sucursal') }}</x-slot>
        @if ($site)
            <x-slot name="description">{{ $site->brand->name }} · {{ $site->name }}</x-slot>
        @endif
        @if ($sites->count() > 1)
            <form method="post" action="{{ route('select-site') }}">
                @csrf
                <x-filament::input.wrapper>
                    <x-filament::input.select name="branch" aria-label="Sucursal" required>
                        <option value="">Elegir sucursal</option>
                        @foreach ($sites as $option)
                            <option value="{{ $option->id }}" @selected($site?->is($option))>{{ $option->brand->name }} · {{ $option->name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <x-filament::button type="submit">{{ $site ? 'Cambiar de sucursal' : 'Ingresar' }}</x-filament::button>
            </form>
        @endif
    </x-filament::section>
    @if ($site)
        <x-filament::section heading="Módulos habilitados">
            {{ collect($site->modules)->map(fn ($module) => config('access.modules.'.$module))->join(', ', ' y ') ?: 'Sin módulos habilitados' }}
        </x-filament::section>
    @endif
</x-filament-panels::page>
