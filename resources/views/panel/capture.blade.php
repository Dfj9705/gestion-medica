<x-filament-panels::page>
@php($result = $this->record())
@php($event = \App\Models\ResultEvent::whereClinicalResultId($result->id)->latest('id')->first())
<x-filament::section :heading="$result->task->name.' · Orden '.$result->task->order->number">
<p>Expediente {{ $result->task->order->patient->number }} · {{ $result->task->order->patient->name }} {{ $result->task->order->patient->surname }}</p>
<p>{{ $event?->action }} · {{ $event?->user?->name }} · {{ $event?->created_at?->timezone('America/Guatemala')?->format('d/m/Y H:i:s') }}</p>
@if(isset($event->details['reason']))<p>{{ $event->details['reason'] }}</p>@endif
@if(!empty($result->payload['removed']))<p>Parámetros retirados y conservados en el historial · {{ implode(', ', $result->payload['removed']) }}</p>@endif
<p>↑ Sobre el rango de referencia · ↓ Bajo el rango de referencia</p>
</x-filament::section>
<form wire:submit="save" wire:poll.20s="autosave">
@foreach($result->definition['parameters'] as $i=>$parameter)
@php([$flag,$critical]=app(\App\Services\Results::class)->flags($parameter,$this->data['values'][$i]['value']??null))
@if($flag || $critical)<p><strong>{{ $parameter['name'] }} · {{ $this->data['values'][$i]['value'] }} {{ $flag }} {{ $critical ? 'Advertencia de valor crítico' : '' }}</strong></p>@endif
@endforeach
{{ $this->form }}
<x-filament::button type="submit">Guardar borrador</x-filament::button>
<x-filament::button wire:click="save(true)">Enviar a revisión</x-filament::button>
</form>
</x-filament-panels::page>
