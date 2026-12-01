# Outbox durable para ejecuciones locales de newsletter

## Intención y alcance

Implementar la primera pieza verificable del hito 4: persistir en MySQL la intención de encolar una ejecución junto con su cambio de estado, publicar el trabajo a la cola `mail`, y recuperar intenciones si Redis falla o pierde un trabajo. Esto hace más confiable la ruta de desarrollo ya existente sin habilitar SMTP/SES real.

## Objetivos

- Una transición aprobada → en cola, programación vencida o reanudación en cola crea una única intención durable dentro de la misma transacción.
- Publicar a Laravel Queue es idempotente desde la base de datos y reintentable con backoff acotado.
- Una caída después de publicar puede producir una segunda ejecución del job, pero el reclamo transaccional de cada entrega impide repetir las ya aceptadas; estados ambiguos continúan como `unknown` y no se reenvían.
- Una fila publicada puede recuperarse si la ejecución sigue en cola y sin actividad por cinco minutos.
- No se almacena PII ni cuerpos de email en el outbox y no se guardan mensajes de excepción.

## No objetivos

- Habilitar envío real, SMTP/SES, cuotas reales, Horizon, A/B o automatizaciones.
- Garantizar exactly-once frente a Redis o a una futura aceptación externa ambigua.
- Reintentar automáticamente entregas `unknown`.

## Enfoques considerados

1. **Mantener dispatch directo y añadir reescaneo de ejecuciones.** Es el cambio más corto, pero no conserva una intención atómica con el estado y no permite auditar fallos de publicación.
2. **Outbox relacional especializado para newsletter** (seleccionado). Guarda una fila idempotente por ejecución, se publica desde un servicio común al disparar y mediante un comando periódico; sigue el stack actual sin dependencias nuevas.
3. **Outbox genérico por módulo y paquete dedicado.** Es extensible, pero agrega abstracción y dependencia antes de que existan otros productores reales.

## Decisiones de diseño

- `newsletter_outbox` almacena `event_key` único, tipo/aggregate, ID de ejecución, payload mínimo, estado, intentos, disponibilidad, lease, fecha de publicación y código de error normalizado.
- La fila se inserta en la transacción que pasa la ejecución a `queued`; el publicador reclama filas bajo bloqueo breve, despacha fuera de la transacción y marca publicada después de que la llamada a Queue retorna.
- Los fallos de Queue liberan la fila a `pending` con backoff exponencial y error genérico. Un lease `publishing` vencido vuelve a ser reclamable.
- El scheduler procesa pendientes cada minuto. Un recuperador cada minuto reabre publicaciones de ejecuciones `queued` sin actividad por cinco minutos; actividad del job actualiza el heartbeat de la ejecución.
- La ruta local/test sigue siendo el único entorno que puede procesar `DeliverLocalNewsletter`; el transporte productivo no cambia.

## Revisión de riesgos

- Caída entre dispatch y marcar publicada: se puede encolar duplicado; el job y sus estados por entrega deben permanecer idempotentes.
- Caída después de publicar y antes de ejecutar: el heartbeat antiguo abre la fila de outbox y permite recuperarla.
- Caída mientras una entrega está `submitting`: conservar el estado ambiguo como `unknown`, sin reintento ciego.
- Un error de Redis no debe exponer la excepción ni datos del mensaje en el outbox o logs.
