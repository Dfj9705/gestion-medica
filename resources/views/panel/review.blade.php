<x-filament::section :heading="$result->definition['name']">
<p>Orden {{ $result->task->order->number }} · {{ $result->task->order->patient->name }} {{ $result->task->order->patient->surname }}</p>
@foreach($result->definition['parameters'] as $i=>$p)
@php($row=$result->payload['values'][$i]??[])
<p>{{ $p['group'] ?? '' }} {{ $p['name'] }}
@if(!empty($row['flag']))<strong>{{ $row['value'] }} {{ $row['flag'] }}</strong>@else{{ $row['value'] ?? '' }}@endif
{{ $p['unit'] ?? '' }} · {{ $p['applied']['reference'] ?? '' }}</p>
@if(isset($row['file']))
<iframe title="Informe original" width="100%" height="480" src="{{ route('result.preview',[$result->id,$row['file']]) }}#toolbar=0"></iframe>
@endif
<p>{{ $row['public'] ?? '' }}</p>
@if(!empty($row['internal']))<p>Interno · {{ $row['internal'] }}</p>@endif
@endforeach
<p>↑ Sobre el rango de referencia · ↓ Bajo el rango de referencia</p>
<p>{{ $result->payload['public'] ?? '' }} {{ $result->payload['order_public'] ?? '' }}</p>
<p>Interno · {{ $result->payload['internal'] ?? '' }} {{ $result->payload['order_internal'] ?? '' }}</p>
<details><summary>Historial</summary>
@foreach(\App\Models\ResultEvent::whereClinicalResultId($result->id)->with('user')->latest('id')->get() as $event)
<p>{{ $event->created_at }} · {{ $event->user->name }} · {{ $event->action }} · {{ $event->details['reason'] ?? '' }}</p>
@endforeach
</details>
</x-filament::section>
