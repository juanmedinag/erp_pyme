<?php
declare(strict_types=1);

require '/var/www/html/vendor/autoload.php';

if (getenv('ERP_DB_NAME') !== 'erp_validacion') {
    throw new RuntimeException('Este ensayo requiere una base sintética aislada.');
}

$db = ErpPyme\Core\Database::conexion();

switch ($argv[1] ?? '') {
    case 'indices_tablero':
        $db->exec('ALTER TABLE producto ADD INDEX idx_producto_resumen '
            . '(activo, stock_actual, precio_compra, faltante_reposicion)');
        // La variante del tablero incluye el índice de orden del catálogo.
        // no break
    case 'indice_catalogo':
        $db->exec('ALTER TABLE producto ADD INDEX idx_producto_nombre (nombre)');
        print_r($db->query('SHOW INDEX FROM producto')->fetchAll());
        break;
    case 'todos_en_alerta':
        $db->exec('UPDATE producto SET punto_reorden = 90');
        break;
    case 'uno_de_cinco':
        $db->exec('UPDATE producto SET punto_reorden = IF(MOD(id_producto, 5) = 0, 87, 80)');
        break;
    default:
        throw new InvalidArgumentException('Escenario desconocido.');
}

$db->query('ANALYZE TABLE producto')->fetchAll();
foreach ([
    'Paginación de catálogo' => 'SELECT p.*, c.nombre AS categoria FROM producto p '
        . 'JOIN categoria c ON c.id_categoria = p.id_categoria ORDER BY p.nombre LIMIT 50',
    'Resumen de productos' => 'SELECT COUNT(*), SUM(activo = 1), SUM(faltante_reposicion IS NOT NULL), '
        . 'SUM(activo = 1 AND stock_actual = 0), '
        . 'COALESCE(SUM(CASE WHEN activo = 1 THEN stock_actual * precio_compra ELSE 0 END), 0) FROM producto',
    'Resumen de movimientos' => 'SELECT tipo, COUNT(*) FROM movimiento_stock GROUP BY tipo',
] as $name => $query) {
    echo $name, PHP_EOL;
    foreach ($db->query('EXPLAIN ANALYZE ' . $query)->fetchAll(PDO::FETCH_COLUMN) as $line) {
        echo $line, PHP_EOL;
    }
}
