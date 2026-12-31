<strong>{{ $site->name }}</strong>
<p>Solicitud #{{ $order->number }} · {{ $order->status }}<br>
{{ $order->confirmed_at }}<br>
{{ $order->patient->name }} {{ $order->patient->surname }}</p>
@foreach ($order->quote['lines'] as $line)
@php($task = $order->tasks->firstWhere('exam_version_id', $line['version_id']))
<p>{{ $task->name }} · {{ $line['included'] ? 'Incluido' : ($line['special'] ? 'Especial' : 'Ordinaria') }}
Q {{ $line['price'] }} {{ $task->status === 'Anulado' ? '· Anulado' : '' }}</p>
@endforeach
@foreach ($order->quote['packages'] as $package)
@if(isset($package['price']))
<p>{{ $package['code'] }} Q {{ $package['price'] }}</p>
@endif
@endforeach
<p>Subtotal Q {{ $order->quote['subtotal'] }}<br>
Descuentos Q {{ number_format(array_sum(array_column($order->quote['discounts'], 'amount_cents')) / 100, 2) }}<br>
Total al confirmar Q {{ $order->quote['total'] }}</p>
