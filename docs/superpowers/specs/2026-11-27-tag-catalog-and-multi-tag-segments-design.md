# Catálogo de etiquetas y reglas por grupos — diseño

## Intención

Permitir al equipo de marketing mantener una taxonomía global clara y seleccionar grupos de etiquetas al construir audiencias, sin perder referencias históricas ni cambiar la elegibilidad por consentimiento/supresión.

## Alcance y límites

- Crear, renombrar, archivar y restaurar etiquetas desde una pantalla administrativa persistida.
- Archivar es la forma reversible de retirar una etiqueta; no se permite borrado físico porque las versiones de segmentos conservan IDs en JSON y los contactos conservan asignaciones.
- Los segmentos nuevos aceptan `tag` con `is`/`is_not` para una etiqueta, `has_any` para una o más y `has_all` para exigir todas las seleccionadas.
- Las operaciones de etiquetas y las reglas se autorizan en servidor con `contacts.manage`, quedan auditadas y nunca alteran listas, suscripciones o supresiones.
- Segmentos ya guardados mantienen el resultado para etiquetas archivadas. Las reglas nuevas solo pueden referirse a etiquetas activas.

## Alternativas consideradas

1. **Borrado físico.** Más simple, pero deja IDs colgantes en `segment_versions.rules` y puede cambiar audiencias ya aprobadas. Descartado.
2. **Archivo reversible con ID estable.** Preserva asignaciones, historia y filtros guardados; oculta las etiquetas archivadas de nuevas asignaciones y reglas. Elegido.
3. **Eliminar solo las etiquetas sin referencias.** No resuelve retiros habituales y exige escanear historial JSON para descubrir referencias. Descartado en favor de una sola semántica reversible.

Para filtros múltiples se eligió extender el mismo nodo `field=tag`: `has_any` y `has_all` reciben una lista acotada de IDs. Esto mantiene el árbol anidado existente sin introducir dos campos paralelos ni SQL de cliente.

## Comportamiento y seguridad

- Nombre de 1–80 caracteres, normalización por minúsculas y espacios, unicidad por clave. Renombrar actualiza la fila conservando ID y relaciones; una colisión devuelve error visible.
- Archivar/restaurar actualiza `archived_at` bajo transacción y registra actor/acción/recurso. La pantalla muestra usos en contactos y reglas históricas antes de archivar. Archivar no despega contactos ni cambia segmentos existentes.
- Las fichas muestran etiquetas archivadas existentes pero no las ofrecen para asignación nueva; un contacto puede conservar una asignación archivada al guardar su ficha sin cambios. Importaciones no pueden añadir un nombre archivado; el worker vuelve a validar para cubrir carreras entre mapeo y procesamiento.
- El constructor envía un array no vacío de IDs únicos (máximo 20) para `has_any`/`has_all`. El servidor exige que todos existan y estén activos al guardar una nueva versión.
- `has_any` usa una relación `EXISTS` acotada por IDs. `has_all` exige que la cantidad de relaciones distintas coincida con la cantidad solicitada. Ambas siguen dentro de los grupos booleanos actuales y se parametrizan con Query Builder.
- La consulta de destinatarios continúa aplicando primero los criterios de lista vigente, contacto no archivado y ausencia de supresión global.

## Interfaz

- `/tags` ofrece alta, edición y tabla paginada separada entre activas y archivadas, con usos por contacto y segmento, estados vacíos, errores junto al formulario y confirmación accesible de archivo mediante el diálogo compartido.
- La navegación muestra “Etiquetas” solo a usuarios con `contacts.manage`.
- El constructor de segmentos conserva selectores nativos y agrega “Tiene cualquiera”/“Tiene todas” con selección múltiple etiquetada. Las opciones archivadas no aparecen al crear reglas.
- El contrato de UX documenta el archivo reversible y la persistencia de reglas/relaciones.

## Verificación

Pruebas feature: autorización, alta/normalización, renombre sin pérdida de relaciones, conflicto de nombre, archivo/restauración y auditoría, exposición de conteos, bloqueo de nuevas asignaciones de archivadas, preservación de referencias históricas, `has_any`, `has_all`, listas de IDs inválidas/duplicadas, y combinación AND/OR con elegibilidad/supresión. Correr suite completa y gates del repositorio, aplicar migración local MySQL, reconstruir Compose y comprobar panel/Redis/Mailpit.
