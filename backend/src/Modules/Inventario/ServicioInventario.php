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
                    SUM(activo = 1 AND punto_reorden > 0
                        AND stock_actual <= punto_reorden)           AS por_reponer,
                    SUM(activo = 1 AND stock_actual = 0)             AS sin_stock,
                    COALESCE(SUM(CASE WHEN activo = 1
                        THEN stock_actual * precio_compra ELSE 0 END), 0) AS valor_inventario
               FROM producto'
        )->fetch();

        $categorias = (int) $this->bd->query('SELECT COUNT(*) FROM categoria')->fetchColumn();

        return [
            'totalProductos' => (int) $resumen['total_productos'],
            'productosActivos' => (int) $resumen['activos'],
            'productosPorReponer' => (int) $resumen['por_reponer'],
            'productosSinStock' => (int) $resumen['sin_stock'],
            'valorInventario' => round((float) $resumen['valor_inventario'], 2),
            'totalCategorias' => $categorias,
            'movimientos' => (new RepositorioMovimientos($this->bd))->resumenPorTipo(),
            'reposicion' => $this->reposicion(10),
            'ultimosMovimientos' => $this->ultimosMovimientos(8),
        ];
    }

    /**
     * Productos en o bajo el punto de reorden (vista v_reposicion).
     *
     * @return list<array<string,mixed>>
     */
    public function reposicion(int $limite = 100): array
    {
        $tope = max(1, min($limite, 500));
        $filas = $this->bd->query(
            "SELECT id_producto, sku, nombre, unidad_medida, stock_actual,
                    punto_reorden, faltante, id_categoria, categoria
               FROM v_reposicion
              ORDER BY faltante DESC, nombre
              LIMIT {$tope}"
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

    /** @return list<array<string,mixed>> */
    private function ultimosMovimientos(int $limite): array
    {
        return (new RepositorioMovimientos($this->bd))
            ->listar(null, '', '', '', '', 0, $limite)['filas'];
    }
}
