# Seguimiento de implementación

Especificación maestra revisada completa el 26 de noviembre de 2026.

| Hito                    | Dependencia                | Estado                                           |
| ----------------------- | -------------------------- | ------------------------------------------------ |
| 1. Base e identidad     | Entorno local              | Base operativa, con pendientes de administración |
| 2. Audiencia            | Identidad y permisos       | En curso. Directorio inicial de sucursales       |
| 3. Contenido y campañas | Audiencia                  | Pendiente                                        |
| 4. Envío por colas      | Campañas                   | Pendiente                                        |
| 5. Tracking y reportes  | Envío y consentimiento     | Pendiente                                        |
| 6. Automatizaciones     | Campañas, tracking y envío | Pendiente                                        |
| 7. Producción           | Hitos previos              | Pendiente                                        |

## Hito 1

- Git inicializado desde un directorio vacío. Starter oficial Vue adaptado a Laravel 13, Fortify, Inertia, TypeScript, Tailwind y Vite. Composer y npm usan lockfiles.
- Migraciones de usuarios, sesiones, credenciales TOTP, recuperación de contraseña y auditoría. Registro público y passkeys deshabilitados. Administradores y aprobadores pasan por enrolamiento TOTP antes de acceder al panel.
- Comandos interactivos de alta administrativa y revocación de sesiones por ID. Directorio de usuarios paginado de solo lectura y acceso limitado al administrador.
- Docker Compose con Nginx, PHP-FPM, MySQL 8.4, Redis, worker, scheduler y Mailpit. El worker usa Laravel Queue; Horizon está pendiente. PHP bloquea los transportes externos.
- Pendientes: administración de cuentas y permisos desde el panel, auditoría ampliada, y verificación del flujo completo en navegador.

## Hito 2

- Sucursales con código único normalizado, nombre, estado y almacenamiento para metadatos. El directorio permite crear, editar y desactivar desde Vue. El servidor autoriza a administradores con TOTP y registra cambios en la misma transacción.
- Elección inicial: conservar sucursales desactivadas para mantener referencias históricas. El alcance por sucursal entra con las relaciones entre usuarios, sucursales y contactos.
- Pendientes: contacto y relaciones, permisos por sucursal, listas, consentimiento, supresión, importación CSV/XLSX, segmentos, edición de metadatos y contratos API de audiencia.

## Verificación

- `php artisan test --filter IdentityBoundaryTest` — 4 pruebas aprobadas.
- `php artisan test --filter BranchAdministrationTest` — 2 pruebas aprobadas. Antes de implementar las rutas, ambas fallaron con 404.
- `php artisan test` — 48 pruebas, 161 aserciones. Pint y PHPStan pasaron sin errores. TypeScript, formato y lint del frontend también pasaron.
- `composer validate --strict` — manifiesto y lockfile válidos. Composer no reportó avisos en la actualización del lockfile. `npm audit --omit=dev` reportó cero vulnerabilidades.
- Verificación HTTP nativa del hito 1 con SQLite — migraciones aplicadas, login y CSS respondieron 200, registro 404, dashboard sin login 302.
- Docker — compilación de ambas imágenes, arranque de siete servicios y migraciones MySQL comprobados. Login, salud y recursos del login respondieron 200, registro 404, y dashboard y sucursales sin sesión 302. Mailpit confirmó captura sintética. Un 404 de CSS al mezclar builds se resolvió ajustando las fuentes de Tailwind y reconstruyendo.
- La suite inicial en Docker devolvió 419 al heredar APP_ENV=local. Se aisló la configuración en phpunit.xml y se verificó `docker compose exec -e APP_ENV=testing app php artisan test` con 48 pruebas aprobadas y 161 aserciones. El comando completo `composer test` pasó en Docker después de fijar el límite de memoria de PHPStan en 512 MB.
- Incidencias del entorno: Docker Desktop estaba apagado y se inició. La imagen PHP Bookworm local devolvía `exec format error`; PHP 8.4 Trixie arrancó. Una compilación paralela interrumpió BuildKit con EOF. Se reintentó con concurrencia reducida. El puerto 8080 estaba ocupado y este entorno usa 8082.

No hubo despliegue, cambios DNS ni envíos externos.
