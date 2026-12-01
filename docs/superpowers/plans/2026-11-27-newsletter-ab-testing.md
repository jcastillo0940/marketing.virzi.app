# Pruebas A/B de newsletters — Plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans para implementar cada tarea con TDD. Los pasos usan casillas (`- [ ]`).

**Goal:** Implementar variantes A/B con muestra estable, ventana de prueba, ganador y liberación de audiencia restante integrados en el flujo de newsletter local.

**Architecture:** Extender borradores, snapshots y entregas existentes; servicios de dominio coordinan asignación y resolución dentro de transacciones. Un comando minucial resuelve pruebas vencidas y reusa el outbox existente.

**Tech Stack:** Laravel, PHP, Inertia, Vue 3, TypeScript, MySQL, Redis, SQLite de prueba, Mailpit local.

**Spec:** `docs/superpowers/specs/2026-11-27-newsletter-ab-testing-design.md`; especificación maestra §§8, 9, 11, 13 y 21.

## Global Constraints

- No Magento, IA, dependencia paga, despliegue, DNS ni transporte externo.
- Local y testing usan `.test`, Mailpit/array y A/B limitado a 100 destinatarios sintéticos.
- Persistir UTC; presentar duración y programaciones con `America/Panama`.
- Consentimiento, supresión, frecuencia, permisos del servidor, auditoría sin PII y outbox idempotente prevalecen.
- `can_send_real` permanece `false`.

## Review Focus

- Audiencias demasiado pequeñas o porcentaje que redondea: preflight bloquea antes de snapshot y no aprueba.
- Contacto repetido o IDs maliciosos: asignación única por pareja run/contact y cada contacto aparece una sola vez.
- Variantes cambiadas luego de aprobar: workers usan únicamente snapshot de la ejecución.
- Clics repetidos, variantes con cero aceptados o empate: tasas se deduplican y se exige ganador manual ante dato insuficiente.
- Pausa, cancelación, baja y concurrencia del scheduler: no se liberan entregas prematuramente ni se vuelve a enviar una variante.

---

### Task 1: Asignación estable de cohortes

**Files:**

- Create: `app/Domain/Campaigns/AbTestAssignment.php`
- Test: `tests/Unit/AbTestAssignmentTest.php`

**Interface:** `assign(int $runId, array $contactIds, int $testPercent): array<int, 'A'|'B'|null>`; `null` representa espera. Ranking HMAC con `APP_KEY`; reparto equilibrado.

- [x] Escribir pruebas para estabilidad, exclusividad, reparto, espera, IDs duplicados y validación de tamaño/porcentaje.
- [x] Ejecutar el filtro y confirmar RED por clase ausente.
- [x] Implementar asignador determinista y rechazo de entrada inválida.
- [x] Repetir el filtro y confirmar GREEN (3 pruebas/12 aserciones).

### Task 2: Persistencia y edición del borrador

**Files:**

- Create: `database/migrations/2026_11_27_002900_add_ab_testing_to_newsletters.php`
- Modify: `app/Http/Controllers/NewsletterController.php`, `resources/js/pages/Newsletters.vue`
- Test: `tests/Feature/NewsletterAbTestTest.php`

**Interface:** Campos del borrador `ab_enabled`, `ab_test_percent`, `ab_duration_minutes`, `ab_metric`, `ab_variant_b`. Variantes B validan los campos editor existentes; clic automático exige tracking.

- [x] RED: persistencia, validación server-side, autorización y error de clic sin tracking.
- [x] Migrar con columnas defaults compatibles; construir y editar variante B en editor.
- [x] Ejecutar pruebas de borrador — 2 pruebas/20 aserciones — y TypeScript sin errores.

### Task 3: Snapshot, muestra y exclusividad

**Files:**

- Modify: `app/Http/Controllers/NewsletterRunController.php`, `database/migrations/2026_11_27_003000_add_ab_assignment_to_runs_and_deliveries.php`
- Test: `tests/Feature/NewsletterAbTestTest.php`

- [x] RED: aprobación no congelaba variantes ni retenía audiencia; A/B con 2 contactos se aprobaba.
- [x] Persistir snapshot y `variant_key`, asignar cohorte y retener el resto en transacción. Preflight bloquea menos de tres contactos.
- [x] Ejecutar pruebas de snapshot/audiencia/estados — 4 pruebas/36 aserciones.

### Task 4: Entrega por variante y contención

**Files:**

- Modify: `app/Jobs/DeliverLocalNewsletter.php`, `app/Http/Controllers/TrackingController.php`, `app/Http/Controllers/NewsletterRunController.php`
- Test: `tests/Feature/NewsletterAbTestTest.php`, `tests/Feature/TrackingTest.php`

- [x] RED: la entrega B enviaba el asunto A.
- [x] Resolver contenido de snapshot y destino de clic por `variant_key` sin cambiar consentimiento/frecuencia/cuota.
- [x] Prueba de envío B y redirect de tracking B aprobada (1 prueba/5 aserciones).

### Task 5: Resolver ganador y liberar audiencia

**Files:**

- Create: `app/Domain/Campaigns/ResolveAbTests.php`
- Modify: `routes/console.php`, `app/Jobs/DeliverLocalNewsletter.php`, `app/Http/Controllers/NewsletterRunController.php`
- Test: `tests/Feature/NewsletterAbTestTest.php`

- [x] RED: esperar a cohorte de prueba terminal y ventana vencida; comparar clic único/aceptado; empate o denominador faltante exige elección manual; ganador libera held de forma idempotente.
- [x] Agendar comando minucial y añadir endpoint manual `POST /newsletter-runs/{run}/winner` con permiso, validación y auditoría.
- [x] Ejecutar pruebas de ventana, liberación idempotente y selección manual con empate (7 pruebas/61 aserciones).

### Task 6: Resultados y control de la ejecución

**Files:**

- Modify: `app/Http/Controllers/NewsletterController.php`, `resources/js/pages/Newsletters.vue`, `UX-CONTRACT.md`, `docs/OPERATIONS.md`, `docs/IMPLEMENTATION_STATUS.md`
- Test: `tests/Feature/NewsletterAbTestTest.php`

- [x] RED: props con tamaño/aceptados/clics únicos/tasa por variante y opción manual solo en empate/dato insuficiente.
- [x] Mostrar estado y denominadores explícitos; resultado distingue `N/D` y no confunde aceptación con entrega.
- [ ] Ejecutar composer test, gates frontend, build, Compose aislado SQLite, migración MySQL, HTTP y Mailpit.
- [ ] Actualizar seguimiento con límites restantes de fase 1.
