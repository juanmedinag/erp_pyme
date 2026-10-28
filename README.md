# ERP Pyme - Módulo de inventario

Prototipo de gestión de inventario para pymes, desarrollado para el proyecto
f4_s11_jmedina (ACIF3001 - Proyecto de Desarrollo).

Incluye catálogo de productos y categorías, registro de entradas, salidas y
devoluciones, y alerta cuando un producto llega a su punto de reorden.

## Tecnologías

- Frontend: Next.js 16, React 19, TypeScript, Tailwind CSS 4
- Backend: PHP 8.3 con Apache (API REST)
- Base de datos: MySQL 8.4
- Docker Compose para el entorno local

El frontend se basó en el de Operis V2 y el backend en la estructura de
Operis (controladores, servicios y repositorios).

## Cómo levantarlo

Se necesita Docker Desktop.

```bash
cd erp_pyme
cp .env.example .env
docker compose up -d --build
```

La primera vez tarda unos minutos porque instala dependencias, compila el
frontend y crea la base de datos.

| Servicio | Dirección |
|---|---|
| Aplicación | http://localhost:3100 |
| API | http://localhost:8100/api |
| MySQL | localhost:3320 |

Usuario inicial: `admin@erppyme.cl` / `Inventario2026` (se puede cambiar en
`.env` antes del primer arranque).

La base parte vacía. Primero hay que crear una categoría y después los
productos.

Comandos útiles:

```bash
docker compose ps
docker compose logs -f api
docker compose down        # detiene los contenedores
docker compose down -v     # detiene y borra la base de datos
```

### Modo del frontend

En `.env`, `ERP_WEB_MODO` puede ser:

- `produccion` (por defecto): compila todo al arrancar. Después de modificar
  el frontend hay que ejecutar `docker compose restart web`.
- `desarrollo`: recarga los cambios automáticamente, pero cada pantalla se
  compila la primera vez que se abre y es más lento.

`ERP_OPCACHE_CONGELADO=1` hace que PHP no revise si cambió el código en cada
petición. Mejora el rendimiento, pero después de editar un `.php` hay que
reiniciar `api`.

## Requerimientos

| ID | Descripción | Implementación |
|---|---|---|
| RF01 | CRUD y filtros del catálogo | `Modules/Catalogo`, pantallas Productos y Categorías |
| RF02 | Entradas, salidas y devoluciones | `Modules/Movimientos`, pantalla Movimientos |
| RF03 | Alerta cuando stock_actual <= punto_reorden | `ReglaPuntoReorden`, vista `v_reposicion`, Inicio |
| RNF01 | Consultas en menos de 200 ms | índices, `scripts/pt01_rendimiento.php` |
| RNF02 | Integridad de datos | claves foráneas, CHECK, transacciones |
| RNF03 | Autenticación y contraseñas con hash | `Modules/Auth`, `Core/Jwt`, `Core/Sesion` |
| RNF04 | Separación por capas | backend en módulos, TypeScript en el frontend |

Más detalle en [docs/TRAZABILIDAD.md](docs/TRAZABILIDAD.md) y
[docs/ARQUITECTURA.md](docs/ARQUITECTURA.md).

## Pruebas

```bash
# Pruebas unitarias
docker compose exec api ./vendor/bin/phpunit

# Prueba de rendimiento PT-01 (50 consultas concurrentes)
docker compose exec api php scripts/pt01_rendimiento.php --consultas=50 --url=http://127.0.0.1

# Revisión de tipos del frontend
docker compose exec web npm run typecheck
```

Resultado de PT-01 (22-09-2026, con 5.001 productos y 20.004 movimientos):
promedios de 82,9 ms, 108,2 ms y 102,4 ms en tres ejecuciones.

## Estructura

```
erp_pyme/
  docker-compose.yml
  backend/
    public/index.php         rutas de la API
    src/Core/                conexión, router, validación, JWT, sesión
    src/Modules/             Auth, Catalogo, Movimientos, Inventario
    database/migrations/     esquema SQL
    scripts/                 instalación y prueba de rendimiento
    tests/                   PHPUnit
  frontend/
    src/app/                 pantallas
    src/components/          componentes
    src/lib/                 cliente de la API, sesión, formatos
  docs/
```

## Fuera del alcance

Multiempresa, bodegas, lotes y series, conteos, reservas, valorización,
facturación electrónica y cálculo de EOQ.
