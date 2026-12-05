<?php

declare(strict_types=1);

namespace ErpPyme\Modules\Inventario;

use ErpPyme\Core\Database;
use ErpPyme\Modules\Movimientos\RepositorioMovimientos;
use PDO;

/**
 * Datos del tablero de inicio.
 */
final class ServicioInventario
{
    private PDO $bd;

    public function __construct(?PDO $conexion = null)
    {
        $this->bd = $conexion ?? Database::conexion();
    }

    /** @return array<string,mixed> */
    public function tablero(): array
    {
        $resumen = $this->bd->query(
            'SELECT COUNT(*)                                        AS total_productos,
                    SUM(activo = 1)                                 AS activos,
                    SUM(faltante_reposicion IS NOT NULL)             AS por_reponer,
                    SUM(activo = 1 AND stock_actual = 0)             AS sin_stock,
                    COALESCE(SUM(CASE WHEN activo = 1
                        THEN stock_actual * precio_compra ELSE 0 END), 0) AS valor_inventario
               FROM producto'
        )->fetch();

        $categorias = (int) $this->bd->query('SELECT COUNT(*) FROM categoria')->fetchColumn();
        $movimientos = new RepositorioMovimientos($this->bd);

        return [
            'totalProductos' => (int) $resumen['total_productos'],
            'productosActivos' => (int) $resumen['activos'],
            'productosPorReponer' => (int) $resumen['por_reponer'],
            'productosSinStock' => (int) $resumen['sin_stock'],
            'valorInventario' => round((float) $resumen['valor_inventario'], 2),
            'totalCategorias' => $categorias,
            'movimientos' => $movimientos->resumenPorTipo(),
            'reposicion' => $this->reposicion(10),
            'ultimosMovimientos' => $movimientos->ultimos(8),
        ];
    }

    /**
     * Obtiene primero los SKU ordenados por faltante, y luego su categoría.
     *
     * @return list<array<string,mixed>>
     */
    public function reposicion(int $limite = 100): array
    {
        $tope = max(1, min($limite, 500));
        $filas = $this->bd->query(
            "SELECT p.id_producto, p.sku, p.nombre, p.unidad_medida, p.stock_actual,
                    p.punto_reorden, p.faltante_reposicion AS faltante,
                    c.id_categoria, c.nombre AS categoria
               FROM (
                    SELECT id_producto, sku, nombre, unidad_medida, stock_actual,
                           punto_reorden, faltante_reposicion, id_categoria
                      FROM producto
                     WHERE faltante_reposicion IS NOT NULL
                     ORDER BY faltante_reposicion DESC, nombre, id_producto
                     LIMIT {$tope}
               ) p
               JOIN categoria c ON c.id_categoria = p.id_categoria
              ORDER BY p.faltante_reposicion DESC, p.nombre, p.id_producto"
        )->fetchAll();

        return array_map(static fn (array $fila): array => [
            'id' => (int) $fila['id_producto'],
            'sku' => (string) $fila['sku'],
            'nombre' => (string) $fila['nombre'],
            'unidadMedida' => (string) $fila['unidad_medida'],
            'stockActual' => (float) $fila['stock_actual'],
            'puntoReorden' => (float) $fila['punto_reorden'],
            'faltante' => (float) $fila['faltante'],
            'idCategoria' => (int) $fila['id_categoria'],
            'categoria' => (string) $fila['categoria'],
        ], $filas);
    }

}
