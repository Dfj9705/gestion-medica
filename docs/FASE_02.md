# Fase 2 · Directorio y catálogo clínico

Implementación en revisión. Los doce Resources usan los estilos predeterminados de Filament. Se requiere una sede activa con laboratorio y los permisos correspondientes.

## Puesta en marcha

Ejecutar `php artisan migrate` y `php artisan db:seed --class=AccessSeeder`. En la instalación local de demostración, `php artisan db:seed --class=DemoSeeder` concede a la cuenta demo permisos explícitos para gestionar catálogo y tarifas y consultar precios en las dos sedes de prueba. La aprobación requiere otro usuario autorizado.

Para cargar borradores en local, usar un CSV UTF-8 separado por comas con columnas categoria y nombre. Mantenerlo fuera del repositorio.

```sh
php artisan catalog:import-drafts "ruta/archivo.csv" --organization=DEMO-LOCAL
```

La carga valida el archivo antes de guardar. Genera códigos provisionales y crea categorías y exámenes inactivos. Al repetir el archivo reconoce el nombre original aunque se haya editado en el panel. Un nombre diferente en el archivo se interpreta como un elemento nuevo. Revisar los cambios desde Categorías y Exámenes. Los documentos originales, precios reales y datos personales quedan fuera de Git.

## Operación

- Pacientes usa `patients.manage`. El número es correlativo por organización. Se admite edad declarada con fecha y unidad. El documento repetido bloquea el registro y la coincidencia de nombre, apellido y nacimiento exige justificación.
- Fusiones requiere `patients.merge` para solicitar con motivo y `patients.approve` para que otra persona apruebe en la sede. Se conserva el expediente original vinculado al destino.
- Clínicas y Médicos usan `directory.manage`. Verificar el colegiado y las asociaciones con sedes y clínicas.
- Con `catalog.manage`, revisar categorías, muestras, unidades, exámenes y perfiles. Preparar en Versiones clínicas la definición, el precio ordinario y la vigencia. Otra persona con `catalog.approve` debe aprobarla. Para corregir una versión se crea una revisión. Activar la categoría y el examen una vez vigente la aprobación.
- Con `rates.manage`, habilitar el examen en Tarifas por sede y definir opcionalmente un precio especial. Entre registros vigentes prevalece el inicio más reciente. Horarios especiales admite día semanal o fecha festiva.
- Con `rates.quote`, simular el total en quetzales. Cambiar la tarifa exige `rates.override` y motivo. La simulación devuelve los precios y versiones seleccionados. No genera órdenes ni registra cobros.

## Criterios de simulación pendientes de revisión

Se usa la hora de Guatemala, con inicio incluido y fin excluido. Las franjas pueden cruzar medianoche. Una fecha festiva configurada sustituye el horario semanal de ese día. En automático se conserva el precio ordinario si falta el especial. Los perfiles suman componentes únicos o aplican un importe fijo. Si dos perfiles fijos comparten un examen, la simulación pide resolver la coincidencia.

Quedan pendientes la validación del catálogo definitivo, códigos, precios, parámetros, referencias, vigencias, horarios y festivos. No se deducen de fotografías.

## Verificación

En Laragon con MySQL, `php artisan test` completó 36 pruebas y 257 aserciones. Pasaron Pint y la compilación de Vite. Se verificaron la edición desde Filament, la repetición de la carga y el acceso en Chrome a Categorías, Exámenes, Versiones clínicas y Tarifas por sede.
