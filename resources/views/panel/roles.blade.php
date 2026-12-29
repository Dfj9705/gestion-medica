<details><summary>Permisos por rol · {{$site->name}}</summary>
<p>Los cambios afectan a quienes tienen ese rol en la sede activa. Los permisos directos de cada persona se conservan.</p>
@foreach(config('access.roles') as $key=>$label)
<details><summary>{{$label}}</summary>
<form action="{{route('site.roles',$site)}}" method="post">@csrf
<input type="hidden" name="role" value="{{$key}}">
<fieldset><legend>Permisos de este rol</legend>
@foreach(config('access.permissions') as $permission=>$name)
<label><input type="checkbox" name="permissions[]" value="{{$permission}}" @checked(in_array($permission,$roleGrants[$key]??[],true))> {{$name}}</label>
@endforeach
</fieldset>
<button>Guardar permisos del rol</button>
</form></details>
@endforeach
</details>
