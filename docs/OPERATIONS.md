# Operación local

```sh
docker compose ps
docker compose logs --tail=100 app nginx worker scheduler
docker compose exec app php artisan schedule:list
docker compose exec app php artisan queue:failed
docker compose exec app php artisan queue:restart
```

El endpoint `/up` sirve como comprobación básica de arranque. Ante un problema de acceso, revisa la conexión de MySQL, las migraciones y la clave de Laravel. Ante una cuenta comprometida, ejecuta `docker compose exec app php artisan identity:revoke-sessions ID` desde la consola administrativa y restablece sus credenciales. El flujo completo de gestión de sesiones y el runbook de contingencia siguen pendientes.
