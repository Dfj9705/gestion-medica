# Fase 0 · Arquitectura y bitácora

Laravel 13.49.0 concentra la lógica de la aplicación. Filament 5.12.7 ofrece el panel y Boost 2.11.2 se limita al desarrollo. MySQL mantiene los datos. La aplicación usa UTC internamente. La presentación de fechas de negocio usará America/Guatemala y los importes se expresarán en GTQ con prefijo Q.

## Modelo inicial

- users (id, email único, password cifrada mediante hash) 1 → N sessions (user_id opcional, vínculo lógico).
- password_reset_tokens usa email como clave. Las tablas cache y cache_locks soportan la caché.
- jobs, job_batches y failed_jobs mantienen el trabajo en cola. migrations registra el esquema aplicado.

Se aplicaron las tres migraciones de Laravel por separado en desarrollo y pruebas. No se crearon registros clínicos. El contrato FilamentUser en app/Models/User.php restringe el panel por ambiente, identificador del panel y correo de demostración. Las rutas, el proveedor y tests/Feature/PanelTest.php cubren el acceso.

## Verificación

Se corrigió el fallo HTTP 500 del PHP predeterminado configurando el virtual host con PHP 8.4 por FastCGI. El login en español devolvió 200 y la petición a /.env devolvió 404. Pasaron siete pruebas con quince aserciones, Pint, la validación de Composer y la compilación de Vite. Se corrigió la selección de Codex en boost.json y se actualizó la guía. MCP respondió a consultas de documentación de Laravel 13 y Filament 5.

## Operación prevista

Desarrollo usa logs locales y cola database. Para procesar trabajos ejecutar `php artisan queue:work`. Pruebas usa cola síncrona, correo y sesiones en memoria. Revisar excepciones y trabajos fallidos antes de reintentar. Excluir secretos y contenido clínico de los registros.

Producción queda pendiente de autorización. Preparar primero preproducción, TLS, secretos independientes, APP_DEBUG=false, instalación sin dependencias de desarrollo, recursos compilados y supervisión de workers. Antes de migrar, respaldar base y archivos privados con cifrado y probar restauración aislada. Ante fallos, recuperar la versión anterior compatible con el esquema y evaluar la restauración con el responsable. Definir responsables técnicos, retención, frecuencia y objetivos de recuperación antes de operar.

## Glosario y decisiones abiertas

Una organización representa una entidad administrativa, una marca identifica una oferta y una sede es un punto operativo. El rol agrupa permisos. Falta validar las relaciones entre entidades, si se comparten expedientes y qué roles y usuarios acceden a cada sede. La implementación de estas decisiones requiere revisión y autorización de la siguiente fase.
