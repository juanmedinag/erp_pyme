<?php

declare(strict_types=1);

namespace ErpPyme\Modules\Movimientos;

use ErpPyme\Core\Database;
use PDO;

final class RepositorioMovimientos
{
    private PDO $bd;

    public function __construct(?PDO $conexion = null)
    {
        $this->bd = $conexion ?? Database::conexion();
    }

    /**
     * Lee el producto con FOR UPDATE para que dos movimientos simultáneos
     * sobre el mismo producto no trabajen con el mismo stock.
     *
     * @return array<string,mixed>|null
     */
    public function bloquearProducto(int $idProducto): ?array
    {
        $sentencia = $this->bd->prepare(
            'SELECT id_producto, nombre, sku, stock_actual, punto_reorden, activo
               FROM producto
              WHERE id_producto = :id
              FOR UPDATE'
        );
        $sentencia->execute(['id' => $idProducto]);
        $fila = $sentencia->fetch();

        return $fila === false ? null : $fila;
    }

    public function aplicarStock(int $idProducto, float $stockPosterior): void
    {
        $this->bd->prepare('UPDATE producto SET stock_actual = :stock WHERE id_producto = :id')
            ->execute(['stock' => $stockPosterior, 'id' => $idProducto]);
    }

    /** @param array<string,mixed> $datos */
    public function insertar(array $datos): int
    {
        $sentencia = $this->bd->prepare(
            'INSERT INTO movimiento_stock (id_producto, id_usuario, tipo, cantidad,
                                           stock_anterior, stock_posterior,
                                           precio_unitario, motivo, referencia)
             VALUES (:producto, :usuario, :tipo, :cantidad,
                     :anterior, :posterior, :precio, :motivo, :referencia)'
        );
        $sentencia->execute([
            'producto' => $datos['idProducto'],
            'usuario' => $datos['idUsuario'],
            'tipo' => $datos['tipo'],
            'cantidad' => $datos['cantidad'],
            'anterior' => $datos['stockAnterior'],
            'posterior' => $datos['stockPosterior'],
            'precio' => $datos['precioUnitario'],
            'motivo' => $datos['motivo'],
            'referencia' => $datos['referencia'],
        ]);

        return (int) $this->bd->lastInsertId();
    }

    private const COLUMNAS = 'm.id_movimiento, m.id_producto, m.id_usuario, m.tipo, m.cantidad,
                              m.stock_anterior, m.stock_posterior, m.precio_unitario, m.motivo,
                              m.referencia, m.creado_en, p.nombre AS producto, p.sku,
                              p.unidad_medida, u.nombre AS usuario';

    private const ORIGEN = 'FROM movimiento_stock m
                            JOIN producto p ON p.id_producto = m.id_producto
                            LEFT JOIN usuario u ON u.id_usuario = m.id_usuario';

    /** @return list<array<string,mixed>> */
    public function ultimos(int $limite): array
    {
        $limite = max(1, $limite);
        $filas = $this->bd->query(
            'SELECT ' . self::COLUMNAS
            . " FROM (SELECT id_movimiento FROM movimiento_stock
                        ORDER BY creado_en DESC, id_movimiento DESC LIMIT {$limite}) recientes
                JOIN movimiento_stock m ON m.id_movimiento = recientes.id_movimiento
                JOIN producto p ON p.id_producto = m.id_producto
                LEFT JOIN usuario u ON u.id_usuario = m.id_usuario
                ORDER BY m.creado_en DESC, m.id_movimiento DESC"
        )->fetchAll();
        return array_map([$this, 'mapear'], $filas);
    }

    /** @return array<string,mixed>|null */
    public function porId(int $id): ?array
    {
        $sentencia = $this->bd->prepare(
            'SELECT ' . self::COLUMNAS . ' ' . self::ORIGEN . ' WHERE m.id_movimiento = :id'
        );
        $sentencia->execute(['id' => $id]);
        $fila = $sentencia->fetch();

        return $fila === false ? null : $this->mapear($fila);
    }

    /** @return array{filas:list<array<string,mixed>>,total:int} */
    public function listar(
        ?int $idProducto,
        string $tipo,
        string $desde,
        string $hasta,
        string $texto,
        int $pagina,
        int $porPagina
    ): array {
        $condiciones = [];
        $parametros = [];

        if ($idProducto !== null) {
            $condiciones[] = 'm.id_producto = :producto';
            $parametros['producto'] = $idProducto;
        }
        if ($tipo !== '') {
            $condiciones[] = 'm.tipo = :tipo';
            $parametros['tipo'] = $tipo;
        }
        if ($desde !== '') {
            $condiciones[] = 'm.creado_en >= :desde';
            $parametros['desde'] = $desde . ' 00:00:00';
        }
        if ($hasta !== '') {
            $condiciones[] = 'm.creado_en <= :hasta';
            $parametros['hasta'] = $hasta . ' 23:59:59';
        }
        if ($texto !== '') {
            $condiciones[] = '(p.nombre LIKE :texto_nombre OR p.sku LIKE :texto_sku OR m.motivo LIKE :texto_motivo OR m.referencia LIKE :texto_referencia)';
            foreach (['texto_nombre', 'texto_sku', 'texto_motivo', 'texto_referencia'] as $clave) {
                $parametros[$clave] = '%' . $texto . '%';
            }
        }

        $donde = $condiciones === [] ? '' : ' WHERE ' . implode(' AND ', $condiciones);

        $conteo = $this->bd->prepare('SELECT COUNT(*) ' . self::ORIGEN . $donde);
        $conteo->execute($parametros);
        $total = (int) $conteo->fetchColumn();

        $limite = max(1, $porPagina);
        $desplazamiento = max(0, $pagina) * $limite;

        $sentencia = $this->bd->prepare(
            'SELECT ' . self::COLUMNAS . ' ' . self::ORIGEN . $donde
            . " ORDER BY m.creado_en DESC, m.id_movimiento DESC LIMIT {$limite} OFFSET {$desplazamiento}"
        );
        $sentencia->execute($parametros);

        return [
            'filas' => array_map([$this, 'mapear'], $sentencia->fetchAll()),
            'total' => $total,
        ];
    }

    /** @return array<string,int> */
    public function resumenPorTipo(): array
    {
        $filas = $this->bd->query(
            'SELECT tipo, COUNT(*) AS total FROM movimiento_stock GROUP BY tipo'
        )->fetchAll();

        $resumen = ['ENTRADA' => 0, 'SALIDA' => 0, 'DEVOLUCION' => 0, 'AJUSTE' => 0];
        foreach ($filas as $fila) {
            $resumen[(string) $fila['tipo']] = (int) $fila['total'];
        }

        return $resumen;
    }

    /** @param array<string,mixed> $fila */
    private function mapear(array $fila): array
    {
        $tipo = (string) $fila['tipo'];
        $cantidad = (float) $fila['cantidad'];

        return [
            'id' => (int) $fila['id_movimiento'],
            'idProducto' => (int) $fila['id_producto'],
            'producto' => (string) $fila['producto'],
            'sku' => (string) $fila['sku'],
            'unidadMedida' => (string) $fila['unidad_medida'],
            'tipo' => $tipo,
            'cantidad' => $cantidad,
            'efecto' => $tipo === 'AJUSTE'
                ? round((float) $fila['stock_posterior'] - (float) $fila['stock_anterior'], 3)
                : ($tipo === 'SALIDA' ? -$cantidad : $cantidad),
            'stockAnterior' => (float) $fila['stock_anterior'],
            'stockPosterior' => (float) $fila['stock_posterior'],
            'precioUnitario' => $fila['precio_unitario'] === null ? null : (float) $fila['precio_unitario'],
            'motivo' => $fila['motivo'] === null ? null : (string) $fila['motivo'],
            'referencia' => $fila['referencia'] === null ? null : (string) $fila['referencia'],
            'usuario' => $fila['usuario'] === null ? null : (string) $fila['usuario'],
            'creadoEn' => (string) $fila['creado_en'],
        ];
    }
}
