# Progreso — atributos de contacto

## Completado

- Pruebas RED añadidas y después aprobadas para CRUD persistido, validación de tipo/fecha, CSV con atributos sin consentimiento y filtros de atributos en árboles anidados.
- Migración nullable reversible, modelo, validación, lista autorizada, búsqueda y formulario de contactos ampliados.
- El parser y el worker de importación mantienen los atributos opcionales. La vista previa muestra muestra de valores; se preservan omisión de existentes e idempotencia.
- Constructor y compilador de segmentos cubren provincia, tipo, empresa, origen, fecha de alta y fecha de nacimiento; columnas fijas, SQL parametrizado y reglas de exclusión nulas definidas.
- Documentación de operación y estado actualizada; TOTP permanece opcional y el transporte de correo sigue capturado localmente.

## Pruebas y gates ejecutados

- Focalizadas: 4 pruebas, 40 aserciones, aprobadas.
- Suite completa: 148 pruebas, 872 aserciones, aprobadas.
- Pint aprobado; PHPStan 0 errores.
- `npm run check`: 104 archivos formateados, 66 revisados sin warnings/errors.
- `npm run types:check` aprobado.
- `npm run build` aprobado.
- `docker compose config --quiet` y `git diff --check` aprobados.

## Limitación / siguiente paso operativo

- Inicialmente el host no pudo conectar al hostname Compose `mysql` y Docker no era accesible desde el sandbox. Tras autorización del acceso local a Docker, `app` y `nginx` se reconstruyeron; Compose recreó y dejó sanos app, workers, scheduler, Nginx, MySQL, Redis y Mailpit. La migración `2026_11_27_002500` se aplicó en MySQL sin alterar filas existentes.
- Revisión local: `/login` HTTP 200, Mailpit API HTTP 200, Redis PONG, migración marcada Ran, pruebas focalizadas en Docker aisladas con SQLite/correo array (4/40), y `docker compose ps` muestra app healthy. El compose SMTP apunta al capturador Mailpit; no se habilitó proveedor externo.
- XLSX, edición/mapeo de columnas, etiquetas, compras, preferencias de idioma/zona, edad/cumpleaños y reglas live siguen fuera de este bloque.
