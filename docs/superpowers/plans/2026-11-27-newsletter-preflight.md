# Preflight de newsletters — plan de implementación

**Goal:** Mostrar y hacer cumplir un preflight de contenido, audiencia, consentimiento, baja y transporte antes de aprobar una simulación.

**Architecture:** Un servicio de dominio calcula checks sin PII desde el borrador y reglas guardadas. La pantalla autenticada y `POST /api/v1/campaigns/{id}/preflight` consumen el mismo resultado; la aprobación vuelve a calcularlo para evitar confiar en resultados viejos. El envío real permanece bloqueado.

**Tech Stack:** Laravel, Inertia, Vue, TypeScript, PHPUnit, MySQL/SQLite.

**Spec:** `D:/Downloads/SC_Email_Marketing_CODEX.md`, secciones 9, 10 y 11.

## Global constraints

- Persistir fechas en UTC y usar `America/Panama` para horario comercial.
- Desarrollo y pruebas usan datos sintéticos y captura local; bloquear transportes externos.
- No enviar correo real, desplegar ni integrar Magento.
- Las decisiones de aprobación se revalidan y autorizan en servidor.

## Review focus

- Borrador sin segmento, sin contenido o con URL manipulada: bloquear aprobación.
- Sin consentimiento, con bajas o sin destinatarios `.test`: bloquear simulación y dar motivo claro.
- Más de 100 destinatarios locales: bloquear, no truncar silenciosamente.
- Mailer local distinto de Mailpit/array de pruebas: impedir simulación.
- Entorno de producción: preflight puede informar carencias pero nunca habilita el envío real.

## Tasks

### Task 1: Preflight de dominio

**Files:** Create `app/Domain/Campaigns/NewsletterPreflight.php`; test `tests/Feature/NewsletterPreflightTest.php`.

- [x] Probar borrador y segmento válidos, y fallas por contenido/audiencia.
- [x] Confirmar fallas iniciales por clase/endpoint ausente.
- [x] Calcular checks con `SegmentRecipients`, Mailpit/array, esquema de tokens y configuración de identidad.
- [x] Ejecutar tests de preflight.

### Task 2: Política de aprobación y API

**Files:** Modify `app/Http/Controllers/NewsletterRunController.php`, `app/Http/Controllers/NewsletterController.php`, `routes/web.php`.

- [x] Probar rechazo de aprobación bloqueada y JSON autenticado versionado.
- [x] Recalcular preflight al renderizar y antes de aprobar.
- [x] Exponer `POST /api/v1/campaigns/{id}/preflight` con permiso de lectura de newsletter.
- [x] Ejecutar pruebas de campaña.

### Task 3: Resumen operativo y seguimiento

**Files:** Modify `resources/js/pages/Newsletters.vue`, `docs/SECURITY.md`, `docs/IMPLEMENTATION_STATUS.md`.

- [x] Renderizar estados ready/warning/blocked y sus acciones correctivas en español accesible.
- [x] Deshabilitar aprobar si el servidor marca preflight bloqueado.
- [x] Ejecutar suite, Pint, PHPStan, TypeScript, lint y build.
- [x] Documentar salida y limitaciones de infraestructura.
