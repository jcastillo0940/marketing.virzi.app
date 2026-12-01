# Importación XLSX y mapeo de columnas

## Objetivo

Completar la ruta de carga para CSV y XLSX, con un paso real de inspección/mapeo antes de validar y confirmar filas.

## Flujo

1. El usuario sube CSV/XLSX (1 MB, 1000 filas). Se inspeccionan solo encabezados y valores de origen, y la importación queda en estado `mapping`; no se crean contactos.
2. El usuario asigna cada columna fuente a un campo de contacto o la omite. Email es obligatorio, no se permiten dos columnas fuente para un mismo campo ni reutilizar una columna. Se sugieren automáticamente nombres canónicos.
3. El servidor convierte y valida filas, informa inválidas y duplicados; estado cambia a `preview` y permite confirmar/cancelar.
4. Confirmación conserva el worker reanudable existente. Importar solo crea contactos, no cambia registros existentes ni concede consentimiento/sale de supresión.

## Lectura y seguridad

- CSV: UTF-8/BOM, coma/punto y coma/tab, encabezados únicos y valores planos.
- XLSX: primera hoja del libro; sin macros ni fórmulas, sin vínculos/objetos activos. Limitar entries ZIP a 50, archivo subido a 1 MB, descomprimido total a 10 MB y razón de compresión a 100:1; no leer XML fuera de entradas validadas. Rechazar DTD/ENTITY y XML malformado. Límite de 1000 filas aplicado mientras se lee.
- Encabezados se comparan ignorando mayúsculas, espacios exteriores, guiones y guiones bajos para sugerir el mapa; el usuario puede modificarlo. Valores fuente temporales permanecen owner-scoped en `imports.rows` y se eliminan al mapear, cancelar o completar; solo se conserva la asignación no-Personalmente Identificable para historial.
- Mapeo permite campos actuales del contacto (incluidas fechas, perfil y etiquetas); valores faltantes quedan nulos/desconocidos. Valores no vacíos se validan según tipo. Fechas XLSX con estilo de fecha y strings ISO se normalizan a `YYYY-MM-DD`; las fechas ambiguas son errores de fila.

## Decisiones de alcance

- La actualización de contactos existentes con selección de campos es un bloque posterior separado, porque modifica datos PII existentes y necesita política de auditoría/idempotencia. En esta iteración se mantienen omitidos sin sobrescritura.
- Los flujos CSV y XLSX pasan por el mismo paso de mapeo para eliminar comportamiento oculto y hacer revisables los encabezados desconocidos.
- No se importa evidencia de consentimiento desde una columna. El consentimiento se registra por lista mediante el flujo separado.

## Verificación

Probar CSV legacy, encabezados custom, XLSX sintético, ZIP bomb/ratio, macros, fórmulas, XML malformado, fecha de Excel/ISO inválida, mapeo inválido, duplicados, cancelación y expiración que limpia PII temporal, acceso cruzado y confirmación idempotente sin suscripciones.
