<!doctype html><html lang="es"><meta charset="utf-8">
<style>@page{margin:36pt 36pt 46pt}body{font:10pt "DejaVu Sans"} h2,h3{color:{{ $style['color'] ?? '#173659' }};page-break-after:avoid}table{width:100%;border-collapse:collapse;table-layout:fixed}td,th{padding:4pt;border-bottom:1px solid #ddd;text-align:left;overflow-wrap:anywhere}p{overflow-wrap:anywhere} .signature{page-break-inside:avoid;margin-bottom:18pt} .verify{page-break-inside:avoid; margin-top:16pt} .verify img{display:block;margin-bottom:6pt} td{vertical-align:top}</style>
<body>
@if(!empty($style['logo']))<img src="{{ $style['logo'] }}" height="50">@endif
<h2>{{ $branch->brand->name }} · {{ $summary['branch'] }}</h2>
<p>{{ $style['header'] ?? $branch->header }}<br>{{ $style['contact'] ?? $branch->address.' '.$branch->phone }}</p>
<h3>{{ $code }} · {{ $summary['date'] }}</h3>
@if($revision>1)<strong>Informe corregido · {{ $summary['date'] }}</strong>@endif
<p>Orden {{ $order->number }} · Expediente {{ $order->patient->number }}<br>
{{ $order->patient->name }} {{ $order->patient->surname }} · {{ $order->patient->sex }}
@if($physician)<br>Médico referente · {{ $physician->name }}@endif</p>
@foreach($results->pluck('payload.order_public')->filter()->unique() as $note)<p>{{ $note }}</p>@endforeach
@foreach($results->groupBy('definition.category') as $category=>$items)
<h2>{{ $category }}</h2>
@foreach($items as $result)
<h3>{{ $result->definition['name'] }}</h3>
<p>{{ $result->signer['branch'] }} · {{ $result->signer['name'] }}</p>
@if($result->definition['type'] !== 'file')
<table><tr><th>Parámetro</th><th>Resultado y unidad</th><th>Referencia</th></tr></table>
@endif
@foreach($result->definition['parameters'] as $i=>$p)
@php($row=$result->payload['values'][$i]??[])
@if(isset($row['file']))<p>Informe original adjunto por separado.</p>
@elseif(isset($row['value']))
@if(!empty($p['group']))<strong>{{ $p['group'] }}</strong>@endif
@if(mb_strlen($row['value'])>120)
<p>{{ $p['name'] }} · {{ $row['value'] }} {{ $p['unit'] ?? '' }} {{ $p['applied']['reference'] ?? '' }}</p>
@else
<table><tr><td>{{ $p['name'] }}</td><td>
@if(!empty($row['flag']))<strong>{{ $row['value'] }} {{ $row['flag'] }}</strong>@else{{ $row['value'] }}@endif
{{ $p['unit'] ?? '' }}</td><td>{{ $p['applied']['reference'] ?? '' }}</td></tr></table>
@endif
@endif
@if(!empty($row['public']))<p>{{ $row['public'] }}</p>@endif
@endforeach
@if(!empty($result->payload['public']))<p>{{ $result->payload['public'] }}</p>@endif
@endforeach
@endforeach
<p>↑ Sobre el rango de referencia · ↓ Bajo el rango de referencia</p>
@foreach($results->unique('approved_by') as $r)
<div class="signature"><img height="48" src="{{ $r->signer['signature'] }}"> <img height="48" src="{{ $r->signer['seal'] }}"><br>
{{ $r->signer['name'] }} · {{ $r->signer['title'] }} · Colegiado {{ $r->signer['registration'] }}</div>
@endforeach
<div class="verify"><img width="110" src="data:image/png;base64,{{ $qr }}"><div>Verificar vigencia · {{ $code }}</div></div>
<p>{{ $style['footer'] ?? '' }}</p></body></html>
