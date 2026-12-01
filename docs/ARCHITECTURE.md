# Arquitectura

Monolito Laravel 13 con Vue 3, TypeScript, Tailwind e Inertia. Fortify controla la identidad y el enrolamiento TOTP. El panel se sirve mediante Nginx y PHP-FPM; MySQL almacena cuentas, sesiones y auditoría. Redis provee caché y cola. Los timestamps se persisten en UTC; las fechas comerciales de campañas usan `America/Panama` y cada ejecución programada conserva su zona horaria de entrada.

```mermaid
flowchart LR
    B[Navegador] --> N[Nginx]
    N --> A[Laravel e Inertia]
    A --> D[(MySQL)]
    A --> R[(Redis)]
    A --> M[Mailpit]
    R --> W[Worker]
    S[Scheduler] --> D
```

```mermaid
erDiagram
    USERS o|--o{ SESSIONS : inicia
    USERS o|--o{ AUDIT_LOGS : ejecuta
```

La sesión se revoca eliminando su fila. Los permisos iniciales se resuelven por rol en servidor. Se difiere el alcance por sucursal hasta disponer de sucursales y recursos de audiencia. El resto de módulos y contratos API se incorporan en orden de hito.

La programación convierte la hora ingresada en `America/Panama` a `scheduled_at_utc`. Un comando idempotente cambia la ejecución `scheduled` a `queued` bajo bloqueo de fila cuando vence y solo entonces despacha el job a Redis. El worker vuelve a comprobar consentimiento y supresión. Local usa exclusivamente Mailpit y direcciones sintéticas `.test`. En producción, el guardián solo permite SMTP cuando `EMAIL_LIVE_SEND_ENABLED=true` y el administrador habilitó un servidor en ajustes; la contraseña se cifra con `APP_KEY` y nunca se devuelve al navegador.

Los cambios a `queued` insertan una intención idempotente en `newsletter_outbox` en la misma transacción MySQL/SQLite. Un job `campaigns` recorre entregas pendientes con cursor por lotes de 100 y guarda una intención única por destinatario; un job `mail` reclama y procesa una sola entrega. El publicador reclama una fila por lease, la envía a Laravel Queue y la marca `published` después del dispatch; un error guarda solo `dispatch_failed` y aplica backoff, sin persistir la excepción. El scheduler reabre leases vencidos y publicaciones de ejecuciones sin heartbeat por cinco minutos. El worker de envío actualiza el heartbeat por destinatario; las entregas `submitting` abandonadas cambian a `unknown` y no se reintentan. Claim y finalización toman primero el lock de la ejecución para serializar la última transición a `completed`. Una caída entre publicación y confirmación puede crear un job duplicado, por eso el job reclama cada entrega atómicamente y estados aceptados/ambiguos no se vuelven a enviar. `published` confirma el enqueue en Laravel Queue, no aceptación ni entrega de correo.

La frecuencia se controla globalmente por contacto, a través de campañas, mediante `contact_frequency_reservations`. El job toma lock de ejecución, luego lock del contacto y reserva antes del transporte. Los límites diarios y semanales por defecto son 1 y 3; se configuran con `NEWSLETTER_FREQUENCY_DAILY_LIMIT` y `NEWSLETTER_FREQUENCY_WEEKLY_LIMIT`. Los periodos usan medianoche y lunes de `America/Panama`; las marcas se persisten en UTC. Al alcanzar el límite, el contacto permanece pendiente y el evento durable se difiere a la siguiente frontera de calendario. La aceptación y los resultados ambiguos cuentan; exclusiones liberan el cupo. La reserva ambigua queda consumida al recuperar trabajos huérfanos para impedir un segundo envío incierto.

Antes de llamar al transporte, `DeliveryQuotaLimiter` evalúa en un único script Lua de Redis el presupuesto global, el del dominio destinatario y el lease de concurrencia. Los contadores usan ventanas móviles de segundo, minuto y 24 horas, y la hora del propio Redis para evitar diferencias de reloj entre workers. La clave de dominio contiene SHA-1 del dominio normalizado, no la dirección. Si Redis no responde, el job falla cerrado, libera frecuencia, deja la entrega pendiente y programa una revisión al minuto; nunca ignora cuotas por indisponibilidad. `redis_in_testing=false` permite que los tests de integración locales usen Mail fake sin un Redis real; pruebas del contrato Redis fijan este modo en true.

Las plantillas de newsletter se guardan en `newsletter_templates` separadas de borradores y ejecuciones. Aplicar una plantilla copia asunto, preheader, título, texto y botón al borrador destino; conserva audiencia y nombre interno. La acción usa una transacción y bloqueo de fila y rechaza el cambio mientras haya una ejecución aprobada, programada, en cola o pausada. Auditoría conserva actor y referencia al recurso, sin copiar cuerpos de contenido a los registros. Edición y eliminación también se hacen dentro de una transacción con el registro de auditoría; no hay referencia por clave foránea desde snapshots, por lo que borrarlas no afecta contenido ya copiado.

El preheader es texto opcional de hasta 180 caracteres. Se guarda con borradores y plantillas, se copia al aplicar una plantilla, y queda congelado en la instantánea de ejecución. El mailable local lo presenta como texto oculto escapado en HTML y como texto plano; no admite markup ni variables ejecutables.

La identidad comercial del correo reside en una fila singleton de `organization_mail_settings`. Solo administradores pueden modificarla; los cambios quedan auditados y la pantalla nunca devuelve la contraseña SMTP cifrada. El mailable usa nombre, dirección, Reply-To y dirección postal configurados, con escape en la salida. En `local`, Mailpit es el único transporte y solo admite destinatarios sintéticos `.test`. El envío SMTP productivo requiere simultáneamente `APP_ENV=production`, `EMAIL_LIVE_SEND_ENABLED=true` y `smtp_enabled`; el manager descifra credenciales en servidor y fija el remitente desde la identidad guardada. El preflight exige además contenido, consentimiento, baja, identidad postal, cuotas Redis y audiencia vigente. No existe envío externo local ni se integra Magento.

El seguimiento local opcional usa tokens aleatorios por entrega (hash para lookup y valor cifrado en reposo). Los eventos guardan únicamente la entrega, tipo y primera hora observada; la unicidad por entrega/tipo evita inflar los conteos por múltiples solicitudes. El pixel solo registra solicitudes de clientes/proxies que lo descargan; no demuestra lectura humana. Los clics solo redirigen al HTTPS fijado en la instantánea aprobada, nunca a una URL suministrada en la solicitud. Aperturas y clics están desactivados por defecto en cada newsletter.

El primer editor visual persiste una lista ordenada de bloques JSON tipados (título, párrafo, imagen HTTPS, separador y espacio) en borrador, plantilla y snapshot aprobado. La validación limita a 30 bloques y fija campos por tipo; HTML arbitrario no es aceptado. Blade escapa texto y atributos al producir HTML y texto plano. La previsualización Vue representa los valores como texto y sustituye imágenes por placeholders, para no cargar destinos remotos desde el panel. El CTA principal sigue siendo el botón separado del editor. La compilación MJML y el lienzo GrapesJS continúan pendientes.

La biblioteca acepta JPEG, PNG y GIF de hasta 5 MB y 3000×3000 px. Los bytes se guardan en `NEWSLETTER_MEDIA_DISK` (local privado por defecto, S3 disponible) con UUID y digest SHA-256; la tabla conserva MIME/tamaño/autor sin nombre original. Una ruta pública de UUID sirve solo esos MIME raster con `nosniff`, para que el cliente de correo pueda cargar la imagen; el URL no contiene PII. Los deployments multi-instancia deben configurar storage de objetos y acceso de lectura pública a la ruta de assets.

La importación CSV conserva el snapshot temporal en MySQL y cada job procesa hasta 100 filas por transacción. `processed_count`, creados y omitidos se actualizan junto con la inserción y sirven como cursor de reanudación. Un job siguiente se encola después del commit; `imports:recover` reencola estados activos sin heartbeat por más de cinco minutos, y la restricción única de email permite reejecución idempotente. Cancelar bloquea la fila, cambia el estado y descarta filas no procesadas; contactos de lotes ya confirmados permanecen y el UI muestra este resultado parcial. Las cancelaciones quedan auditadas.

Los reportes agregan por ejecución usando los estados persistidos y eventos únicos de tracking. Al aprobar se congela género y sucursales por entrega en `newsletter_deliveries` y `newsletter_delivery_branches`; la migración conserva esta dimensión para registros históricos antes de que cambien los contactos. El scope de sucursal se aplica dentro de la consulta de entregas, no sobre el cliente. Los filtros comerciales se convierten de `America/Panama` a UTC. El CSV itera filas agregadas, no incluye campos del contacto y neutraliza celdas con prefijos ejecutables en hojas de cálculo. La integración actual solo confirma captura local; métricas que necesitan eventos de proveedor y costos siguen N/D.

## Automatizaciones de contactos

Las automatizaciones guardan un borrador editable en `automations.definition` y publican snapshots inmutables en `automation_versions`. El validador acepta un grafo acotado de hasta 30 pasos, solo ramas hacia adelante, y limita los nodos a espera, condición de campos permitidos, asignación de etiqueta y fin. Los disparadores actuales son confirmación de consentimiento, asignación de etiqueta y prueba manual. La inscripción tiene una clave idempotente por versión/evento; cada paso y ejecución conserva estado e historial sin copiar correo del contacto a la vista de actividad.

El scheduler reclama eventos vencidos con lock y lease y encola ejecuciones en `campaigns`; el worker vuelve a comprobar contacto activo, consentimiento vigente en alguna lista y ausencia de supresión antes de cada paso. Las esperas se guardan en UTC. Pausar impide nuevos pasos; archivar cancela ejecuciones activas. El código local/pruebas solo permite contactos sintéticos `.test`. No existe nodo de envío de correo todavía: el validador lo rechaza, así que los flujos no pueden enviar mensajes ni saltarse el outbox, frecuencia, cuotas y controles de campaña. Se debe integrar un nodo futuro a esa misma ruta durable antes de permitir envíos.
