<details><summary>Organizaciones, marcas y sucursales</summary>
@foreach($structure as $kind=>$items)
@php($label=['organization'=>'Organización','brand'=>'Marca','branch'=>'Sucursal'][$kind])
@foreach($items->concat([null]) as $record)
@continue(!$record && $kind==='organization' && !$technical)
<details><summary>{{$label}} · {{$record?->name ?? 'Crear'}} {{ $record && !$record->active?'(inactiva)':'' }}</summary>
<form action="{{route('structure',['kind'=>$kind,'id'=>$record?->id])}}" method="post" enctype="multipart/form-data">@csrf
@if(!$record && $kind!=='organization')
<label>{{$kind==='brand'?'Organización':'Marca'}}<select name="parent" required><option value="">Selecciona</option>
@foreach($structure[$kind==='brand'?'organization':'brand'] as $parent)<option value="{{$parent->id}}">{{$parent->name}} · #{{$parent->id}}</option>@endforeach
</select></label>
@elseif($record && $kind!=='organization')
<p>{{$kind==='brand'?$record->organization->name:$record->brand->name}}</p>
@endif
<label>Nombre<input name="name" required maxlength="120" value="{{$record?->name}}"></label>
@if($kind==='organization')<label>NIT<input name="tax_id" required maxlength="30" value="{{$record?->tax_id}}"></label>@endif
<label>Estado<select name="active"><option value="1">Activo</option><option value="0" @selected($record && !$record->active)>Inactivo</option></select></label>
@if($kind==='branch')
@include('panel.settings')
<fieldset><legend>Módulos habilitados</legend>
@foreach(config('access.modules') as $key=>$name)
<label><input type="checkbox" name="modules[]" value="{{$key}}" @checked(in_array($key,$record?->modules??[],true))> {{$name}}</label>
@endforeach
</fieldset>
@endif
<button>Guardar</button>
</form>
@if($record && ($technical || $kind!=='organization'))
<form action="{{route('structure',['kind'=>$kind,'id'=>$record->id])}}" method="post" onsubmit="return confirm('¿Eliminar este registro sin dependencias?')">@csrf @method('DELETE')<button class="warn">Eliminar</button></form>
@endif
</details>
@endforeach
@endforeach
</details>
