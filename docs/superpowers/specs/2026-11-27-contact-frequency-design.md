# Límites de frecuencia por contacto

## Intención y alcance

Evitar que campañas que se ejecutan en paralelo sobrecontacten a una persona. Aplicar límites globales configurables antes de cada captura/envío, con reservas persistentes y bloqueos de fila por contacto. Si la cuota personal se agotó, conservar la entrega pendiente y reprogramarla para la siguiente ventana comercial disponible.

## Objetivos

- Predeterminado propuesto: máximo 1 campaña por día y 3 por semana por contacto, compartido por todas las campañas.
- Contar reservas activas y envíos aceptados/ambiguos para evitar carreras y abuso tras fallos de transporte.
- Liberar una reserva si la entrega se excluye antes de enviar.
- Mantener `pending` y reprogramar outbox cuando el límite alcanzó; no consumir ni duplicar la entrega.
- Medir día/semana en `America/Panama` por defecto, almacenar instantes en UTC y permitir ajustar límites con entorno.

## No objetivos

- Cuota del proveedor, rate limiting por segundo/minuto, presupuesto o controles de concurrencia globales.
- Reintentar resultados ambiguos; `unknown` consume una reserva conservadora.

## Enfoques considerados

1. **Contar entregas completadas sin reservas.** Es simple, pero dos workers pueden leer el mismo conteo y enviar sobre el límite.
2. **Reservas transaccionales persistentes por entrega y bloqueo de contacto** (seleccionado). Serializa envíos paralelos, permite auditoría y libera capacidad cuando no se envía.
3. **Solo Redis rate limiter.** No mantiene el historial como fuente duradera y no coordina idempotencia por contacto ante caída o reinicio de Redis.

## Decisiones

- `contact_frequency_reservations` guarda una fila única por `newsletter_delivery`, contacto, instante reservado, instante consumido y liberación.
- El servicio de dominio bloquea primero la ejecución y luego el contacto, cuenta reservas no liberadas en el día y semana comerciales y reserva en la misma transacción que conserva el mensaje en `submitting`.
- Si se supera límite diario, se reprograma al próximo inicio de día; si se supera semanal, al próximo lunes; cuando se superan ambos se usa la fecha posterior.
- Un correo `accepted` o `unknown` consume la reserva. Una entrega `excluded` la libera. Una baja o cancelación posterior prevalece y no se envía.
- Una entrega diferida permanece `pending`; `deferred_until` es informativo y el outbox conserva `available_at` como autoridad del siguiente intento.
