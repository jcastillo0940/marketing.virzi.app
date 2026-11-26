# Despliegue

El Dockerfile incluye objetivos development, production y nginx. El entorno local se ejecuta con Compose y enlaces exclusivos a localhost. MySQL y Redis residen en una red interna.

Para Google Cloud se propone Compute Engine. Antes de desplegar hay que confirmar capacidad, red, presupuesto y dominio. La infraestructura deberá terminar TLS, restringir administración, proteger APP_KEY y credenciales y montar almacenamiento persistente. La plantilla de producción, migraciones controladas, restauración y rollback se verificarán en el hito 7.
