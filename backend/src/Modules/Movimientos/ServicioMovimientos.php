<?php

declare(strict_types=1);

namespace ErpPyme\Modules\Movimientos;

use ErpPyme\Core\Database;
use ErpPyme\Core\ErrorValidacion;
use ErpPyme\Core\Sesion;
use ErpPyme\Core\Validador;
use PDO;

/**
 * Registro de movimientos de stock (RF02) y alerta de reposición (RF03).
 */
final class ServicioMovimientos
{
    public const TIPOS = ['ENTRADA', 'SALIDA', 'DEVOLUCION', 'AJUSTE'];

    private PDO $bd;
    private RepositorioMovimientos $repositorio;

    public function __construct(?PDO $conexion = null, ?RepositorioMovimientos $repositorio = null)
    {
        $this->bd = $conexion ?? Database::conexion();
        $this->repositorio = $repositorio ?? new RepositorioMovimientos($this->bd);
    }

    /**
     * Registra el movimiento y devuelve también el resultado de la
     * validación del punto de reorden.
     *
     * @param array<string,mixed> $cuerpo
     * @return array<string,mixed>
     */
    public function registrar(array $cuerpo, ?int $idUsuario): array
    {
        $validador = (new Validador($cuerpo))
            ->enteroPositivo('idProducto', 'El producto')
            ->opcion('tipo', self::TIPOS, 'El tipo de movimiento')
            ->textoOpcional('motivo', 300, 'El motivo')
            ->textoOpcional('referencia', 80, 'La referencia');
        $ajuste = is_string($cuerpo['tipo'] ?? null) && strtoupper(trim($cuerpo['tipo'])) === 'AJUSTE';
        if ($ajuste) {
            $validador->decimalNoNegativo('stockContado', 'El stock contado')
                ->decimalNoNegativo('stockEsperado', 'El stock de referencia');
        } else {
            $validador->decimalMayorQueCero('cantidad', 'La cantidad');
        }
        $datos = $validador->validar();

        $precioUnitario = null;
        if (isset($cuerpo['precioUnitario']) && $cuerpo['precioUnitario'] !== '' && $cuerpo['precioUnitario'] !== null) {
            $precioUnitario = (new Validador($cuerpo))
                ->decimalNoNegativo('precioUnitario', 'El precio unitario', 2)
                ->validar()['precioUnitario'];
        }

        if ($datos['tipo'] === 'SALIDA' && ($datos['motivo'] ?? null) === null) {
            throw ErrorValidacion::campo('motivo', 'Una salida debe indicar su motivo.');
        }
        if ($ajuste && ($datos['motivo'] ?? null) === null) {
            throw ErrorValidacion::campo('motivo', 'Un ajuste debe indicar el motivo del conteo.');
        }
        if ($ajuste && ($datos['referencia'] ?? null) === null) {
            throw ErrorValidacion::campo('referencia', 'Un ajuste debe indicar la referencia del conteo.');
        }

        $transaccionPropia = !$this->bd->inTransaction();
        if ($transaccionPropia) {
            $this->bd->beginTransaction();
        }

        try {
            $resultado = $this->aplicar($datos, $precioUnitario, $idUsuario);

            if ($transaccionPropia) {
                $this->bd->commit();
            }

            return $resultado;
        } catch (\Throwable $e) {
            if ($transaccionPropia && $this->bd->inTransaction()) {
                $this->bd->rollBack();
            }

            throw $e;
        }
    }

    /**
     * @param array<string,mixed> $datos
     * @return array<string,mixed>
     */
    private function aplicar(array $datos, ?float $precioUnitario, ?int $idUsuario): array
    {
        $producto = $this->repositorio->bloquearProducto((int) $datos['idProducto']);
        if ($producto === null) {
            throw ErrorValidacion::campo('idProducto', 'El producto no existe.');
        }
        if ((int) $producto['activo'] !== 1) {
            throw ErrorValidacion::campo('idProducto', 'El producto está inactivo y no admite movimientos.');
        }

        $stockAnterior = (float) $producto['stock_actual'];
        $tipo = (string) $datos['tipo'];
        if ($tipo === 'AJUSTE') {
            if ($stockAnterior !== (float) $datos['stockEsperado']) {
                throw ErrorValidacion::campo('stockContado', 'El saldo cambió. Actualice la ficha y verifique el conteo.');
            }
            $stockPosterior = (float) $datos['stockContado'];
            $cantidad = round(abs($stockPosterior - $stockAnterior), 3);
            if ($cantidad === 0.0) {
                throw ErrorValidacion::campo('stockContado', 'El conteo coincide con el saldo. No se requiere ajuste.');
            }
            $precioUnitario = null;
        } else {
            $cantidad = (float) $datos['cantidad'];
            $stockPosterior = ReglaPuntoReorden::stockPosterior($tipo, $stockAnterior, $cantidad);
        }

        if ($stockPosterior < 0) {
            throw ErrorValidacion::campo(
                'cantidad',
                sprintf(
                    'No hay stock suficiente: disponible %s, solicitado %s.',
                    ReglaPuntoReorden::cifra($stockAnterior),
                    ReglaPuntoReorden::cifra($cantidad)
                )
            );
        }

        $idMovimiento = $this->repositorio->insertar([
            'idProducto' => (int) $datos['idProducto'],
            'idUsuario' => $idUsuario,
            'tipo' => $tipo,
            'cantidad' => $cantidad,
            'stockAnterior' => $stockAnterior,
            'stockPosterior' => $stockPosterior,
            'precioUnitario' => $precioUnitario,
            'motivo' => $datos['motivo'] ?? null,
            'referencia' => $datos['referencia'] ?? null,
        ]);

        $this->repositorio->aplicarStock((int) $datos['idProducto'], $stockPosterior);

        return [
            'movimiento' => $this->repositorio->porId($idMovimiento),
            'reposicion' => $this->validarPuntoReorden(
                (string) $producto['nombre'],
                (string) $producto['sku'],
                $stockPosterior,
                (float) $producto['punto_reorden']
            ),
        ];
    }

    /**
     * Validación del punto de reorden (Anexo C). Si hay alerta se deja en el log.
     *
     * @return array<string,mixed>
     */
    public function validarPuntoReorden(
        string $nombreProducto,
        string $sku,
        float $stockPosterior,
        float $puntoReorden
    ): array {
        $veredicto = ReglaPuntoReorden::evaluar($nombreProducto, $sku, $stockPosterior, $puntoReorden);

        if ($veredicto['estado'] === 'warning') {
            Sesion::registrar($veredicto['mensaje']);
        }

        return $veredicto;
    }

    /** @return array<string,mixed> */
    public function listar(
        ?int $idProducto,
        string $tipo,
        string $desde,
        string $hasta,
        string $texto,
        int $pagina,
        int $porPagina
    ): array {
        $tipoNormalizado = strtoupper(trim($tipo));
        if (!in_array($tipoNormalizado, self::TIPOS, true)) {
            $tipoNormalizado = '';
        }

        $resultado = $this->repositorio->listar(
            $idProducto,
            $tipoNormalizado,
            $this->fecha($desde),
            $this->fecha($hasta),
            $texto,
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

    /** Solo acepta AAAA-MM-DD. */
    private function fecha(string $valor): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) === 1 ? $valor : '';
    }

    /** @return array<string,mixed> */
    public function obtener(int $id): array
    {
        $movimiento = $this->repositorio->porId($id);
        if ($movimiento === null) {
            throw new ErrorValidacion('El movimiento no existe.', [], 'NO_ENCONTRADO');
        }

        return $movimiento;
    }
}
