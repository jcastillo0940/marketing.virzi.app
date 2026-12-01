# Automatizaciones — diseño inicial

## Objetivo

Permitir a Admin/Marketing diseñar flujos persistentes, publicar versiones inmutables, enrolar contactos idempotentemente y ejecutar pasos con recuperación por scheduler/worker. La primera ruta soporta disparadores autorizados, esperas, condiciones seguras de perfil/etiqueta, agregar etiqueta y finalizar. El envío por flujo y disparadores temporales quedan fuera de este primer corte hasta integrar de forma segura el pipeline de entrega existente.

## Decisiones

- Una automatización tiene estado `draft`, `published`, `paused` o `archived`; cada publicación guarda JSON validado en una versión inmutable y mueve un puntero de versión activa.
- El JSON es una lista lineal acotada, sin ciclos. Tipos: `wait`, `condition`, `add_tag`, `end`. Las condiciones toman campos de una lista fija y valores tipados; una condición produce una rama `yes`/`no` con índice de destino.
- Los disparadores iniciales son `consent_confirmed`, `tag_added` y `manual_test`. Cada evento interno requiere un `source_key`; la restricción única impide enrolar dos veces el mismo evento en la versión publicada.
- Una ejecución conserva versión, contacto, clave de idempotencia, paso actual, estado y fecha UTC de próxima ejecución. El historial de pasos tiene clave única por ejecución e índice.
- El comando scheduler reclama ejecuciones vencidas y el job procesa un paso en transacción. Las esperas se persisten como fecha futura y no ocupan un worker durante la espera. El worker vuelve a comprobar publicación y estado de ejecución.
- Solo los roles con `campaign.send` gestionan/publican y prueban flujos; autorización en servidor. Los contactos de pruebas manuales deben ser `.test` y tener consentimiento elegible para una lista configurada.
- Local y testing no permiten transportes externos. La acción `send` se rechaza hasta que se integre al pipeline de newsletter aprobado, frecuencia, cuota, outbox y baja.

## Riesgos y límites

- La publicación no debe sobrescribir una versión usada por ejecuciones existentes.
- Pausar impide nuevos pasos; un paso ya reclamado termina bajo lock antes de reflejar la pausa.
- Un evento duplicado, evento retrasado o job repetido no duplica ejecución ni etiqueta.
- No autoenrolar contactos históricos al publicar; solo eventos nuevos o pruebas explícitas.
- Este alcance no declara completo el hito 6: faltan cumpleaños/fecha programada/clic/importación, nodos de envío, editor de canvas, métricas y acciones completas.
