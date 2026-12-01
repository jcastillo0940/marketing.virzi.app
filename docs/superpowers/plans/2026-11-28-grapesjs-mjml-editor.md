# Implementación editor GrapesJS/MJML

## 1. Compilación y validación

- [ ] Añadir pruebas RED del compilador para documento válido, raw HTML, include, enlaces peligrosos, documento inválido y límites de entrada/tiempo.
- [ ] Añadir lockfile Node dedicado y runner de compilación MJML; incluir Node y el runtime mínimo MJML en las imágenes Compose sin shell ni fuentes arbitrarias.
- [ ] Implementar validador MJML de allowlist y servicio de compilación limitada; correr pruebas enfocadas.

## 2. Persistencia y entregas

- [ ] Migrar borradores y plantillas para almacenar fuente, HTML compilado y texto plano.
- [ ] Validar/compilar al guardar; copiar al guardar/aplicar plantillas.
- [ ] Congelar fuente/HTML/texto en el snapshot de aprobación y pasar HTML/texto al mailable sin convertir HTML no confiable en plantilla Blade.
- [ ] Probar snapshots, Mailpit test, legacy y revocación de elegibilidad.

## 3. Editor administrativo

- [ ] Integrar GrapesJS/MJML con lifecycle Vue, carga de fuente guardada, estado dirty, guardado explícito y captura de errores accesibles.
- [ ] Añadir modo MJML y vista previa desktop/mobile sandboxed con CSP sin recursos de red.
- [ ] Mantener controles para imágenes de biblioteca, versión de plantillas, teclado y orden alternativo sin arrastrar.

## 4. Verificación/documentación

- [ ] Correr suite completa, Pint, PHPStan, `npm run check`, TypeScript y build.
- [ ] Reconstruir Compose, aplicar migración MySQL, correr suite aislada en Docker, confirmar rutas/health/scheduler/Mailpit.
- [ ] Actualizar contratos, arquitectura, operación e implementación; dejar anotados los límites restantes.
