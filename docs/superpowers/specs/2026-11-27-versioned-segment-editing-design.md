# Edición versionada de segmentos — diseño

## Objetivo

Permitir que Admin y Marketing corrijan el nombre, lista y reglas de una audiencia guardada sin reescribir versiones elegidas por borradores o ejecuciones.

## Decisión

- La edición de `/segments/{id}` crea siempre `version + 1` dentro de una transacción y conserva el contenido de versiones anteriores.
- La versión se calcula bajo bloqueo de la definición y versión actual para serializar ediciones concurrentes.
- La pantalla muestra la versión que se está previsualizando y las reglas/lista actuales. El usuario envía un árbol que el validador de servidor vuelve a normalizar.
- Los borradores existentes mantienen su `segment_version_id`; el usuario elige la versión nueva en el borrador que quiera actualizar.
- Solo roles con `contacts.manage` pueden leer y cambiar segmentos. Cada nueva versión agrega una entrada de auditoría sin almacenar datos personales.

## Alternativas

- Mutar la versión actual: descartado porque cambia retroactivamente audiencias referidas por una newsletter.
- Duplicar segmento con nuevo ID: descartado porque separa el nombre lógico y su historial en varias entidades.
- Nueva versión inmutable por guardado: elegida porque mantiene identidad del segmento y referencias explícitas.

## Seguridad y validación

El servidor valida lista, nombre único y árbol con los límites/allowlist existentes, incluyendo etiquetas activas. La consulta de muestra mantiene consentimiento, contactos no archivados y supresión. El formulario no contiene SQL ni puede elegir IDs fuera del catálogo autorizado.

## Verificación

Tests feature de permisos, nueva versión, versión previa inmutable, newsletter fijada a v1, auditoría y validación del árbol. Verificar suite PHP, Pint, PHPStan, formato/lint, TypeScript, build, Compose config y diff.
