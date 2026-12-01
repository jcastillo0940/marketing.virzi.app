# SC Marketing

Panel interno de email marketing de Super Carnes. El estado comprobado de la fase 1 está en [seguimiento](docs/IMPLEMENTATION_STATUS.md).

## Instalación local

Requisitos: Docker Desktop o Docker Engine con Compose y contenedores Linux.

1. Copia `.env.example` a `.env`. Define `DB_PASSWORD` con un valor aleatorio. Si el puerto 8080 está ocupado, cambia `APP_PORT` y ajusta `APP_URL` al mismo puerto.
2. Genera `APP_KEY` y guárdala en `.env` mediante el siguiente comando. Conserva la clave entre reinicios.

    ```sh
    docker run --rm php:8.4-cli-trixie php -r 'echo "base64:".base64_encode(random_bytes(32)).PHP_EOL;'
    ```

3. Compila e inicia los servicios.

    ```sh
    docker compose up -d --build
    docker compose exec app php artisan migrate --force
    docker compose exec app php artisan identity:create-admin
    ```

4. Abre http://localhost:8080 e inicia sesión. Si deseas activar TOTP, puedes hacerlo en Seguridad con una aplicación autenticadora. Guarda los códigos de recuperación en un lugar seguro.
5. Abre http://localhost:8025 para consultar el correo capturado por Mailpit.

Para ejecutar las pruebas del backend dentro del contenedor:

```sh
docker compose exec -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e CACHE_STORE=array -e SESSION_DRIVER=array -e QUEUE_CONNECTION=sync -e MAIL_MAILER=array app composer test
```

Para validar el frontend con Node 24 LTS y PHP disponibles:

```sh
npm ci
npm run build
npm run types:check
npm run check
```

Consulta la [arquitectura](docs/ARCHITECTURE.md), la [guía operativa](docs/OPERATIONS.md), los [controles de seguridad](docs/SECURITY.md) y el [despliegue](docs/DEPLOYMENT.md).
