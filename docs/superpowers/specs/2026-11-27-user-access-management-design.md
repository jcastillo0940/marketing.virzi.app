# Administración de cuentas y acceso — diseño

## Intención

Permitir que los administradores gestionen desde el panel las cuentas internas existentes y nuevas, asignen uno de los cinco roles ya soportados, desactiven/reactiven cuentas y revoquen sus sesiones. Esto completa el ciclo administrativo básico del hito 1 sin alterar las comprobaciones de permisos que ya protegen contactos, campañas y reportes.

## Objetivos

- Mantener registro público cerrado y exigir autorización `identity.manage` en cada ruta del servidor.
- Crear cuentas mediante invitación: contraseña aleatoria no conocida por el administrador, enlace de verificación y enlace de restablecimiento de contraseña enviados por el transporte local capturado.
- En `local` y `testing`, aceptar únicamente direcciones terminadas en `.test`; nunca exponer un transporte externo.
- Editar nombre, correo y rol; un cambio de correo invalida la verificación anterior.
- Suspender/reactivar cuentas y revocar sesiones al cambiar rol, correo o estado.
- Impedir que un administrador cambie su propio rol o estado desde el panel y que una transacción deje cero administradores activos y verificados. Cambiar el correo del último administrador también se bloquea porque invalida su verificación.
- Auditar altas, cambios de acceso, suspensiones y reactivaciones sin guardar correos, contraseñas, tokens ni contenido de notificaciones en propiedades de auditoría.
- Rechazar en cada petición web una sesión perteneciente a una cuenta desactivada.
- Mantener TOTP opcional conforme a la instrucción expresa del usuario.

## No objetivos de este bloque

- No crear roles personalizados ni editar la matriz de permisos en la base de datos. Los permisos seguirán ligados a los roles predefinidos de `App\\Domain\\Identity\\Role`; la normalización de `roles`, `permissions` y asignaciones será un bloque de autorización posterior.
- No administrar asignaciones de sucursal aquí. Los alcances de sucursal se implementarán junto con la revisión de todos los listados, exportaciones, audiencias y jobs que dependen de ellos.
- No configurar SMTP/SES ni enviar invitaciones reales. En local las notificaciones se capturan en Mailpit; fuera del transporte permitido, la creación no debe dejar una cuenta parcialmente invitada.
- No habilitar registro público ni imponer TOTP.

## Enfoques considerados

1. **Extender los roles enum actuales — elegido.** Mantiene una sola fuente de autorización compatible con las rutas y jobs existentes, facilita migración sin cambiar la matriz de acceso en uso y permite completar el ciclo de cuentas ahora. Su límite es que los permisos no son editables desde datos.
2. **Migrar de inmediato a roles/permisos relacionales y alcances dinámicos.** Se acerca al esquema final de la especificación, pero obliga a cambiar todos los consumidores de `User::allows`, datos de sucursal y filtros de audiencia/exportación en el mismo cambio. Se dividirá en un diseño y una migración propios para poder verificar el aislamiento completo sin mezclarlo con la gestión de cuentas.

## Diseño funcional y técnico

- `GET /users` seguirá siendo la lista paginada y añadirá estado, búsqueda por nombre/correo y acciones disponibles para el actor.
- `POST /users` crea un usuario habilitado pero con correo no verificado, guarda una contraseña aleatoria criptográficamente segura y emite notificaciones de verificación y restablecimiento. La ruta `verified` mantiene el panel inaccesible hasta verificar el correo. Si un envío falla parcial o totalmente, el alta queda persistida y no verificada; la UI lo identifica como pendiente y permite reenvío limitado. No se registran secretos ni excepciones del mailer.
- `PATCH /users/{user}` valida nombre, correo normalizado y `Role::enum`. Si cambia correo, limpia `email_verified_at` y emite nuevos enlaces. Si cambia rol, revoca sesiones.
- `PATCH /users/{user}/status` activa o suspende; suspender revoca sesiones de base de datos y rota el `remember_token`. No se confía en botones ocultos.
- `POST /users/{user}/revoke-sessions` ofrece revocación independiente, rota el `remember_token` y registra la acción.
- `EnsureActiveAccount` se ejecuta dentro del grupo web después de iniciar sesión: una sesión autenticada de cuenta inactiva se cierra e invalida y la petición continúa como invitado. Esto permite completar rutas públicas de verificación/restablecimiento, pero el login y las rutas protegidas excluyen cuentas suspendidas. Los enlaces firmados existentes conservan su expiración normal tras la reactivación; esta no crea una sesión.
- Las transiciones y auditoría se escriben en transacción. Los cambios que afecten al último administrador bloquean/serializan el conjunto de cuentas admin y comprueban que queda al menos un admin activo y verificado.
- `Users.vue` conserva la tabla existente y añade formularios/modal accesibles, estados vacíos/errores/éxito y acciones con confirmación. Los permisos efectivos por rol se explican cerca del selector sin prometer edición de permisos.
- El directorio no expone hashes, token de reset, secretos TOTP, códigos de recuperación, IP ni identificadores de sesión.

## Decisiones pendientes para bloques posteriores

- Migrar el mapa fijo de roles a catálogo relacional y administrar roles/permisos granulares.
- Añadir alcances de sucursal y probar contactos, reportes, exportaciones, campañas y jobs contra esos alcances.
- Preparar el canal de invitación de producción cuando exista un proveedor autorizado y verificado.

## Verificación requerida

- Pruebas de permisos de servidor, creación/invitación capturada, roles permitidos, normalización/duplicados, reenvío limitado, cambio de correo y verificación, sesión revocada, cuenta inactiva, último administrador, auto-democión y auditoría sin PII/secreto.
- Suite PHP, Pint, PHPStan, lint/format frontend, TypeScript, build y `git diff --check`.
- Inspección en navegador de la lista, alta, edición, estados de error y confirmación, con teclado y ventana estrecha; revisar el flujo de perfil de usuarios como pantalla hermana.
- Prueba Compose aislada en SQLite en memoria con `APP_ENV=testing` y `MAIL_MAILER=array`; validar por separado que el panel operativo sigue usando Mailpit y MySQL.
