# Edición versionada de segmentos — plan

**Estado:** backend, UI y pruebas enfocadas implementados; gates completos en curso.

- [x] Escribir pruebas RED para exposición de reglas actuales, patch versionado, snapshot de newsletter preservado y denegación de rol Sucursal.
- [x] Añadir PATCH protegido por `contacts.manage`, validación de reglas, serialización transaccional e historial de auditoría.
- [x] Exponer lista, reglas, sucursales y etiquetas activas al editor de segmento guardado.
- [x] Añadir formulario accesible con nombre, lista y constructor de reglas; explicar nueva versión y snapshot anterior.
- [x] Documentar la semántica operativa y UX.
- [x] Ejecutar suite completa (174 pruebas/1137 aserciones), Pint, PHPStan (0 errores), frontend check (116 archivos formato, 67 sin warnings), TypeScript, build (3660 módulos) y diff.
- [x] Verificar Docker Compose operativo y suite aislada en SQLite en memoria (174 pruebas/1137 aserciones).
- [ ] Validar de forma focalizada la consulta `has_all` con MySQL `ONLY_FULL_GROUP_BY`; no ejecutar la suite completa contra la base operativa.
