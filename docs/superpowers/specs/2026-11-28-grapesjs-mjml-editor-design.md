# Editor de newsletter GrapesJS y MJML

## Intención

Completar el editor de contenido para que Marketing diseñe correos responsivos con bloques reutilizables y reciba una vista previa fiel, manteniendo persistencia, compilación verificable por servidor y compatibilidad con las campañas ya existentes.

## Alcance

- Incorporar GrapesJS con el plugin oficial `grapesjs-mjml`, desactivar su almacenamiento propio y conservar el contenido en Laravel.
- Guardar fuente MJML, HTML compilado y texto plano en borradores y plantillas; copiar estos campos al aplicar una plantilla y congelarlos en el snapshot de aprobación.
- Compilar MJML en proceso Node separado, limitado por tamaño, memoria y tiempo; ignorar includes y exigir validación estricta.
- Rechazar componentes de HTML crudo, includes, estilos arbitrarios, protocolos URL activos y documentos fuera del contenedor MJML. Mantener la vista previa sin ejecutar scripts ni cargar imágenes externas.
- Permitir a los correos existentes seguir utilizando sus bloques tipados; un borrador usa uno u otro formato, no mezcla contenido.
- Mantener Mailpit/.test y prohibir SMTP/SES externo en local y pruebas.

## Enfoques considerados

1. **Aceptar HTML compilado desde el navegador.** Menor complejidad, pero el backend no puede demostrar correspondencia ni seguridad; descartado.
2. **Compilar en una llamada aislada a Node desde Laravel y congelar salida verificada.** Mantiene el monolito, reutiliza el compilador MJML oficial y permite aplicar límites al proceso; elegido.
3. **Servicio compilador separado.** Aísla dependencias, pero agrega un servicio desplegable y una API de red sin necesidad para esta fase; descartado.

## Decisiones técnicas

- MJML en un paquete Node dedicado con lockfile propio para que el runtime PHP no dependa de todas las herramientas frontend.
- Symfony Process invoca Node con argumentos estáticos, stdin/stdout, timeout, memoria máxima y sin shell.
- Laravel valida XML sin acceso de red ni entidades externas, aplica allowlist de elementos/componentes y revisa cada URL antes de guardar.
- La vista previa administrativa usa `iframe` sandboxed con CSP que niega red; la vista previa de correo usa la misma compilación persistida que se congelará al aprobar.
- Cambiar la fuente después de aprobación requiere el ciclo normal de nueva aprobación; runs existentes conservan su snapshot.

## Verificación

Pruebas para XML/elementos/URL maliciosos, límites de compilación, plantillas, snapshots, envíos de prueba capturados y compatibilidad de contenido tipado; suite completa, PHPStan, Pint, lint, TypeScript, build y Compose aislado.
