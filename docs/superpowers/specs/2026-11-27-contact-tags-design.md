# Etiquetas de contactos y reglas de audiencia

## Alcance

Etiquetas globales compartidas para organizar contactos. Quienes pueden gestionar contactos las asignan desde el formulario existente; el directorio autorizado muestra el dato. Segmentos aceptan `tag is` y `tag is_not`; no es una vía para saltar consentimiento, archivado o supresión.

## Decisiones

- Tabla `tags` guarda nombre visible y `tag_key` único normalizado con minúsculas y espacios exteriores eliminados; no inferir etiquetas ni asignarlas automáticamente.
- `contact_tags` es una relación muchos-a-muchos con borrado en cascada al eliminar contactos y restricción al eliminar etiquetas mientras se usan.
- El formulario acepta hasta 20 etiquetas, cada una de 1 a 80 caracteres sin coma (el separador de escritura); duplicados por mayúsculas/espacios se colapsan.
- El envío del formulario sincroniza etiquetas solo cuando la propiedad viene presente. Etiquetas globales se crean en la misma transacción que la actualización del contacto.
- El rol Sucursal no recibe catálogo ni relaciones de etiquetas; solo el permiso `contacts.manage` las expone y modifica.
- Filtro positivo usa existencia de relación; negativo usa ausencia, por lo cual contactos sin esa etiqueta se incluyen. ID validado contra el catálogo; consulta parametrizada y compilada sobre tabla fija.

## Fuera de alcance

Taxonomía jerárquica, eliminación de etiquetas en uso, etiquetas desde CSV/XLSX, campos personalizados y filtros por cualquier/todas las etiquetas.

## Verificación

Pruebas de normalización/deduplicación y lectura autorizada, reemplazo sin pérdida en ausencia del campo, scope de roles, filtro positivo/negativo anidado, ID inválido, integridad MySQL/SQLite y gates completos backend/frontend.
