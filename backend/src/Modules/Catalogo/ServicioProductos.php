<?php

declare(strict_types=1);

namespace ErpPyme\Modules\Catalogo;

use ErpPyme\Core\Database;
use ErpPyme\Core\ErrorValidacion;
use ErpPyme\Core\Validador;
use ErpPyme\Modules\Movimientos\ServicioMovimientos;
use PDO;

/**
 * Productos (RF01).
 */
final class ServicioProductos
{
    private PDO $bd;
    private RepositorioProductos $repositorio;

    public function __construct(?PDO $conexion = null, ?RepositorioProductos $repositorio = null)
    {
        $this->bd = $conexion ?? Database::conexion();
        $this->repositorio = $repositorio ?? new RepositorioProductos($this->bd);
    }

    /** @return array<string,mixed> */
    public function listar(
        string $texto,
        ?int $idCategoria,
        bool $soloActivos,
        bool $soloBajoReorden,
        int $pagina,
        int $porPagina
    ): array {
        $resultado = $this->repositorio->listar(
            $texto,
            $idCategoria,
            $soloActivos,
            $soloBajoReorden,
            $pagina,
            $porPagina
        );

        return [
            'contenido' => $resultado['filas'],
            'totalElementos' => $resultado['total'],
            'totalPaginas' => (int) ceil($resultado['total'] / max(1, $porPagina)),
            'pagina' => $pagina,
            'porPagina' => $porPagina,
        ];
    }

    /** @return array<string,mixed> */
    public function obtener(int $id): array
    {
        $producto = $this->repositorio->porId($id);
        if ($producto === null) {
            throw new ErrorValidacion('El producto no existe.', [], 'NO_ENCONTRADO');
        }

        return $producto;
    }

    /**
     * Crea el producto con stock 0 y registra el stock inicial como ENTRADA,
     * todo en la misma transacción.
     *
     * @param array<string,mixed> $cuerpo
     */
    public function crear(array $cuerpo, ?int $idUsuario): array
    {
        $datos = $this->validar($cuerpo);
        $this->verificarCategoria($datos['idCategoria']);

        if ($this->repositorio->existeSku($datos['sku'])) {
            throw ErrorValidacion::campo('sku', 'Ya existe un producto con ese SKU.');
        }

        $stockInicial = (float) $datos['stockInicial'];

        $this->bd->beginTransaction();
        try {
            $id = $this->repositorio->crear(array_merge($datos, ['stockInicial' => 0.0]));

            if ($stockInicial > 0) {
                (new ServicioMovimientos($this->bd))->registrar([
                    'idProducto' => $id,
                    'tipo' => 'ENTRADA',
                    'cantidad' => $stockInicial,
                    'motivo' => 'Carga inicial del catálogo',
                    'precioUnitario' => $datos['precioCompra'] > 0 ? $datos['precioCompra'] : null,
                ], $idUsuario);
            }

            $this->bd->commit();
        } catch (\Throwable $e) {
            if ($this->bd->inTransaction()) {
                $this->bd->rollBack();
            }

            throw $e;
        }

        return $this->obtener($id);
    }

    /** @param array<string,mixed> $cuerpo */
    public function actualizar(int $id, array $cuerpo): array
    {
        $this->obtener($id);
        $datos = $this->validar($cuerpo, false);
        $this->verificarCategoria($datos['idCategoria']);

        if ($this->repositorio->existeSku($datos['sku'], $id)) {
            throw ErrorValidacion::campo('sku', 'Ya existe otro producto con ese SKU.');
        }

        $this->repositorio->actualizar($id, $datos);

        return $this->obtener($id);
    }

    /**
     * Si el producto tiene movimientos solo se desactiva, para no perder
     * el historial.
     */
    public function eliminar(int $id): array
    {
        $producto = $this->obtener($id);

        if ($this->repositorio->totalMovimientos($id) > 0) {
            $this->repositorio->desactivar($id);

            return [
                'accion' => 'DESACTIVADO',
                'mensaje' => 'Producto desactivado: tiene movimientos registrados.',
                'producto' => $this->obtener($id),
            ];
        }

        $this->repositorio->eliminar($id);

        return [
            'accion' => 'ELIMINADO',
            'mensaje' => sprintf('Producto "%s" eliminado.', $producto['nombre']),
            'producto' => null,
        ];
    }

    private function verificarCategoria(int $idCategoria): void
    {
        if (!$this->repositorio->existeCategoria($idCategoria)) {
            throw ErrorValidacion::campo('idCategoria', 'La categoría seleccionada no existe.');
        }
    }

    /** @param array<string,mixed> $cuerpo */
    private function validar(array $cuerpo, bool $conStockInicial = true): array
    {
        $validador = (new Validador($cuerpo))
            ->enteroPositivo('idCategoria', 'La categoría')
            ->textoObligatorio('sku', 50, 'El SKU')
            ->textoObligatorio('nombre', 200, 'El nombre')
            ->textoOpcional('descripcion', 600, 'La descripción')
            ->textoObligatorio('unidadMedida', 20, 'La unidad de medida')
            ->decimalNoNegativo('puntoReorden', 'El punto de reorden')
            ->decimalNoNegativo('precioCompra', 'El precio de compra', 2)
            ->decimalNoNegativo('precioVenta', 'El precio de venta', 2)
            ->booleano('activo', true);

        if ($conStockInicial) {
            $validador->decimalNoNegativo('stockInicial', 'El stock inicial');
        }

        $datos = $validador->validar();
        $datos['sku'] = mb_strtoupper($datos['sku']);
        $datos['unidadMedida'] = mb_strtoupper($datos['unidadMedida']);
        $datos['stockInicial'] ??= 0.0;

        return $datos;
    }
}
