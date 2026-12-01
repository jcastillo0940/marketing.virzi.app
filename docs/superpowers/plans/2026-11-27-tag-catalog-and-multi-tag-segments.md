# Catálogo de etiquetas y reglas por grupos — plan de implementación

**Estado:** implementación y gates de código completados. Migración MySQL/Compose pendiente por acceso denegado al daemon Docker.

**Goal:** Administrar etiquetas globales de forma reversible y filtrar segmentos por cualquiera/todas las etiquetas.

**Architecture:** Añadir archivo `archived_at` a `tags`, un controlador autorizado y auditado, y una pantalla `/tags`. Extender el árbol existente con operadores multi-etiqueta y compilar `EXISTS`/conteo parametrizados; preservar las reglas antiguas por ID.

**Tech Stack:** Laravel, Inertia, Vue 3, TypeScript, MySQL, SQLite de prueba.

**Spec:** `docs/superpowers/specs/2026-11-27-tag-catalog-and-multi-tag-segments-design.md`; maestro §5, §8, §11 y §12.

## Restricciones

- El consentimiento vigente y la supresión prevalecen sobre reglas de segmentos.
- Todo timestamp persiste en UTC; no se infiere ni agrega PII.
- Solo `contacts.manage` puede modificar catálogo y reglas.
- Ningún transporte externo, Magento ni datos reales.

## Tareas 1 y 2 — Completadas

- [x] Pruebas RED para CRUD, relaciones, archivo/restauración, usos y conflictos de nombres.
- [x] Pruebas RED para asignación/importación prohibida y conservación de etiquetas archivadas preexistentes.
- [x] Prueba RED de carrera entre mapeo y worker; el lote ahora revierte si se archivó la etiqueta.
- [x] Catálogo paginado, política reversible, autorización backend y auditoría.
- [x] Validación `has_any`/`has_all`, máximo 20 IDs activos y consulta parametrizada en árbol booleano.
- [x] Selectores nativos accesibles; opciones activas vienen del servidor.
- [x] Suite completa — 172 pruebas / 1113 aserciones.

## Gates y ambiente

- [x] Pint aprobado y PHPStan 0 errores.
- [x] `npm run check`: 113 archivos formateados, 67 lint sin advertencias.
- [x] `npm run types:check` y `npm run build` (3660 módulos).
- [x] `docker compose config --quiet` y `git diff --check`.
- [ ] Migración MySQL, rebuild/reinicio Compose y verificación de login, Redis, Mailpit y navegador.
- Nota: daemon deniega acceso a `npipe:////./pipe/docker_engine`; MySQL no es accesible desde el host porque `mysql` resuelve solo en la red Compose. Reintentar la tarea pendiente al recuperar acceso.
