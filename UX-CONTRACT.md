# Contrato de experiencia administrativa

Este contrato fija el comportamiento que comparte el panel. Las reglas comerciales y de autorización están definidas en la especificación maestra y en las políticas del servidor; esta página registra sus efectos en la interfaz.

## Navegación

- Cada opción del menú abre una pantalla accesible al rol correspondiente. La autorización del servidor es obligatoria aunque el menú oculte un enlace.
- Las pantallas administrativas mantienen el shell lateral existente, texto en español, foco visible y contenido desplazable en documento.

## Fechas y filtros

- Las fechas comerciales se capturan y presentan en `America/Panama`; el backend las convierte a intervalos UTC inclusivos.
- Filtros persistentes de una consulta se serializan en la URL. Un rango invertido o superior a 366 días se rechaza con error visible; no se elimina el filtro para ampliar el resultado.
- El botón de limpiar restablece los últimos 30 días comerciales y elimina campaña, segmento, sucursal y género.
- Los selectores nativos son deliberados para filtros administrativos con opciones breves; conservan teclado y comportamiento del sistema operativo.

## Reportes

- La ruta `/reports` solo es para lectura. Admin, Marketing, Aprobador, Analista y Sucursal tienen permiso de reporte; Sucursal consulta únicamente entregas de sus sucursales asignadas.
- Página y descarga CSV aplican los mismos filtros y scope en servidor. El reporte nunca incluye correo, nombre ni identificador del contacto.
- “Aceptado” local significa captura simulada. Entrega, rebotes, quejas y costos solo se presentan cuando existe fuente verificable; de otro modo se muestra N/D.
- La paginación mantiene filtros en la URL. El total general cuenta cada entrega una vez; subtotales por sucursal pueden solaparse.
- El CSV es agregado, escapa contenido que pueda iniciar fórmulas de hoja de cálculo y se entrega con `no-store`.

## Tablas y estados

- Las tablas de lectura usan `<table>` nativa, encabezados asociados, paginación de servidor y estados de vacío separados del estado sin resultados.
- En pantallas angostas, el contenedor de tabla permite desplazamiento horizontal visible sin fijar la altura del documento.
- Las acciones muestran su consecuencia con texto; formularios desactivan validación nativa cuando la aplicación aporta mensajes propios.

## Importaciones

- CSV y XLSX comparten el paso de mapeo: se muestra una muestra del archivo, se sugieren campos reconocidos y cada columna fuente solo puede asignarse una vez. El correo es obligatorio.
- La pantalla separa mapeo, vista previa validada, procesamiento y resultado. Confirmar aparece solo después de validar el mapeo; los errores de fila se pueden consultar y descargar.
- Importar crea contactos nuevos. Direcciones existentes se omiten sin actualizar campos o etiquetas. Ningún dato importado concede consentimiento ni quita una supresión.
- Al validar el mapeo se eliminan las filas fuente originales. Las filas validadas se eliminan al completar, cancelar o expirar la importación.

## Segmentos y reglas

- Cada segmento requiere una lista de consentimiento. La vista previa aplica suscripciones vigentes y excluye contactos archivados o suprimidos antes de presentar destinatarios.
- Las condiciones se combinan en grupos “Todas” (AND) o “Cualquiera” (OR), con grupos anidados hasta cuatro niveles y 40 nodos. El usuario agrega y quita condiciones o subgrupos; un subgrupo siempre conserva al menos una condición.
- Los campos disponibles reflejan datos existentes: género declarado, sucursal asignada/preferida, provincia, tipo, empresa, origen, fecha de alta, fecha de nacimiento y etiqueta. Etiquetas se asignan desde la ficha por usuarios con permiso `contacts.manage`; el rol Sucursal no recibe esos campos. “No es” incluye contactos sin relación/asignación/valor coincidente.
- Los valores y operadores se validan en servidor. La interfaz no acepta ni envía SQL; el backend compila el árbol con un conjunto fijo de columnas y Query Builder parametrizado.
- Para una etiqueta se puede elegir una, “Tiene cualquiera” o “Tiene todas” con hasta 20 etiquetas activas. La vista múltiple permite teclado y muestra la ayuda del sistema.
- Editar un segmento agrega una versión nueva; muestra qué versión y audiencia se revisan. Las newsletters existentes conservan la versión que tenían guardada.

## Ejecuciones de newsletter y pruebas A/B

- Las variantes se congelan al aprobar; nunca se vuelve a repartir a un contacto. Cada correo del grupo de prueba muestra asunto y contenido de su variante asignada.
- El grupo retenido se muestra como cantidad separada de los estados de entrega. El panel no etiqueta aceptación del transporte como entrega confirmada.
- Estado y fin de la ventana se presentan en `America/Panama`; se guarda UTC. Los resultados comparan clics únicos y mensajes aceptados por variante. Tasa sin denominador visible como `N/D`.
- La UI solo permite selección manual al terminar la muestra y la ventana, en modo manual o ante empate/dato insuficiente; la acción conserva permisos, errores accesibles y estado procesando.
- Una selección libera la audiencia retenida de forma única con una variante, y el estado ganador queda a la vista. Pausa y cancelación comunican que una entrega ya reclamada puede terminar; la cancelación también elimina retenidos de la cola.

## Catálogo de etiquetas

- `/tags` separa activas y archivadas, muestra el uso por contacto y versión de segmento, y ofrece crear, renombrar, archivar y restaurar.
- Archivar es reversible: las etiquetas dejan de estar disponibles para nuevas asignaciones y reglas, mientras contactos y versiones de segmento conservan su referencia. Un diálogo explica el efecto antes de confirmar.
- Las etiquetas archivadas que ya están en una ficha se muestran con su estado; guardarla conserva esa asignación. Para asignarla a otra ficha o importación primero hay que restaurarla.
- Las acciones de catálogo requieren permiso `contacts.manage`; ocultar enlaces en la interfaz no sustituye autorización del servidor.

## Automatizaciones

- `/automations` edita un flujo por pasos con disparador, espera, condición, etiqueta y fin. Las ramas deben avanzar y cada flujo debe terminar; el servidor vuelve a validar al guardar y publicar.
- Publicar crea una versión inmutable. Editar una versión publicada crea un borrador nuevo; el historial permite reconocer qué versión ejecutó cada contacto.
- Las ejecuciones muestran estados y pasos recientes sin dirección de correo. Se puede probar manualmente un contacto `.test` elegible, pausar, reanudar o archivar según los permisos.
- No se presenta una acción de envío: la interfaz indica que todavía no hay envíos de correo en automatizaciones. Cualquier futura entrega debe revalidar consentimiento y supresión y usar la infraestructura de outbox.
