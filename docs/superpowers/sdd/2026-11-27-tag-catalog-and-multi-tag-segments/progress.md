# Progreso — catálogo y reglas multi-etiqueta

- RED inicial: las pruebas fallaron porque no había catálogo `/tags`, columna `archived_at`, operadores multi-etiqueta ni protección de asignación archivada.
- GREEN: migración, catálogo paginado con crear/renombrar/archivar/restaurar/auditoría/usos, navegación, estados archivados en ficha y selector multi-etiqueta nativo.
- RED de importación: la vista previa aceptaba etiqueta archivada; el worker no revalidaba una carrera. GREEN: filas se invalidan en mapeo y el worker revierte el lote si el estado cambió.
- TDD backend focalizado: 42 pruebas / 396 aserciones.
- Suite completa: 172 pruebas / 1113 aserciones.
- Pint aprobado; PHPStan 0 errores.
- Frontend: `npm run check` — formato 113 archivos y lint 67 archivos; `npm run types:check`; `npm run build` (3660 módulos) aprobados.
- `docker compose config --quiet` y `git diff --check` aprobados.
- Migración SQLite comprobada por RefreshDatabase/tests. MySQL/Compose pendientes: Docker daemon deniega `npipe:////./pipe/docker_engine`; host no resuelve `DB_HOST=mysql`. Último intento verificado: `docker compose ps`, `up -d --no-build` y migración host fallan por estos límites de entorno.
- No se activó proveedor externo, no se integró Magento y no se enviaron mensajes reales.
