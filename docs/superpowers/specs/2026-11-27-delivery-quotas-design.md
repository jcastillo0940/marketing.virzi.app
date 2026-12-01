# Diseño: cuotas de envío locales

## Intención

Antes del transporte, comprobar y reservar en Redis capacidad global y por dominio receptor con contadores de ventanas móviles y límite de concurrencia. Cuando falte capacidad, diferir la entrega durablemente y mostrar el motivo/horario al operador. El desarrollo local y las pruebas siguen limitados a captura sintética.

## Enfoques considerados

- **Reserva Lua atómica en Redis (elegido):** evalúa todos los límites y crea contadores/lease en una operación distribuida. Conserva precisión bajo varios workers y evita reservar cupo global parcialmente cuando falla la cuota del dominio.
- **Ventanas Redis separadas mediante `RateLimiter`:** más sencilla, pero las cuotas global y por dominio se reclaman por separado y las carreras pueden consumir capacidad sin envío.
- **Contadores SQL:** transaccionales y sencillos de probar, pero convierten la base de datos de dominio en el rate limiter y no cumplen la arquitectura Redis declarada.

## Decisiones

- Redis Lua reservará cuota por segundo, minuto, día y concurrencia, con ámbitos global y por dominio receptor. Las ventanas de velocidad son rolling y el día usa 24 horas móviles para evitar exceder una cuota autorizada al cruzar medianoche.
- Las cuotas se configuran desde variables de entorno, con límites locales conservadores. Un límite de cero significa sin capacidad y se configura como inválido al cargar configuración; no hay bypass implícito.
- El registro de cuota se crea solo luego de validar consentimiento/supresión y antes de llamar al mailer. El lease concurrente se libera en `finally`; los contadores de velocidad permanecen.
- El rechazo devuelve el próximo instante calculado por los contadores; la entrega permanece pendiente y su outbox se programa para UTC. El UI distingue frecuencia de capacidad del proveedor/dominio.
- En testing, la decisión de capacidad se inyecta para validar el comportamiento del job sin Redis real. La prueba de contrato verifica las claves y argumentos del script Lua; la prueba de integración Redis requiere Docker.

## Límites

- La verificación real de Redis compartido entre procesos debe repetirse en Docker. La cuota no clasifica respuestas SMTP/SES ni sustituye circuit breaker, circuitos por reputación, presupuesto ni adaptadores de proveedor.
- Magento queda fuera de fase 1; no hay envío externo local ni fixture con PII real.
