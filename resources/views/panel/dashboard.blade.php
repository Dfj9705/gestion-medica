<x-filament-panels::page>
<style>
.work{--accent:#097269;--edge:#d7e4e4;color:#153440;display:grid;gap:18px;font-size:14px}
.work section,.work details{background:#fff;border:1px solid var(--edge);border-radius:15px;padding:20px;min-width:0}
.work details details{margin:12px 0;padding:14px;background:#f7fafb}
.work summary,.work h2{font-weight:650;font-size:17px;cursor:pointer}
.work p,.work small{color:#526974;line-height:1.55}
.work form,.work .row{display:flex;flex-wrap:wrap;align-items:end;gap:12px;margin-top:14px}
.work label{display:grid;gap:5px;font-size:13px;font-weight:550;flex:1 1 185px}
.work input:not([type=checkbox]),.work select{width:100%;min-width:0;background:white;border-radius:8px;border:1px solid #b9cdd1;padding:9px;color:#153440}
.work button,.work .link{border-radius:8px;background:var(--accent);padding:10px 16px;color:white;font-weight:600;cursor:pointer}
.work button:hover{background:#105856}
.work .warn{color:#9d2929;background:#fff1ed}
.work .hero{background:#103a45;color:white;border:none}
.work .hero p{color:#bce2df}
.work .hero h2{font-size:23px;margin:6px 0}
.work .tag{background:#dff5ee;color:#13564e;border-radius:22px;padding:7px 13px}
.work table{width:100%;text-align:left;margin-top:12px}
.work td,.work th{padding:9px;border-bottom:1px solid var(--edge)}
.work .scroll{overflow:auto}
.work fieldset{display:grid;grid-template-columns:repeat(auto-fit,minmax(185px,1fr));gap:8px;width:100%}
.work fieldset label{display:block}
.work legend{font-weight:650;margin:10px 0}
.work a:not(.link){color:#086862;text-decoration:underline}
</style>
<div class="work">
@if(session('status'))<section role="status">{{session('status')}}</section>@endif
@if($errors->any())<section class="warn" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</section>@endif
<section class="hero">
@if($site?->logo)<img src="{{route('site.logo',$site)}}" alt="Logotipo de la sucursal" style="max-height:56px;max-width:160px">@endif
<p>{{ $site ? 'Sucursal activa' : 'Acceso a sucursales' }}</p>
<h2>{{ $site?->name ?? ($sites->isEmpty() ? 'Sin sedes activas' : 'Selecciona una sucursal') }}</h2>
@if($site)<p>{{ $site->brand->name }} · {{ $user->name }}</p>@endif
@if($sites->count()>1)
<form method="post" action="{{route('select-site')}}">@csrf
<label>Sucursal<select name="branch" required><option value="">Elegir sede</option>
@foreach($sites as $option)<option value="{{$option->id}}" @selected($site?->is($option))>{{$option->brand->name}} · {{$option->name}}</option>@endforeach
</select></label><button>{{$site?'Cambiar de sede':'Ingresar'}}</button>
</form>
@endif
</section>
@if($site)
<section><h2>Módulos habilitados</h2><div class="row">
@forelse($site->modules as $module)<span class="tag">{{config('access.modules.'.$module)}}</span>@empty<p>Sin módulos habilitados.</p>@endforelse
</div></section>
@endif
@if($structure) @include('panel.structure') @endif
@if(!$central && $site?->enabled('administration') && in_array('branch.edit',$grants,true))
<details><summary>Datos de la sucursal</summary>
<form method="post" enctype="multipart/form-data" action="{{route('site.settings',$site)}}">@csrf
@include('panel.settings',['record'=>$site])<button>Guardar datos</button></form>
</details>
@endif
@if($central && $site) @include('panel.roles') @endif
@if($employees!==null) @include('panel.staff') @endif
@include('panel.documents')
@if($entries)
<details><summary>Bitácora de auditoría</summary>
<div class="scroll"><table><thead><tr><th>Fecha · Guatemala</th><th>Usuario</th><th>Sede</th><th>Acción</th><th>Registro</th></tr></thead><tbody>
@foreach($entries as $entry)
<tr><td>{{\Illuminate\Support\Carbon::parse($entry->created_at,'UTC')->timezone('America/Guatemala')->format('d/m/Y H:i')}}</td><td>{{$entry->user_id??'Sistema'}}</td><td>{{$entry->branch_id??'—'}}</td><td>{{['created'=>'Creación','updated'=>'Modificación','deleted'=>'Eliminación','login'=>'Inicio de sesión'][$entry->event]}}</td><td>{{$entry->subject}} #{{$entry->subject_id}}</td></tr>
@endforeach
</tbody></table></div>
<div class="row">@if($entries->previousPageUrl())<a href="{{$entries->previousPageUrl()}}">Anterior</a>@endif @if($entries->nextPageUrl())<a href="{{$entries->nextPageUrl()}}">Siguiente</a>@endif</div>
</details>
@endif
</div>
</x-filament-panels::page>
