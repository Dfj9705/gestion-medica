<ol>
@foreach ($record->history as $item)
<li>{{ $item['at'] }} · {{ $item['event'] }} · Usuario #{{ $item['user'] }}
@if(isset($item['assignee'])) · Responsable #{{ $item['assignee'] }} @endif
@if(isset($item['reason'])) · {{ $item['reason'] }} @endif
@if(isset($item['replacement'])) · Reemplazo ID {{ $item['replacement'] }} @endif
</li>
@endforeach
</ol>
