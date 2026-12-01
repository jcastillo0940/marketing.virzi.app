# Atributos de contacto y segmentación

## Objetivo

Completar una primera ampliación útil del modelo de contacto para capturar atributos opcionales en el CRUD y CSV, y emplearlos en el constructor de segmentos sin inferir datos ni afectar consentimiento.

## Atributos de este bloque

- `phone` (texto opcional, máximo 40 caracteres).
- `date_of_birth` (fecha opcional `YYYY-MM-DD`, no futura).
- `province` (texto opcional, máximo 120).
- `contact_type` (`individual` o `company`, nullable para no inventar el valor de contactos existentes).
- `company` (texto opcional, máximo 120).
- `origin` (origen declarado por la fuente, texto opcional, máximo 120). No se deduce si vino de importación o alta manual.

Los atributos personales se minimizan y se exponen solo en el directorio administrativo autorizado. La importación solo crea contactos; no los suscribe ni altera el estado de supresión.

## Persistencia y flujos

- Migración aditiva nullable; valores históricos permanecen desconocidos (`NULL`). Índices para `province` y `contact_type`; fecha usa tipo `DATE`.
- CRUD valida estrictamente, guarda los campos y audita la acción sin copiar valores personales a `audit_logs`.
- CSV acepta las columnas opcionales anteriores, preserva encabezados legacy `email`, `first_name`, `last_name`, valida cada fila y mantiene la normalización actual de email, deduplicación e idempotencia.
- La vista de importación muestra esos atributos en una muestra de filas. Filas vacías se conservan como `NULL`; reimportar emails existentes sigue siendo omitido, no sobrescribe datos.
- El constructor añade filtros exactos por provincia, tipo, empresa y origen, más comparación `on/before/after` para fecha de alta y nacimiento. Textos se comparan sin distinguir mayúsculas usando SQL parametrizado; valores de fecha se validan como fechas ISO. No se construye SQL dinámico con entradas del usuario.

## Límites

- No crear etiquetas, campos personalizados, compras, idioma, zona horaria, estado técnico, histórico de compras ni tracking de compra en este bloque.
- No implementar XLSX ni actualización seleccionable de contactos existentes, y no convertir el origen de una fila en consentimiento.
- Filtros de edad exacta y cumpleaños anual quedan para cuando exista una política de fecha/zonahoraria comercial definida en el dominio.

## Verificación

- Probar migración/backfill nullable, CRUD con/contra valores válidos, CSV con columnas nuevas y legacy, fechas inválidas/futuras, deduplicación, privacidad de auditoría, persistencia en worker y filtros en grupos AND/OR.
- Confirmar que contactos importados no generan `subscriptions` ni pueden evadir supresión.
- Ejecutar suite PHP, Pint, PHPStan, check/lint, TypeScript, build, Compose config y `git diff --check`; aplicar migración MySQL local y reconstruir el panel.
