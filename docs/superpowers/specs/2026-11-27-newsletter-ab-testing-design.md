# Pruebas A/B para newsletters

## Intención

Permitir que Marketing prepare dos variantes, pruebe una muestra aleatoria estable y exclusiva por contacto, mida una ventana definida y seleccione un ganador antes de liberar la audiencia restante. El primer corte es local y seguro: solo destinatarios sintéticos `.test` y Mailpit; ningún cambio habilita envío real.

## Alcance

- Variantes de asunto, preheader y contenido (título, cuerpo de texto y botón HTTPS opcional).
- Porcentaje de audiencia de prueba entre 10% y 50%, equilibrado entre A/B; se reserva al menos un contacto para cada variante y un contacto en espera.
- Ventana de prueba configurable de 15 a 1440 minutos.
- Criterio manual o tasa de clics únicos por mensajes aceptados. El criterio de clic exige tracking de clics habilitado.
- Snapshot inmutable por ejecución; asignación estable por `run_id` y `contact_id`, persistida en cada entrega.
- Enviar primero solo la muestra de prueba. Al vencer la ventana, seleccionar automáticamente la tasa mayor; si no hay datos suficientes o hay empate exacto, exigir selección manual con actor/auditoría. Liberar el resto con la variante ganadora y revalidar consentimiento antes del transporte.
- Cancelación incluye contactos en espera. Pausa no reinicia la ventana. Los jobs y el resolver son idempotentes.

## Fuera de este corte

- Prueba de remitente, múltiples variantes, ganador basado en aperturas, significancia estadística, cálculo predictivo, proveedores externos y correo real.
- No declarar entrega confirmada a partir de aceptación de Mailpit. Solo usar clic único (deduplicado por entrega) como señal automática local.

## Decisiones

1. Mantener la variante base en el borrador actual y persistir la alternativa B como JSON validado. Al aprobar, copiar ambas a la instantánea de ejecución; una edición posterior no altera una prueba activa.
2. Persistir `variant_key` por entrega. Las primeras entregas reciben A/B; el resto queda `held` sin variante hasta la elección. La restricción existente `(newsletter_run_id, contact_id)` impide duplicados.
3. Asignar la muestra mediante ranking HMAC estable con `APP_KEY`, `run_id` y `contact_id`; persistir el resultado al aprobar. Esto da una muestra reproducible por ejecución sin almacenar otra semilla y equilibra la asignación entre A y B.
4. Interpretar el porcentaje como parte del total de audiencia para la fase de prueba; redondear hacia arriba, garantizando A, B y al menos un contacto reservado. Si la audiencia no permite esas tres cohortes, bloquear preflight con una explicación.
5. Comparar `clics únicos / aceptados` con fracciones exactas. Si falta denominador en cualquiera de las variantes o las tasas empatan, marcar empate y pedir decisión humana; no elegir arbitrariamente.
6. La ventana inicia al primer despacho real de la ejecución, no al aprobarla ni al programarla. Pausa/reanudación conserva la fecha.

## Invariantes

- Consentimiento, supresión y frecuencia se revalidan en el job de cada fase.
- Ningún contacto recibe ambas variantes. El ganador solo se asigna a contactos `held`.
- La resolución automática requiere ventana vencida y cero destinatarios de prueba `pending`/`submitting`.
- Una decisión no puede cambiarse después de liberar la audiencia restante.
- Cambios requieren permisos de campaña en servidor, CSRF, límites de tasa y auditoría sin PII/cuerpo de correo.
- Persistencia UTC; interfaz y duración se presentan con claridad para la zona comercial `America/Panama`.

## Enfoque de arquitectura

Extender el borrador y el snapshot/run existentes, sin crear otra cola de entregas. Añadir servicio puro de asignación, servicio transaccional para comenzar/resolver la prueba, estados de entrega `held` y variante, y un comando programado minucial. El job de entrega elige el contenido de la instantánea por variante; el tracking de clic lee la variante de la entrega. La UI administrativa añade configuración a `/newsletters` y un panel de resultados/elección manual en la ejecución.

## Enfoques considerados

- **Dos campañas separadas:** descartado porque facilita solapamientos, duplica aprobación/consentimiento y no puede garantizar que el mismo contacto no reciba ambas.
- **A/B dentro de una ejecución existente (elegido):** comparte outbox, idempotencia, baja y revalidación; requiere ampliar estados y snapshot pero conserva un solo envío por contacto.
- **Proveedor externo para dividir:** descartado en fase local; no hay proveedor de producción configurado y las señales/capacidades no están verificadas.

## Riesgos y pruebas requeridas

- Inyección de IDs, contactos duplicados, audiencias pequeñas, porcentaje redondeado, ejecuciones simultáneas y cambios de consentimiento.
- Retrasos o ventana vencida antes de finalizar los jobs, reintentos de resolver, pausa/cancelación, clics repetidos, denominador cero y empate.
- MySQL `ONLY_FULL_GROUP_BY` y SQLite de pruebas.
- Verificar en UI formulario, errores, estado de espera, ganador/empate, botones autorizados, lector de pantalla y vista angosta.

## Criterios de aceptación

El aprobador ve dos variantes congeladas y una división única. La cola envía solo el grupo de prueba primero. Tras la duración, una tasa de clics única superior libera únicamente los pendientes con la variante ganadora; empate o datos insuficientes requieren elección manual auditada. No existe envío externo en `local/testing` y el preflight mantiene `can_send_real=false`.
