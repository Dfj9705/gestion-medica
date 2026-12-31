# Fase 3 · Recepción, órdenes y muestras

Implementación en curso. Esta entrega utiliza seis Resources independientes y los componentes predeterminados de Filament.

## Instalación

Ejecutar `composer install`, `php artisan migrate` y `php artisan db:seed --class=AccessSeeder`. Asignar los permisos por sede con laboratorio. La migración no activa exámenes ni asigna permisos de recepción a cuentas reales.

| Resource | Ruta | Permisos |
|---|---|---|
| Órdenes | /admin/ordenes | `orders.manage` y `rates.quote` para confirmar. `orders.resume` permite retomar borradores ajenos. `orders.discount` habilita descuentos y `rates.override` cambios de tarifa con motivo. |
| Muestras de órdenes | /admin/muestras-orden | `samples.manage` |
| Cola de trabajo | /admin/cola | `queue.work` permite tomar e iniciar. `queue.assign` habilita asignación y reasignación. |
| Traslados | /admin/traslados | `samples.manage` en el origen o destino correspondiente |
| Anulaciones | /admin/anulaciones | `orders.cancel` para solicitar y `orders.approve` para autorizar |
| Configuración de recepción | /admin/configuracion-recepcion | `orders.settings` |

## Recorrido de prueba

1. Usar únicamente datos ficticios. Preparar un paciente y una categoría activa. Proponer una versión de examen, aprobarla desde otra cuenta, activar el examen y habilitarlo en Tarifas por sede. Para compartir muestra, los exámenes requieren el mismo tipo y el mismo grupo de compatibilidad explícito en Exámenes. El grupo vacío mantiene muestras separadas.
2. Configurar canales, comprobante en carta o ticket de 80 mm y etiqueta con barras, QR o ambos. Los valores iniciales son los tres canales, carta y ambos códigos. Las etiquetas contienen el correlativo de muestra.
3. Crear un borrador en Órdenes. Seleccionar paciente, prioridad, médico opcional, exámenes o perfiles, destinatarios y canales. El correo requiere dirección. Un tercero requiere identidad y autorización. WhatsApp queda excluido.
4. Revisar y confirmar. Los descuentos individuales excluyen su examen de la base general. La confirmación conserva precios, revisiones, tarifas, descuentos y sede. Asigna el número global, crea tareas y muestras en una transacción y bloquea la edición. Reintentar sobre el mismo borrador devuelve la orden creada. Descargar el comprobante desde la orden.
5. Separar exámenes agrupados antes de recolectar si hace falta otra muestra. Usar Agregar para asociar otra toma a un examen existente. Registrar recolección y recepción o despachar a otra sede y recibir desde Traslados. Un rechazo con motivo conserva la muestra anterior y asigna una nueva a los exámenes afectados. La sede de origen mantiene la orden y los importes.
6. En la cola, comprobar prioridad y orden de llegada, filtros, asignación e historial. Puede iniciarse trabajo sobre una muestra recibida aunque la orden esté pendiente de pago.
7. Solicitar una anulación con motivo desde Órdenes. Se conserva el registro original. Si existe pago parcial o total, indicar devolución o saldo a favor. Con pago o trabajo iniciado se requiere otro autorizador. Una anulación individual conserva las otras tareas.

## Límites de esta entrega

- La captura y autorización de resultados corresponde a Fase 4. La regla de entrega exige orden completada, pago total y autorización de todos los exámenes vigentes. Se prueban esas condiciones con estados simulados. Aún no se envían informes ni se exponen documentos en el portal.
- La anulación registra el ajuste solicitado y su aprobación. Los cobros, movimientos de caja, devoluciones efectivas, saldos y reportes de costos requieren sus módulos posteriores. El comprobante conserva el total original.
- Se generan muestras al confirmar, separar y reemplazar. Desde la muestra principal, Agregar crea una toma adicional para la misma tarea y mantiene el importe original. Se requiere validar la impresión física en el equipo de la sede.
- Composer informó avisos previos en Livewire, nette/php-generator y OpenSpout. Revisar con `composer audit` antes del despliegue.

## Verificación local

Con MySQL se completaron 47 pruebas y 314 aserciones, incluidas 11 pruebas de recepción. Se comprobaron el acceso desde Chrome con tres perfiles, el aislamiento por sede, la confirmación repetida, los descuentos, la muestra compartida, la toma adicional, el traslado, las anulaciones y la regla de entrega. Se generaron PDF en pruebas sin datos de pacientes reales. Se verificaron Composer, Pint y la compilación de Vite.
