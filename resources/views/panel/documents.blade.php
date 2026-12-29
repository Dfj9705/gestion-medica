@if($site && array_intersect(['documents.create','documents.read'],$grants))
@foreach($site->modules as $module)
<details><summary>Documentos privados · {{config('access.modules.'.$module)}}</summary>
@if(in_array('documents.create',$grants,true))
<form method="post" enctype="multipart/form-data" action="{{route('site.upload',[$site,$module])}}">@csrf
<label>Nombre del documento<input name="name" required maxlength="120"></label>
<label>PDF, PNG o JPEG · hasta 5 MB<input name="file" type="file" accept=".pdf,.png,.jpg,.jpeg" required></label>
<button>Guardar documento</button>
</form>
@endif
@if(in_array('documents.read',$grants,true))
@forelse($documents->get($module,[]) as $file)
<div class="row"><a href="{{route('site.download',[$site,$file])}}">{{$file->name}}</a><small>{{$file->created_at->timezone('America/Guatemala')->format('d/m/Y H:i')}}</small></div>
@empty<p>No hay documentos en este módulo.</p>@endforelse
@if(in_array('documents.export',$grants,true))<div class="row"><a class="link" href="{{route('site.export',[$site,$module])}}">Exportar listado JSON</a></div>@endif
@endif
</details>
@endforeach
@endif
