# Trabajos de envío por destinatario

## Intención

Completar la granularidad esencial del hito 4: un trabajo `mail` procesa un destinatario y el outbox persiste cada intención individual, mientras un trabajo `campaigns` prepara esa cola en lotes acotados. Así un worker puede limitar concurrencia, detenerse y recuperarse sin cargar ni enviar una audiencia completa desde una sola tarea.

## Objetivos

- Crear una intención única por entrega pendiente, con payload que solo contiene ID de entrega.
- Preparar intenciones por lotes de 100 usando cursor y transacciones cortas.
- Reclamar y procesar exactamente una entrega por job; volver a verificar consentimiento, supresión, estado del run y dominio `.test`.
- Mantener el resultado aceptado/unknown fuera de reintentos automáticos; los jobs duplicados solo reclaman filas pendientes.
- Reanudar después de pausa y recuperar trabajos perdidos reabriendo intenciones únicamente para entregas todavía pendientes.

## No objetivos

- SMTP/SES real, cuotas de proveedor, concurrencia de producción ni UI de operaciones.
- Reintentar un resultado ambiguo o una entrega aceptada.

## Enfoques

1. **Seguir con un job por ejecución que recorre todos los destinatarios.** Evita fanout, pero impide escalar concurrencia/reintentos por correo y contradice la especificación.
2. **Job de preparación por campaña más outbox y job por entrega** (seleccionado). Mantiene preparación en `campaigns`, envío en `mail`, y usa la tabla durable ya agregada; el fanout recorre IDs en lotes pequeños.
3. **Despachar jobs por contacto directamente desde HTTP.** No es seguro porque acopla la petición a miles de inserts/dispatches y no recupera de forma durable las publicaciones parciales.

## Decisiones

- `newsletter.run.dispatch` publica `PrepareNewsletterRun` en `campaigns`.
- El preparador crea eventos `newsletter.delivery.dispatch` únicos por ID de entrega y luego publica hasta el límite operativo por invocación.
- `DeliverLocalNewsletter` recibe un ID de entrega y opera solo esa fila. La base de datos sigue siendo la autoridad para consentimiento, supresión, elegibilidad y pausa/cancelación.
- Recuperación de un run detenido reabre el evento raíz y los eventos publicados de entregas cuyo estado siga `pending`; cualquier `submitting` antiguo se convierte primero en `unknown`.
- `published` indica que el job entró a Laravel Queue; la fila de entrega informa el resultado de negocio.
