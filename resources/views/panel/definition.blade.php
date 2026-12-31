@php($definition = $version->definition)
<x-filament::section :heading="$definition['code'].' · '.$definition['name']">
    <p>{{ $definition['category'] }} · {{ $definition['sample'] }} · {{ \App\Services\Catalog::TYPES[$definition['type']] }}</p>
    <p>Versión {{ $version->revision }} · Q {{ $version->price }} · Desde {{ $version->starts_on }}</p>
    <p>Autor #{{ $version->author_id }} · {{ $version->approved_by ? 'Aprobada por #'.$version->approved_by : 'Pendiente de aprobación' }}</p>
    @foreach ($definition['parameters'] as $p)
        <x-filament::section :heading="$loop->iteration.'. '.$p['name']">
            <p>{{ $p['group'] ?? '' }} · {{ \App\Services\Catalog::TYPES[$p['type']] }} {{ $p['unit'] ?? '' }} · {{ ($p['optional'] ?? false) ? 'Opcional' : 'Obligatorio' }}</p>
            <p>{{ implode(', ', $p['options'] ?? []) }} {{ $p['comment'] ?? '' }}</p>
            @foreach ($p['ranges'] ?? [] as $range)
                <p>{{ $range['sex'] ?? 'General' }} · {{ $range['min_age'] ?? '—' }} a {{ $range['max_age'] ?? '—' }} {{ $range['age_unit'] }} · {{ $range['reference'] }}</p>
            <p>Límites {{ $range['low'] ?? '—' }} / {{ $range['high'] ?? '—' }} · Críticos {{ $range['critical_low'] ?? '—' }} / {{ $range['critical_high'] ?? '—' }}</p>
            @endforeach
        </x-filament::section>
    @endforeach
</x-filament::section>
