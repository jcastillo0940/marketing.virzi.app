# Progreso — etiquetas y segmentos

## Completado

- Pruebas RED primero confirmaron que faltaban las tablas de etiquetas; luego pasaron los escenarios de guardar/normalizar, sincronizar, ocultar al rol Sucursal, evaluar regla negativa anidada y rechazar identificadores inexistentes.
- Migración MySQL y SQLite reversible con catálogo global normalizado y pivot indexado.
- CRUD de contacto crea y sincroniza etiquetas dentro de la transacción; un update que no envía `tags` conserva relaciones existentes.
- Directorio autorizado y ficha administrativa muestran etiquetas; el campo de escritura permite sugerencias, múltiples valores separados por coma y estados de formulario existentes.
- Editor de segmentos usa catálogo del backend y ofrece `Es`/`No es`; Query Builder usa `EXISTS`/`NOT EXISTS` con ID validado. Las reglas siguen sobre base de elegibilidad que requiere consentimiento y aplica archivado/supresión.
- Contrato UX, guía operativa y seguimiento maestro actualizados.

## Verificación

- RED: 2 pruebas fallan por tabla `tags` inexistente.
- GREEN: 4 pruebas enfocadas pasan, 48 aserciones.
- Suite: 152 pruebas, 920 aserciones.
- Pint serial pasa; PHPStan serial pasa con 0 errores.
- Frontend: 107 archivos formateados/verificados con un thread; lint configurado sin warnings, TypeScript y build aprobados.
- Compose config y `git diff --check` aprobados.
- Migración aplicada en MySQL local; suite enfocada aislada con SQLite dentro de Compose aprobada. Login HTTP 200, Mailpit API HTTP 200, Redis PONG, app healthy.

## Incidente de recursos

- `composer test` con procesos paralelos y `npm run check:fix` agotaron la memoria/paginación de Windows y finalizaron con error. Pint, PHPStan, formato y lint se repitieron en modo serial y aprobaron; la suite completa PHP se ejecutó directa y aprobó. Docker se pausó durante frontend checks y luego se reconstruyó/reinició.

## Pendiente relacionado

- XLSX, mapping/edit/update de CSV, asignación de etiquetas en importación, borrado del catálogo, taxonomía y selectores de todas/cualquiera quedan abiertos.
