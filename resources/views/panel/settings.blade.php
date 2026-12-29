@foreach(['header'=>'Encabezado','phone'=>'Teléfono','address'=>'Dirección','hours'=>'Horario'] as $field=>$label)
<label>{{$label}}<input name="{{$field}}" maxlength="255" value="{{$record?->$field}}"></label>
@endforeach
<label>Logotipo · hasta 2 MB<input type="file" name="logo" accept="image/png,image/jpeg,image/webp"></label>
