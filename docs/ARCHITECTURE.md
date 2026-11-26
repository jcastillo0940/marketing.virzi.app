# Arquitectura

Monolito Laravel 13 con Vue 3, TypeScript, Tailwind e Inertia. Fortify controla la identidad y el enrolamiento TOTP. El panel se sirve mediante Nginx y PHP-FPM; MySQL almacena cuentas, sesiones y auditoría. Redis provee caché y cola. El diseño usa UTC en persistencia y America/Panama para el futuro calendario comercial.

```mermaid
flowchart LR
    B[Navegador] --> N[Nginx]
    N --> A[Laravel e Inertia]
    A --> D[(MySQL)]
    A --> R[(Redis)]
    A --> M[Mailpit]
    R --> W[Worker]
    S[Scheduler] --> D
```

```mermaid
erDiagram
    USERS o|--o{ SESSIONS : inicia
    USERS o|--o{ AUDIT_LOGS : ejecuta
```

La sesión se revoca eliminando su fila. Los permisos iniciales se resuelven por rol en servidor. Se difiere el alcance por sucursal hasta disponer de sucursales y recursos de audiencia. El resto de módulos y contratos API se incorporan en orden de hito.
