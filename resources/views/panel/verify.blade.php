<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Verificación del informe</title>
<h1>{{ $code }}</h1><p>{{ $revoked ? 'Documento sin vigencia' : 'Informe auténtico y vigente' }}</p>
<p>{{ $summary['date'] }} · {{ $summary['branch'] }}</p><p>{{ implode(', ', $summary['professionals']) }}</p>
@if($revoked)
<p>{{ $current ? "Reemplazado por $current · $date" : 'No hay una versión vigente.' }}</p>
<p>Solicite el informe actualizado en {{ $summary['branch'] }} indicando el número del informe.</p>
@endif
</html>
