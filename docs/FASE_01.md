# Fase 1 · Núcleo multisucursal

## Instalar sobre la Fase 0

Usar el PHP 8.4 de Laragon y las bases separadas del README. Confirmar el nombre y el puerto con `php artisan db:show` y repetir con `--env=testing`. Conservar las claves y respaldar la base y los archivos privados antes de actualizar.

```powershell
composer install
php artisan migrate
php artisan migrate --env=testing
php artisan db:seed --class=AccessSeeder
php artisan boost:update --no-discover
npm ci
npm run build
php vendor/bin/pint --test
php artisan test
```

En desarrollo local con la cuenta ficticia ya creada, ejecutar `php artisan db:seed --class=DemoSeeder`. El seeder requiere la base local indicada en el README, asigna el perfil técnico a esa cuenta y crea dos sedes ficticias. Nunca ejecutarlo en producción. Los datos de la organización real y sus decisiones privadas quedan fuera del repositorio.

## Navegación de Filament

Inicio muestra la sucursal activa, permite cambiar de sede y resume los módulos habilitados. En cualquier módulo, el nombre de la sede en la barra superior permite regresar a Inicio. Cada recurso usa tablas, formularios y acciones de Filament con el tema predeterminado. Los enlaces aparecen según la autorización de la cuenta y la sede activa.

| Menú | Recurso | Ruta |
|---|---|---|
| Estructura | Organizaciones | /admin/organizaciones |
| Estructura | Marcas | /admin/marcas |
| Estructura | Sucursales | /admin/sucursales |
| Seguridad | Usuarios | /admin/usuarios |
| Seguridad | Roles y permisos | /admin/roles |
| Seguridad | Bitácora de auditoría | /admin/auditoria |
| Archivos | Documentos privados | /admin/documentos |

Los recursos vuelven a comprobar la autorización al reanudar una interacción. Si se cambia de sucursal en otra pestaña, volver a abrir el recurso antes de editar. Las acciones de los recursos y los controladores comparten StaffManager, StructureManager y DocumentStore.

## Recorrido de revisión

1. Abrir /admin e ingresar con el usuario demo o el correo de la cuenta local y su contraseña. Elegir Sede Norte. Cambiar a Sede Sur sin cerrar sesión. Una cuenta con una sola sede activa entra directamente.
2. En Estructura → Sucursales, elegir Editar para cambiar encabezado, dirección, teléfono, horario o logotipo. Activar los módulos necesarios. Desactivar registros con dependencias en lugar de eliminarlos.
3. En Seguridad → Roles y permisos, configurar un permiso de consulta para un rol. Crear una cuenta ficticia en Seguridad → Usuarios y asignarle uno o varios roles. Cambiar de sede y asignar la misma cuenta con responsabilidades diferentes.
4. En otra sesión, comprobar que solo se muestran las sedes asignadas. El permiso de edición local no permite cambiar módulos. Un administrador local no puede ampliar sus propias atribuciones ni administrar a otra sede.
5. Para probar Archivos → Documentos privados usar un archivo ficticio PDF, PNG o JPEG de hasta 5 MB. Conceder carga y lectura a la cuenta de prueba. La exportación requiere además el permiso de exportar y genera un listado JSON sin rutas internas. Desactivar el módulo y comprobar que la descarga queda bloqueada.
6. Revisar la bitácora con el perfil técnico. Registra inicios de sesión y altas, cambios y bajas mediante identificadores. El propietario no puede abrirla.

## Modelo y autorización

```mermaid
erDiagram
    ORGANIZATIONS ||--o{ BRANDS : agrupa
    BRANDS ||--o{ BRANCHES : identifica
    ORGANIZATIONS ||--o{ DOCUMENT_SEQUENCES : enumera
    USERS ||--o{ MEMBERSHIPS : recibe
    BRANCHES ||--o{ MEMBERSHIPS : delimita
    MEMBERSHIPS }o--o{ ROLES : asume
    MEMBERSHIPS }o--o{ PERMISSIONS : recibe
    BRANCHES ||--o{ PRIVATE_DOCUMENTS : conserva
    USERS ||--o{ AUDIT_ENTRIES : origina
```

- Tres migraciones incrementales incorporan las tablas de Spatie Permission, el núcleo multisucursal y la configuración por rol. El usuario pertenece a una organización y tiene como máximo una asignación por sucursal. Una sucursal se asocia a una marca y puede habilitar varios módulos.
- Se distinguen dos perfiles de alcance general y nueve roles operativos. El superadministrador gestiona la configuración técnica y consulta auditoría. El propietario puede consultar información clínica en las sedes actuales y futuras de su organización. El panel reserva al perfil técnico la creación de perfiles de alcance general.
- Spatie asigna roles y permisos a cada membresía. BranchAccess combina los permisos directos con los de los roles según la sede. La configuración local de un rol sustituye sus valores predeterminados. El administrador de sucursal comienza con edición local y gestión de personal. Los demás roles operativos empiezan sin permisos implícitos. Los seis permisos financieros son independientes.
- ActiveBranch comprueba la sede de la sesión y la de la URL antes de las operaciones locales. PrivateDocumentPolicy controla descarga, carga y exportación. Los archivos residen en almacenamiento privado y se sirven mediante controladores. La consulta técnica no otorga lectura documental automática.
- DocumentSequence usa la organización y el tipo como clave, con transacción y bloqueo de fila. Un futuro emisor debe invocarlo dentro de su propia transacción. El expediente no reinicia por año ni por sede. BranchAccess::mayApprove rechaza al autor de la operación.
- La bitácora usa fechas UTC y presenta la hora de Guatemala. No registra contraseñas ni contenidos de archivos.

## Verificación y límites

La suite local pasó con 26 pruebas y 202 aserciones. Se corrigieron valores predeterminados en fábricas, expectativas de redirección y errores de formato que detectó CI. Se verificaron el inicio de sesión y el cambio de sede en Chrome. La suite cubre aislamiento entre organizaciones y sedes, delegación, consulta técnica, correlativos, módulos desactivados y descargas por identificador alterado. No se ejecutó una prueba de carga concurrente.

No se implementaron pacientes, expedientes, flujos clínicos o financieros. Sus permisos y reglas base se aplicarán al incorporar cada módulo. Quedan por definir las incompatibilidades específicas entre operaciones y la distribución real de sedes. El segundo factor está aplazado. No hay despliegue ni habilitación para datos reales.
