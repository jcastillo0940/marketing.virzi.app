# Progreso — pruebas A/B de newsletters

## Base

- Workspace actual: `D:\webs\Emarketing`.
- Rama principal original con cambios locales preexistentes; el repositorio restringe escritura en `.git`, así que no fue posible crear `codex/newsletter-ab-testing`. El código sigue en el workspace local autorizado.
- Spec vinculante: `docs/superpowers/specs/2026-11-27-newsletter-ab-testing-design.md` y §9/§11/§13/§21 de `D:\Downloads\SC_Email_Marketing_CODEX.md`.

## Decisiones / rulings

- Ruling: interpretar porcentaje como proporción de audiencia en la fase de prueba, mínimo 2 contactos de prueba (uno A y uno B) y al menos un contacto reservado; audiencias menores a 3 no se asignan — evita aprobar A/B que no puede liberar un ganador; con coste de que algunas muestras pequeñas excedan el porcentaje solicitado.
- Ruling: `APP_KEY` rankea por `HMAC(run_id, contact_id)` y asignación se persistirá al aprobar — estabilidad repetible sin otra semilla persistida; cambio de APP_KEY no recalcula asignaciones ya guardadas.

## Tareas

- [x] Task 1 — asignador estable y validación: `AbTestAssignment`, 3 pruebas/12 aserciones; RED por clase ausente, GREEN tras implementación.
- [x] Task 2 — persistencia y editor de configuración; validación clic requiere tracking. 2 pruebas/20 aserciones.
- [x] Task 3 — aprobación congela snapshot, asigna muestra y marca resto `held`; preflight bloquea audiencias de menos de 3. 4 pruebas/36 aserciones.
- [x] Task 4 — mailable y tracking seleccionan variante persistida; RED (mailable esperado B ausente), GREEN (1 prueba/5 aserciones).
- [x] Task 5 — ventana UTC, cohorte terminal, cálculo de tasa por clic único/aceptado, empate/dato insuficiente y ganador manual autorizado; liberación idempotente por outbox y auditoría. 2 pruebas adicionales de ventana/ganador y empate/manual.
- [x] Task 6 — resumen UI por variante, denominador explícito/N-D, opción manual condicionada, contrato de UX y documentación operativa.
- QA final: 185 pruebas/1216 aserciones en workspace y contenedor aislado; Pint, PHPStan, frontend format/lint, TypeScript, Vite build, Compose config y `git diff --check` aprobados. Migraciones MySQL `002900`/`003000` aplicadas en entorno local; app, workers y scheduler reconstruidos.

## Riesgos descubiertos

- `newsletter_runs.status` actualmente solo se completa cuando no quedan `pending`/`submitting`; A/B requiere mantener ejecución activa mientras hay `held` y no liberar hasta terminar la ventana.
- `TrackingController` lee un único `newsletter_runs.content`; debe escoger contenido según `newsletter_deliveries.variant_key`.
- La interfaz y cancelación ya reconocen `held`, `awaiting_winner`, `tie` y ganador; revisar también estados nuevos en futuras exportaciones y reportería más amplia.
- Test DB de Docker debe recibir overrides explícitos para usar SQLite `:memory:`; no correr suite contra MySQL operativo.
