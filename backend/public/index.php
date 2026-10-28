<?php

/**
 * Punto de entrada de la API.
 */

declare(strict_types=1);

use ErpPyme\Core\Config;
use ErpPyme\Core\Respuesta;
use ErpPyme\Core\Router;
use ErpPyme\Modules\Auth\ControladorAuth;
use ErpPyme\Modules\Catalogo\ControladorCategorias;
use ErpPyme\Modules\Catalogo\ControladorProductos;
use ErpPyme\Modules\Inventario\ControladorInventario;
use ErpPyme\Modules\Movimientos\ControladorMovimientos;
use FastRoute\RouteCollector;

require dirname(__DIR__) . '/vendor/autoload.php';

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

date_default_timezone_set(Config::texto('ERP_TIMEZONE', 'America/Santiago'));

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
Router::aplicarCors();

(new Router())->despachar(static function (RouteCollector $r): void {
    // Healthcheck, sin autenticación
    $r->addRoute('GET', '/api/salud', static function (): void {
        Respuesta::json(['estado' => 'ok', 'servicio' => 'erp-pyme-api', 'hora' => date('c')]);
    });

    // Autenticación
    $r->addRoute('POST', '/api/auth/login', [ControladorAuth::class, 'ingresar']);
    $r->addRoute('POST', '/api/auth/refrescar', [ControladorAuth::class, 'renovar']);
    $r->addRoute('POST', '/api/auth/logout', [ControladorAuth::class, 'salir']);
    $r->addRoute('GET', '/api/auth/yo', [ControladorAuth::class, 'yo']);

    // Categorías
    $r->addRoute('GET', '/api/categorias', [ControladorCategorias::class, 'listar']);
    $r->addRoute('POST', '/api/categorias', [ControladorCategorias::class, 'crear']);
    $r->addRoute('GET', '/api/categorias/{id:\d+}', [ControladorCategorias::class, 'obtener']);
    $r->addRoute('PUT', '/api/categorias/{id:\d+}', [ControladorCategorias::class, 'actualizar']);
    $r->addRoute('DELETE', '/api/categorias/{id:\d+}', [ControladorCategorias::class, 'eliminar']);

    // Productos
    $r->addRoute('GET', '/api/productos', [ControladorProductos::class, 'listar']);
    $r->addRoute('POST', '/api/productos', [ControladorProductos::class, 'crear']);
    $r->addRoute('GET', '/api/productos/{id:\d+}', [ControladorProductos::class, 'obtener']);
    $r->addRoute('PUT', '/api/productos/{id:\d+}', [ControladorProductos::class, 'actualizar']);
    $r->addRoute('DELETE', '/api/productos/{id:\d+}', [ControladorProductos::class, 'eliminar']);

    // Movimientos
    $r->addRoute('GET', '/api/movimientos', [ControladorMovimientos::class, 'listar']);
    $r->addRoute('POST', '/api/movimientos', [ControladorMovimientos::class, 'crear']);
    $r->addRoute('GET', '/api/movimientos/{id:\d+}', [ControladorMovimientos::class, 'obtener']);

    // Tablero y reposición
    $r->addRoute('GET', '/api/inventario/tablero', [ControladorInventario::class, 'tablero']);
    $r->addRoute('GET', '/api/inventario/reposicion', [ControladorInventario::class, 'reposicion']);
});
