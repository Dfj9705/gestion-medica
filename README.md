# Gestión Médica

Base de desarrollo en español. La [Fase 1](docs/FASE_01.md) incluye administración multisucursal, control de acceso, documentos privados y auditoría. La [Fase 2](docs/FASE_02.md) incorpora el directorio, el catálogo clínico y las tarifas por sede. La [Fase 3](docs/FASE_03.md) incorpora recepción, órdenes, muestras, traslados y cola de trabajo. La [Fase 4](docs/FASE_04.md) incorpora captura, revisión, informes y verificación por QR. El plan completo se conserva fuera del repositorio público.

## Instalación en Laragon

1. Usar PHP 8.4 con intl, mbstring, XML, DOM, fileinfo, OpenSSL, PDO MySQL y zip. Comprobar con `php -v` y `php -m`. Se probaron PHP 8.4.14, MySQL 8.4.3, Composer 2.8.4 y Node 22.23.2.
2. Crear las bases vacías `gestion_medica` y `gestion_medica_test`. Dar a cada usuario permisos solo en su base. Copiar .env.example a .env y .env.testing y completar las conexiones. Ajustar el puerto local (13306 en la plantilla). En .env.testing configurar APP_ENV=testing y DB_DATABASE=gestion_medica_test.
3. En el asistente de creación de usuario usar demo@example.test con una contraseña aleatoria. Para una instalación nueva, ejecutar desde la raíz los comandos siguientes. Conservar las claves en instalaciones existentes. Verificar cada nombre de base antes de migrar.

```powershell
composer install
php artisan key:generate
php artisan key:generate --env=testing
php artisan db:show
php artisan db:show --env=testing
php artisan migrate
php artisan migrate --env=testing
npm ci
npm run build
php artisan make:filament-user
php artisan db:seed --class=DemoSeeder
```

4. En instalaciones existentes con esa cuenta, omitir su creación. Configurar el virtual host gestion-medica.test en loopback, con raíz public y PHP 8.4. Abrir http://gestion-medica.test/admin y comprobar inicio y cierre de sesión. El usuario solo tiene acceso en local y testing.
5. Ejecutar `php artisan test` y `php vendor/bin/pint --test`. La suite usa transacciones en MySQL. No requiere borrar tablas.

## Codex y Boost

Ejecutar `php artisan boost:install` seleccionando Codex, MCP, guías y habilidades. Comprobar que .codex/config.toml usa el PHP de Laragon correcto con argumentos artisan y boost:mcp. Para comprobar el registro local en una terminal dedicada, usar `$env:CODEX_HOME="$PWD\.codex"` y `codex mcp get laravel-boost`. Este perfil es independiente del perfil habitual. Tras cambiar dependencias ejecutar `php artisan boost:update` y verificar la guía propia en AGENTS.md. Solo usar datos ficticios.

## Entregas

Usar Conventional Commits con alcance y ramas por fase. Revisar el diff, ejecutar pruebas y abrir un PR a main. Ningún flujo publica versiones ni despliega. Consultar [arquitectura y bitácora](docs/FASE_00.md).
