<?php

declare(strict_types=1);

namespace ErpPyme\Modules\Movimientos;

/**
 * Cálculo del stock resultante y regla del punto de reorden (RF02, RF03).
 * No depende de la base de datos para poder probarla con PHPUnit.
 */
final class ReglaPuntoReorden
{
    /**
     * @return array{estado:string,mensaje:string,stockActual:float,puntoReorden:float,faltante:float}
     */
    public static function evaluar(
        string $nombreProducto,
        string $sku,
        float $stockPosterior,
        float $puntoReorden
    ): array {
        // punto_reorden = 0 significa que el producto no tiene alerta.
        $alerta = $puntoReorden > 0 && $stockPosterior <= $puntoReorden;

        if (!$alerta) {
            return [
                'estado' => 'ok',
                'mensaje' => 'Stock sobre el punto de reorden.',
                'stockActual' => $stockPosterior,
                'puntoReorden' => $puntoReorden,
                'faltante' => 0.0,
            ];
        }

        return [
            'estado' => 'warning',
            'mensaje' => sprintf('ALERTA DE REPOSICIÓN: %s (%s) alcanzó el punto de reorden.', $nombreProducto, $sku),
            'stockActual' => $stockPosterior,
            'puntoReorden' => $puntoReorden,
            'faltante' => round($puntoReorden - $stockPosterior, 3),
        ];
    }

    /**
     * ENTRADA y DEVOLUCION suman, SALIDA resta.
     */
    public static function stockPosterior(string $tipo, float $stockAnterior, float $cantidad): float
    {
        return round(
            $tipo === 'SALIDA' ? $stockAnterior - $cantidad : $stockAnterior + $cantidad,
            3
        );
    }

    public static function cifra(float $valor): string
    {
        return rtrim(rtrim(number_format($valor, 3, ',', '.'), '0'), ',');
    }
}
