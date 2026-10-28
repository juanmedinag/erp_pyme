<?php

declare(strict_types=1);

namespace ErpPyme\Modules\Catalogo;

use ErpPyme\Core\Database;
use PDO;

final class RepositorioProductos
{
    private PDO $bd;

    public function __construct(?PDO $conexion = null)
    {
        $this->bd = $conexion ?? Database::conexion();
    }

    private const COLUMNAS = 'p.id_producto, p.id_categoria, p.sku, p.nombre, p.descripcion,
                              p.unidad_medida, p.stock_actual, p.punto_reorden, p.precio_compra,
                              p.precio_venta, p.activo, p.creado_en, p.actualizado_en,
                              c.nombre AS categoria';

    /** @return array{filas:list<array<string,mixed>>,total:int} */
    public function listar(
        string $texto,
        ?int $idCategoria,
        bool $soloActivos,
        bool $soloBajoReorden,
        int $pagina,
        int $porPagina
    ): array {
        [$donde, $parametros] = $this->filtros($texto, $idCategoria, $soloActivos, $soloBajoReorden);

        $conteo = $this->bd->prepare("SELECT COUNT(*) FROM producto p {$donde}");
        $conteo->execute($parametros);
        $total = (int) $conteo->fetchColumn();

        $limite = max(1, $porPagina);
        $desplazamiento = max(0, $pagina) * $limite;

        $sentencia = $this->bd->prepare(
            'SELECT ' . self::COLUMNAS . '
               FROM producto p
               JOIN categoria c ON c.id_categoria = p.id_categoria '
            . $donde .
            " ORDER BY p.nombre LIMIT {$limite} OFFSET {$desplazamiento}"
        );
        $sentencia->execute($parametros);

        return [
            'filas' => array_map([$this, 'mapear'], $sentencia->fetchAll()),
            'total' => $total,
        ];
    }

    /** @return array{0:string,1:array<string,mixed>} */
    private function filtros(string $texto, ?int $idCategoria, bool $soloActivos, bool $soloBajoReorden): array
    {
        $condiciones = [];
        $parametros = [];

        if ($texto !== '') {
            $condiciones[] = '(p.nombre LIKE :texto_nombre OR p.sku LIKE :texto_sku OR p.descripcion LIKE :texto_descripcion)';
            foreach (['texto_nombre', 'texto_sku', 'texto_descripcion'] as $clave) {
                $parametros[$clave] = '%' . $texto . '%';
            }
        }
        if ($idCategoria !== null) {
            $condiciones[] = 'p.id_categoria = :categoria';
            $parametros['categoria'] = $idCategoria;
        }
        if ($soloActivos) {
            $condiciones[] = 'p.activo = 1';
        }
        if ($soloBajoReorden) {
            $condiciones[] = 'p.punto_reorden > 0 AND p.stock_actual <= p.punto_reorden';
        }

        return [
            $condiciones === [] ? '' : ' WHERE ' . implode(' AND ', $condiciones),
            $parametros,
        ];
    }

    /** @return array<string,mixed>|null */
    public function porId(int $id): ?array
    {
        $sentencia = $this->bd->prepare(
            'SELECT ' . self::COLUMNAS . '
               FROM producto p
               JOIN categoria c ON c.id_categoria = p.id_categoria
              WHERE p.id_producto = :id'
        );
        $sentencia->execute(['id' => $id]);
        $fila = $sentencia->fetch();

        return $fila === false ? null : $this->mapear($fila);
    }

    public function existeSku(string $sku, ?int $exceptoId = null): bool
    {
        $sql = 'SELECT 1 FROM producto WHERE sku = :sku';
        $parametros = ['sku' => $sku];
        if ($exceptoId !== null) {
            $sql .= ' AND id_producto <> :id';
            $parametros['id'] = $exceptoId;
        }

        $sentencia = $this->bd->prepare($sql . ' LIMIT 1');
        $sentencia->execute($parametros);

        return $sentencia->fetchColumn() !== false;
    }

    public function existeCategoria(int $idCategoria): bool
    {
        $sentencia = $this->bd->prepare('SELECT 1 FROM categoria WHERE id_categoria = :id LIMIT 1');
        $sentencia->execute(['id' => $idCategoria]);

        return $sentencia->fetchColumn() !== false;
    }

    /** @param array<string,mixed> $datos */
    public function crear(array $datos): int
    {
        $sentencia = $this->bd->prepare(
            'INSERT INTO producto (id_categoria, sku, nombre, descripcion, unidad_medida,
                                   stock_actual, punto_reorden, precio_compra, precio_venta, activo)
             VALUES (:categoria, :sku, :nombre, :descripcion, :unidad,
                     :stock, :reorden, :compra, :venta, :activo)'
        );
        $sentencia->execute([
            'categoria' => $datos['idCategoria'],
            'sku' => $datos['sku'],
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'],
            'unidad' => $datos['unidadMedida'],
            'stock' => $datos['stockInicial'],
            'reorden' => $datos['puntoReorden'],
            'compra' => $datos['precioCompra'],
            'venta' => $datos['precioVenta'],
            'activo' => $datos['activo'] ? 1 : 0,
        ]);

        return (int) $this->bd->lastInsertId();
    }

    /**
     * No actualiza stock_actual: el stock solo cambia mediante movimientos.
     *
     * @param array<string,mixed> $datos
     */
    public function actualizar(int $id, array $datos): void
    {
        $sentencia = $this->bd->prepare(
            'UPDATE producto
                SET id_categoria = :categoria, sku = :sku, nombre = :nombre,
                    descripcion = :descripcion, unidad_medida = :unidad,
                    punto_reorden = :reorden, precio_compra = :compra,
                    precio_venta = :venta, activo = :activo
              WHERE id_producto = :id'
        );
        $sentencia->execute([
            'id' => $id,
            'categoria' => $datos['idCategoria'],
            'sku' => $datos['sku'],
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'],
            'unidad' => $datos['unidadMedida'],
            'reorden' => $datos['puntoReorden'],
            'compra' => $datos['precioCompra'],
            'venta' => $datos['precioVenta'],
            'activo' => $datos['activo'] ? 1 : 0,
        ]);
    }

    public function totalMovimientos(int $id): int
    {
        $sentencia = $this->bd->prepare('SELECT COUNT(*) FROM movimiento_stock WHERE id_producto = :id');
        $sentencia->execute(['id' => $id]);

        return (int) $sentencia->fetchColumn();
    }

    public function eliminar(int $id): void
    {
        $this->bd->prepare('DELETE FROM producto WHERE id_producto = :id')->execute(['id' => $id]);
    }

    public function desactivar(int $id): void
    {
        $this->bd->prepare('UPDATE producto SET activo = 0 WHERE id_producto = :id')->execute(['id' => $id]);
    }

    /** @param array<string,mixed> $fila */
    private function mapear(array $fila): array
    {
        $stock = (float) $fila['stock_actual'];
        $reorden = (float) $fila['punto_reorden'];

        return [
            'id' => (int) $fila['id_producto'],
            'idCategoria' => (int) $fila['id_categoria'],
            'categoria' => (string) $fila['categoria'],
            'sku' => (string) $fila['sku'],
            'nombre' => (string) $fila['nombre'],
            'descripcion' => $fila['descripcion'] === null ? null : (string) $fila['descripcion'],
            'unidadMedida' => (string) $fila['unidad_medida'],
            'stockActual' => $stock,
            'puntoReorden' => $reorden,
            'precioCompra' => (float) $fila['precio_compra'],
            'precioVenta' => (float) $fila['precio_venta'],
            'activo' => (bool) $fila['activo'],
            'requiereReposicion' => $reorden > 0 && $stock <= $reorden,
            'creadoEn' => (string) $fila['creado_en'],
            'actualizadoEn' => (string) $fila['actualizado_en'],
        ];
    }
}
