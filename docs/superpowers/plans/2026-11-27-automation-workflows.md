# Automatizaciones — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Implementar flujos versionados y persistentes con disparadores consent/tag/prueba manual y nodos wait/condition/add_tag/end, ejecutados idempotentemente por scheduler y cola.

**Architecture:** Tablas MySQL almacenan definición, versiones publicadas, ejecuciones y pasos. Un validador de dominio acepta una lista acotada sin ciclos; un motor recibe eventos con clave idempotente y encola pasos. Laravel Scheduler despierta ejecuciones vencidas y workers ejecutan pasos revalidando estado y autorización.

**Tech Stack:** Laravel, MySQL, Redis queue/scheduler, Vue 3, Inertia, TypeScript.

**Spec:** `D:\Downloads\SC_Email_Marketing_CODEX.md` §14, §15 y §20; diseño aprobado por la instrucción del usuario de implementar la especificación en `docs/superpowers/specs/2026-11-27-automation-workflows-design.md`.

## Global Constraints

- Mantener UTC en persistencia y `America/Panama` como zona comercial.
- Las pantallas operativas requieren persistencia, autorización en servidor y pruebas.
- En local y pruebas usar datos sintéticos y correo de captura. Prohibir transportes externos.
- Proteger secretos, PII, consentimiento y supresión. No versionar datos reales.
- No integrar Magento en fase 1 ni desplegar, cambiar DNS o enviar correo real sin autorización.

## Review Focus

- JSON con índice/rama fuera de límites o referencias a sí mismo: validación debe rechazar la definición antes de guardar/publicar.
- Evento duplicado: una única ejecución por `automation_version + source_key`.
- Contacto con baja/supresión después del disparador: no ejecutar acción de marketing y cerrar como omitido.
- Pausa durante la espera: no ejecutar hasta reanudar; estados terminados no se reabren.
- Tag archivado o borrado: acción rechazada sin modificar el contacto.

---

### Task 1: Persistencia, validador y API de administración

**Files:** crear migración automation tables, `app/Domain/Automations/AutomationDefinitionValidator.php`, `app/Http/Controllers/AutomationController.php`, pruebas `tests/Feature/AutomationWorkflowTest.php`; modificar `routes/web.php`.

- [ ] Escribir tests para acceso, crear draft, JSON malformado, límite de 30 nodos, rama inválida y publish que crea versión inmutable.
- [ ] Ejecutar el test y observar 404/405 o fallo de esquema antes de implementar.
- [ ] Implementar tablas automation, versions, executions y step executions con FKs/índices/unique keys y validación de nodos.
- [ ] Añadir rutas autorizadas `GET/POST /automations`, `PATCH /automations/{id}`, `POST /automations/{id}/publish`, `POST /automations/{id}/pause`, `POST /automations/{id}/resume`, `POST /automations/{id}/archive`.
- [ ] Repetir tests focalizados; comprobar que versiones publicadas no cambian al editar un draft.

### Task 2: Evento, ejecución idempotente y worker

**Files:** crear `AutomationEngine`, `ProcessAutomationExecution`, `DispatchDueAutomations`, pruebas; modificar `routes/console.php`, `PublicSubscriptionController`, `ContactController`, `TrackingController` y `ContactImportController` solo donde eventos ya sean autorizados.

- [ ] Escribir tests para doble enrolamiento, espera positiva, rama de condición, etiqueta activa, tag archivado y supresión vigente.
- [ ] Ejecutar tests para observar falta de tablas/servicio.
- [ ] Implementar `trigger(string $event, int $contactId, string $sourceKey, array $context = [])` transaccional e idempotente.
- [ ] El worker ejecuta un paso único por lease; wait programa UTC; condiciones usan mapa fijo; add_tag usa transacción y rechaza archivadas; end cierra la ejecución.
- [ ] Integrar solo consent-confirmed y tag-added inicialmente; el endpoint de prueba limita contacto a `.test` y requiere consentimiento elegible.
- [ ] Programar `automations:dispatch-due` cada minuto con `onOneServer`; probar repetición de comando y job.

### Task 3: UI de flujos y estados

**Files:** crear `resources/js/pages/Automations.vue`; modificar `resources/js/components/AppSidebar.vue`, `UX-CONTRACT.md`, `DESIGN.md` solo si el contrato compartido requiere decisión estable.

- [ ] Implementar editor lineal accesible con selección de disparador y nodos, validación visible, estados draft/published/paused/archived, historial de versiones y controles autorizados.
- [ ] Mostrar historial de ejecuciones paginado sin correo ni detalle PII, con estado/paso/próxima fecha y resultado.
- [ ] Probar navegación, validación, estados vacío/error/loading y autorización con Inertia tests.

### Task 4: Verificación y documentación

- [ ] Ejecutar suite completa, Pint, PHPStan, `npm run check`, `npm run types:check`, build, Compose config y suite Docker aislada SQLite/correo array.
- [ ] Aplicar migración en MySQL local, revisar scheduler y HTTP health.
- [ ] Actualizar `docs/IMPLEMENTATION_STATUS.md`, `docs/ARCHITECTURE.md`, `docs/OPERATIONS.md` con resultados y límites reales.
