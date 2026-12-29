<details><summary>Personal y permisos · {{$site->name}}</summary>
<p>Las asignaciones se aplican a la sede activa. Los permisos directos se suman a los del rol. Administrador de sucursal incluye gestión de personal y edición de sede.</p>
@foreach($employees->concat([null]) as $employee)
@php($assignment=$employee?$assignments->get($employee->id):null)
<details><summary>{{$employee?->name??'Crear cuenta'}} {{$employee?($assignment?'· Asignado':'· Sin asignar'):''}}</summary>
@if($employee)<p>{{$employee->username}} · {{$employee->email}} · {{['technical'=>'Superadministrador','owner'=>'Propietario','staff'=>'Personal'][$employee->access]}}</p>@endif
<form method="post" action="{{route('site.staff',$site)}}">@csrf
@if($employee)<input type="hidden" name="user_id" value="{{$employee->id}}">
@else
<label>Nombre<input name="name" required></label>
<label>Correo<input type="email" name="email" required></label>
<label>Usuario<input name="username" required autocomplete="off"></label>
<label>Contraseña inicial<input type="password" name="password" minlength="12" maxlength="72" required autocomplete="new-password"></label>
@if($technical)<label>Alcance<select name="access"><option value="staff">Personal por sede</option><option value="owner">Propietario de la organización</option><option value="technical">Superadministrador global</option></select></label>@endif
@endif
<fieldset><legend>Roles en esta sede</legend>
@foreach(config('access.roles') as $key=>$label)
@continue(!$central && $key==='branch-admin')
<label><input type="checkbox" name="roles[]" value="{{$key}}" @checked($assignment?->hasRole($key))> {{$label}}</label>
@endforeach
</fieldset>
<fieldset><legend>Permisos directos en esta sede</legend>
@foreach(config('access.permissions') as $key=>$label)
@continue(!$central && !in_array($key,$grants,true))
<label><input type="checkbox" name="permissions[]" value="{{$key}}" @checked($assignment?->permissions->contains('name',$key))> {{$label}}</label>
@endforeach
</fieldset>
<button>{{$employee?'Guardar asignación':'Crear y asignar'}}</button>
</form>
@if($assignment)
<form method="post" action="{{route('site.staff',$site)}}" onsubmit="return confirm('¿Quitar la asignación y permisos de esta sede?')">@csrf @method('DELETE')
<input type="hidden" name="user_id" value="{{$employee->id}}"><button class="warn">Quitar asignación local</button></form>
@endif
@if($central && $employee?->access==='staff')
<form method="post" action="{{route('site.account',[$site,$employee])}}">@csrf
<label>Nombre<input name="name" value="{{$employee->name}}" required></label>
<label>Cuenta en todas las sedes<select name="active"><option value="1">Activa</option><option value="0" @selected(!$employee->active)>Inactiva</option></select></label>
<label>Nueva contraseña opcional<input type="password" name="password" autocomplete="new-password" minlength="12"></label>
<button>Actualizar cuenta</button></form>
@endif
</details>
@endforeach
</details>
