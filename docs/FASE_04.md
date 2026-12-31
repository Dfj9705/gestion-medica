# Fase 4 · Captura, revisión y emisión de resultados

La rama incorpora seis Resources con los componentes predeterminados de Filament. Los permisos se asignan por sede con laboratorio. Mantener la clave de Laravel y sus respaldos protegidos. Los archivos, datos de firma, valores, eventos y PDF cifrados dependen de esa clave.

## Instalación

Ejecutar `composer install`, `php artisan migrate` y `php artisan db:seed --class=AccessSeeder`. Verificar `APP_URL` antes de emitir. En producción debe apuntar al dominio público HTTPS de verificación. Los QR ya emitidos conservan la dirección original.

| Resource | Ruta | Acceso |
|---|---|---|
| Captura de resultados | /admin/captura | `results.capture` para exámenes asignados o `results.supervise` para supervisión y desbloqueo |
| Revisión clínica | /admin/revision-clinica | `results.authorize` permite revisar, devolver, corregir y autorizar. `results.void` permite anular con motivo |
| Mi firma y sello | /admin/mi-firma | `reports.sign` para el perfil propio en la sede |
| Plantilla institucional | /admin/membrete | `reports.design` para encabezado, logotipo, contacto, color y pie |
| Informes | /admin/informes | `reports.deliver` en la sede de origen |
| Entregas y avisos | /admin/entregas | `reports.deliver` en la sede de origen |

## Recorrido de prueba

1. Usar exclusivamente datos ficticios. Preparar un examen habilitado y una orden de prueba según la [Fase 3](FASE_03.md). Recibir la muestra, tomar el examen e iniciarlo en la cola de trabajo.
2. Abrir Captura. La versión clínica se obtiene del catálogo aprobado y vigente. Se conserva el precio de la orden. Se puede guardar manualmente o esperar al guardado automático de cambios cada 20 segundos con la pestaña activa. Cinco minutos de inactividad liberan el bloqueo. El supervisor puede liberarlo antes con motivo. El control de secuencia rechaza escrituras desde pestañas obsoletas.
3. Los cambios del catálogo se aplican en la siguiente apertura o comprobación de un borrador activo. Los valores incompatibles se conservan en el historial. Volver a capturar los afectados. Los parámetros eliminados no se trasladan a la versión nueva. Las observaciones internas no se imprimen.
4. Configurar límites explícitos en Versiones clínicas y someter la versión a aprobación. Solo se señalizan valores numéricos si existe una referencia única aplicable. Ante varias coincidencias no se elige una arbitrariamente. Un valor crítico exige confirmación para enviar a revisión. No se suministran umbrales clínicos.
5. Para informes de equipo usar el formato Adjunto. Se conserva el original PDF, JPG o PNG, separado del informe institucional. Límite de aplicación de 10 MiB por archivo, sujeto a PHP, Livewire y MySQL. El panel de revisión ofrece previsualización interna, sin acciones de descarga de borradores. El navegador puede permitir guardar lo que muestra.
6. Un administrador debe comprobar la habilitación profesional antes de conceder permisos. El profesional configura sus datos y aporta imágenes de firma y sello en cada sede. Estas imágenes no certifican una firma electrónica. Debe utilizarse una cuenta distinta de quienes capturaron o modificaron el resultado. Corregir durante la revisión excluye al revisor de la autorización. La autorización múltiple se limita a una misma orden y se revierte íntegramente si un elemento falla.
7. Al completar los exámenes vigentes se genera el PDF con la identidad de origen. El informe agrupa por categoría, identifica la sede procesadora y el profesional y conserva una copia de cada versión. Si todos son adjuntos se genera una portada. El QR solo verifica metadatos. La copia original queda preservada cuando se revoca su vigencia.
8. Correcciones y anulaciones requieren motivo. Una corrección inicia una nueva versión. Tras anular un resultado, el examen queda en proceso hasta tener sustitución o ser anulado por el flujo de órdenes. La autorización de los resultados vigentes emite la versión corregida. No se permiten entregas parciales ni con deuda.
9. Registrar en Informes la entrega efectuada y su destinatario. La revocación marca los avisos pendientes. Para entregas por correo se encola un aviso sin resultados clínicos. Configurar transporte real y `php artisan queue:work` antes de usarlo. Con transporte local de registro o simulación queda pendiente. El personal confirma manualmente los avisos efectuados por otros canales. Registrar una entrega no envía el PDF ni publica un portal.

## Límites de la prueba local

La caja y el portal corresponden a fases posteriores. En las pruebas automatizadas se simula el estado de pago y se usan imágenes ficticias. No se activan exámenes preliminares, no se copian firmas de fotografías y no se inventan formatos especializados. Para revisar con equipos reales quedan pendientes las plantillas clínicas definitivas, los originales autorizados, la impresión física y el dominio de publicación.

## Verificación

En MySQL de pruebas pasaron 57 pruebas con 364 aserciones. Las diez pruebas de resultados incluyen bloqueo y liberación, actualización de catálogos, correcciones, autorización en lote, restricción por sede, guardado desde Livewire, PDF de seis páginas y QR de versiones reemplazadas. Se revisaron visualmente la primera y última página del PDF ficticio y se abrieron en Chrome los seis Resources con perfiles locales. La entrega con pago completo se probó mediante datos de prueba.
