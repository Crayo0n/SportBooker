# SportBooker

![CI](https://github.com/Crayo0n/SportBooker/actions/workflows/ci.yml/badge.svg)
![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-3-06B6D4?logo=tailwindcss&logoColor=white)
![Vite](https://img.shields.io/badge/Vite-7-646CFF?logo=vite&logoColor=white)
![Database](https://img.shields.io/badge/DB-MySQL_%7C_SQLite-4479A1?logo=mysql&logoColor=white)
![License](https://img.shields.io/badge/License-MIT-green)

**SportBooker** es una plataforma web para la **gestión y reservación de complejos y canchas deportivas**, construida con **Laravel 12**, **PHP 8.2+**, **Tailwind CSS** y **Vite**. Implementa verificación documental de usuarios (KYC), control de acceso por roles (**RBAC**), consulta de disponibilidad horaria vía API REST, reservas puntuales, abonos recurrentes para equipos y bloqueos por mantenimiento.

---

## Características y Reglas de Negocio

- **Verificación documental (KYC):**
  - El registro de **Cliente Ocasional** solicita identificación oficial (INE) y comprobante de domicilio.
  - El registro de **Cliente Recurrente (Equipo)** solicita CURP y 5 documentos (INE, comprobante de domicilio, oficio de petición, roster de liga y certificado médico).
  - Las cuentas nacen en estatus `PendienteVerificacion` y no pueden iniciar sesión hasta ser aprobadas por un `SuperAdmin`.
- **Control de acceso por roles (RBAC):** middleware [`EnsureUserHasRole`](app/Http/Middleware/EnsureUserHasRole.php) (`role:...`) protegiendo rutas administrativas, carga/descarga de documentos y gestión de canchas.
- **API de disponibilidad horaria:** `GET /api/disponibilidad/{cancha_id}?fecha=YYYY-MM-DD` calcula dinámicamente los horarios libres (08:00 a 22:00) excluyendo reservas activas y bloqueos de mantenimiento.
- **Reservas puntuales y política de cancelación:**
  - Validación por traslape estricto de intervalos (`hora_inicio < fin && hora_fin > inicio`) que permite horarios contiguos (ej. 19:00–20:00 y 20:00–21:00) y bloquea choques con reservas o mantenimientos.
  - Los clientes solo pueden cancelar reservas con al menos **24 horas de anticipación**; el `AdminCancha` del complejo (y `SuperAdmin`) puede cancelar en cualquier momento.
- **Abonos recurrentes para equipos:** el representante solicita un rango de fechas y día de la semana; al aprobarlo el `AdminCancha`, el sistema valida conflictos en **todas** las fechas proyectadas antes de generar las reservas en masa.
- **Gestión operativa:** CRUD de complejos/canchas con protección contra borrado si existen reservas futuras activas y creación de bloqueos de mantenimiento.

---

## Arquitectura y Flujo por Roles

```mermaid
flowchart TB
    subgraph Roles["Usuarios y Roles"]
        Guest["Visitante"]
        Client["Cliente Ocasional / Recurrente"]
        Admin["Admin de Cancha"]
        Super["SuperAdmin"]
    end

    subgraph App["SportBooker (Laravel 12 + Vite/Tailwind)"]
        Auth["Auth + Check Status"]
        RBAC["Middleware RBAC (EnsureUserHasRole)"]
        Catalog["Catálogo y Detalle"]
        API["API Disponibilidad (/api/disponibilidad)"]
        Res["Reservas y Abonos"]
        Mgmt["Gestión de Canchas y Bloqueos"]
        Verify["Verificación KYC y Admins"]
        Docs["Almacenamiento Privado (local disk)"]
    end

    DB[("Base de Datos (SQLite / MySQL)")]

    Guest -->|"GET /canchas"| Catalog
    Guest -->|"POST /registro/* (Docs)"| Auth
    Client -->|"POST /login (Aprobado)"| Auth
    Admin -->|"POST /login"| Auth
    Super -->|"POST /login"| Auth

    Auth --> RBAC
    Client -->|"GET /api/disponibilidad"| API
    Client -->|"POST /reservar y /solicitar-abono"| Res
    Admin -->|"CRUD /admin/canchas y /bloqueos"| Mgmt
    Admin -->|"Aprobar / Rechazar abonos"| Res
    Super -->|"CRUD /superadmin/admins"| Verify
    Super -->|"GET /superadmin/documentos/{id}"| Docs

    Catalog --> DB
    API --> DB
    Res --> DB
    Mgmt --> DB
    Verify --> DB
    Auth --> Docs
```

---

## Modelo de Datos

La base de datos define **9 tablas de dominio** (además de `sessions`, `cache`, `jobs` y `password_reset_tokens` de Laravel):

| Tabla | Descripción |
| :--- | :--- |
| `roles_tabla` | Catálogo de roles (`SuperAdmin`, `AdminCancha`, `ClienteOcasional`, `ClienteRecurrente`). |
| `users` | Cuentas de usuario con `role_id`, `nombre`, `apellido`, `phone_number`, `curp` y `status`. |
| `complejos_tabla` | Complejos deportivos asignados a un `admin_user_id` único. |
| `canchas_tabla` | Canchas por complejo con deporte, precio por hora y estado (`Disponible` / `En Mantenimiento`). |
| `horarios_operacion_tabla` | Horarios de apertura/cierre por día de la semana para cada complejo. |
| `documentos_usuarios_tabla` | Referencias a archivos privados (INE, comprobantes, oficios, roster y certificado médico). |
| `reservaciones_tabla` | Reservas confirmadas/canceladas con clave única `(cancha_id, hora_inicio)`. |
| `reservaciones_equipos_tabla` | Solicitudes de abonos recurrentes semanales para equipos. |
| `bloqueos_admin_tabla` | Bloqueos administrativos por mantenimiento con rango horario y motivo. |

---

## Rutas y Endpoints Principales

| Acceso | Método | Ruta | Descripción |
| :--- | :---: | :--- | :--- |
| Público | `GET` | `/` | Página de inicio |
| Público | `GET` | `/canchas` | Catálogo de canchas disponibles |
| Público | `GET` | `/api/disponibilidad/{cancha_id}?fecha=YYYY-MM-DD` | Horas libres en formato JSON |
| Público | `GET`/`POST` | `/registro/Usuario_ocasional` | Registro con INE y comprobante |
| Público | `GET`/`POST` | `/registro/recurrente` | Registro de equipo con 5 documentos |
| Autenticado | `GET` | `/mi-dashboard` | Panel dinámico según el rol |
| Autenticado | `GET`/`POST` | `/reservar/{id}`, `/reservar` | Consulta y creación de reserva |
| Autenticado | `POST` | `/reservas/cancelar/{id}` | Cancelación (regla de 24 h para clientes) |
| Autenticado | `GET`/`PUT` | `/perfil`, `/perfil/editar`, `/perfil/documento/{id}` | Gestión de perfil y documentos propios |
| `ClienteRecurrente` | `GET`/`POST` | `/solicitar-abono` | Solicitud de reservas semanales |
| `AdminCancha` | `GET`/`POST`/`PUT`/`DELETE` | `/admin/canchas/*` | CRUD de canchas del complejo propio |
| `AdminCancha` | `GET` | `/admin/abonos/pendientes`, `aprobar/{id}`, `rechazar/{id}` | Revisión de abonos de equipo |
| `AdminCancha` | `GET`/`POST` | `/admin/bloqueos/crear`, `/admin/bloqueos` | Bloqueos por mantenimiento |
| `SuperAdmin` | `GET`/`POST`/`PUT`/`DELETE` | `/superadmin/admins/*` | Gestión de administradores de cancha |
| `SuperAdmin` | `GET` | `/superadmin/verificacion`, `aprobar/{id}`, `rechazar/{id}` | Aprobación/rechazo de usuarios KYC |
| `SuperAdmin` | `GET` | `/superadmin/documentos/{id}` | Descarga protegida de documentos |

---

## Instalación Rápida (Local)

### Requisitos
- PHP `>= 8.2` con extensiones `pdo_sqlite` (o `pdo_mysql`), `mbstring`, `xml`, `ctype`, `bcmath`
- Composer `2.x`
- Node.js `>= 20` y `npm`

### Arranque en 1 minuto (SQLite por defecto)

```bash
git clone https://github.com/Crayo0n/SportBooker.git
cd SportBooker

composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite

php artisan migrate --seed
npm install
npm run build

php artisan serve
```

La aplicación estará disponible en `http://127.0.0.1:8000`.

> **¿Prefieres MySQL?** En `.env`, comenta `DB_CONNECTION=sqlite` y descomenta el bloque `DB_CONNECTION=mysql` completando tus credenciales locales antes de ejecutar `php artisan migrate --seed`.

---

## Cuentas de Prueba (Seeders)

Al ejecutar `php artisan migrate --seed` se crean los siguientes usuarios de demostración (contraseña común: `12345678`):

| Rol | Correo | Estatus | Uso |
| :--- | :--- | :--- | :--- |
| `SuperAdmin` | `super@admin.com` | `Aprobado` | Panel maestro y verificación documental |
| `AdminCancha` | `admin@complejo.com` | `Aprobado` | Gestión de canchas, bloqueos y abonos |
| `ClienteOcasional` | `cliente@test.com` | `Aprobado` | Reservas puntuales y consulta de historial |
| `ClienteRecurrente` | `equipo@test.com` | `Aprobado` | Solicitud de abonos semanales |
| `ClienteOcasional` | `pendiente@test.com` | `PendienteVerificacion` | Probar bloqueo de login antes de aprobación |

---

## Pruebas Automatizadas y CI

La suite de **PHPUnit** cubre autenticación (incluyendo bloqueo de cuentas pendientes), RBAC, verificación KYC, API de disponibilidad, traslapes de reservas, bloqueos de mantenimiento, política de cancelación de 24 h, abonos recurrentes y ejecución de seeders:

```bash
php artisan test
```

El workflow de **GitHub Actions** ([`.github/workflows/ci.yml`](.github/workflows/ci.yml)) ejecuta automáticamente `php artisan test` y `npm run build` en cada `push` y `pull_request` hacia `main`.

---

## Licencia

Distribuido bajo la licencia **MIT**. Consulta [LICENSE](LICENSE) para más detalles.
