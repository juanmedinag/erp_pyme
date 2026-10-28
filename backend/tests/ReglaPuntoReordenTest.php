<?php

declare(strict_types=1);

namespace ErpPyme\Tests;

use ErpPyme\Modules\Movimientos\ReglaPuntoReorden;
use PHPUnit\Framework\TestCase;

final class ReglaPuntoReordenTest extends TestCase
{
    public function testAlertaCuandoElStockQuedaBajoElUmbral(): void
    {
        // 3 <= 5, faltan 2
        $resultado = ReglaPuntoReorden::evaluar('Disfraz de dragón', 'DIS-001', 3.0, 5.0);

        self::assertSame('warning', $resultado['estado']);
        self::assertSame(2.0, $resultado['faltante']);
        self::assertStringContainsString('ALERTA DE REPOSICIÓN', $resultado['mensaje']);
        self::assertStringContainsString('Disfraz de dragón', $resultado['mensaje']);
    }

    public function testAlertaTambienEnElBordeExacto(): void
    {
        // RF03 usa <=, así que el valor igual al umbral también alerta.
        $resultado = ReglaPuntoReorden::evaluar('Capa de vampiro', 'DIS-002', 5.0, 5.0);

        self::assertSame('warning', $resultado['estado']);
        self::assertSame(0.0, $resultado['faltante']);
    }

    public function testSinAlertaSobreElUmbral(): void
    {
        $resultado = ReglaPuntoReorden::evaluar('Sombrero de bruja', 'DIS-003', 12.0, 5.0);

        self::assertSame('ok', $resultado['estado']);
        self::assertSame(0.0, $resultado['faltante']);
        self::assertSame('Stock sobre el punto de reorden.', $resultado['mensaje']);
    }

    public function testUmbralEnCeroNuncaAlerta(): void
    {
        self::assertSame('ok', ReglaPuntoReorden::evaluar('Antifaz suelto', 'DIS-004', 0.0, 0.0)['estado']);
    }

    public function testStockAgotadoConUmbralDefinidoAlerta(): void
    {
        $resultado = ReglaPuntoReorden::evaluar('Peluca rizada', 'DIS-005', 0.0, 4.0);

        self::assertSame('warning', $resultado['estado']);
        self::assertSame(4.0, $resultado['faltante']);
    }

    public function testEntradaSumaAlStock(): void
    {
        self::assertSame(35.0, ReglaPuntoReorden::stockPosterior('ENTRADA', 20.0, 15.0));
    }

    public function testSalidaRestaDelStock(): void
    {
        self::assertSame(5.0, ReglaPuntoReorden::stockPosterior('SALIDA', 20.0, 15.0));
    }

    public function testDevolucionDevuelveLaUnidadAlStock(): void
    {
        self::assertSame(10.0, ReglaPuntoReorden::stockPosterior('DEVOLUCION', 8.0, 2.0));
    }

    public function testSalidaMayorQueElStockQuedaNegativaParaQueElServicioLaRechace(): void
    {
        // El rechazo lo hace ServicioMovimientos, la regla solo calcula.
        self::assertSame(-3.0, ReglaPuntoReorden::stockPosterior('SALIDA', 5.0, 8.0));
    }

    public function testElStockConservaLasTresCifrasDeLaColumna(): void
    {
        // 0.1 + 0.2 = 0.30000000000000004 sin redondear
        self::assertSame(0.3, ReglaPuntoReorden::stockPosterior('ENTRADA', 0.1, 0.2));
    }

    public function testLaCifraSeMuestraEnFormatoChilenoSinCerosSobrantes(): void
    {
        self::assertSame('1.250', ReglaPuntoReorden::cifra(1250.0));
        self::assertSame('7,5', ReglaPuntoReorden::cifra(7.5));
        self::assertSame('0', ReglaPuntoReorden::cifra(0.0));
    }
}
