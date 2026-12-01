# Constructor de grupos anidados para segmentos

## Objetivo

Permitir que el usuario combine condiciones de audiencia con grupos `Todas (AND)` y `Cualquiera (OR)`, manteniendo las versiones actuales de segmentos y el filtro obligatorio de lista, consentimiento, archivo y supresión.

## Decisiones

- Guardar el árbol completo en el JSON existente `segment_versions.rules`; no hace falta migración. Se conserva `segment_versions.operator` como operador raíz para compatibilidad con consumidores y registros antiguos.
- Formato nuevo: `{type: "group", operator: "all"|"any", children: [...]}`; condiciones: `{type: "rule", field: ..., operator: "is"|"is_not", value: ...}`.
- Mantener lectura de los arrays planos actuales. Se normalizan a un grupo raíz usando la columna `operator`, así las campañas y snapshots históricos continúan funcionando.
- En esta iteración, los campos permitidos son únicamente los existentes en contactos y tablas relacionadas: género declarado, sucursal asignada y sucursal preferida. No se inventan atributos que todavía no existen.
- Limitar árbol a 4 niveles contando la raíz, 40 nodos, 12 hijos por grupo y operadores tipados allowlist. Grupos anidados vacíos no son válidos; raíz vacía conserva el significado actual de “todos los contactos elegibles de la lista”.
- `is_not` para sucursal asignada incluye contactos sin relación a sucursal; `is_not` para sucursal preferida incluye contactos sin sucursal preferida. Así “no es” funciona como complemento dentro del conjunto elegible.
- El compilador construye `where` anidados mediante Query Builder; nombres de campo/operador se resuelven en mapas fijos y cada valor es un binding. No hay SQL ni expresiones del usuario.
- Cada segmento nuevo sigue creando la versión 1 y conserva la definición usada por la audiencia; las versiones antiguas no se reescriben.

## Interacción

- El formulario comienza con un grupo raíz `Todas`.
- Se agregan condiciones y grupos `Todas`/`Cualquiera`, hasta el límite; los grupos se pueden anidar y eliminar.
- Cada regla muestra un selector de campo, operador y valor. Los selects de sucursal usan las sucursales actuales.
- El guardado crea una versión y abre la vista previa paginada de destinatarios elegibles; el total cuenta después de aplicar lista, suscripción, archivo y supresión global.
- Los errores estructurales y límites se muestran junto al formulario; no se guarda un árbol parcial inválido.

## Verificación

- Probar equivalencia legacy, AND raíz con OR anidado, OR raíz con AND anidado, operadores negativos, filtros de sucursal, rechazo de nodos/campos/operadores desconocidos, límites de profundidad/tamaño y supresión global.
- Probar que `NewsletterPreflight` conserva el mismo total al leer un segmento nuevo y uno histórico.
- Ejecutar PHPUnit, Pint, PHPStan, format/lint, TypeScript, build y `git diff --check`.

## Fuera de este bloque

Edad, provincia, tipo de contacto, etiquetas, compra, interacción, inclusiones/exclusiones por listas/segmentos/contactos y conteo estimado en vivo requieren campos, eventos o relaciones que todavía no existen. Este bloque no declara completa la sección de segmentación maestra.
