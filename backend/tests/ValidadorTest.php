<?php

declare(strict_types=1);

namespace ErpPyme\Tests;

use ErpPyme\Core\ErrorValidacion;
use ErpPyme\Core\Validador;
use PHPUnit\Framework\TestCase;

final class ValidadorTest extends TestCase
{
    public function testAceptaUnProductoBienFormado(): void
    {
        $datos = (new Validador([
            'idCategoria' => '3',
            'nombre' => '  Disfraz de dragón  ',
            'puntoReorden' => '5',
            'activo' => 'true',
        ]))
            ->enteroPositivo('idCategoria', 'La categoría')
            ->textoObligatorio('nombre', 200, 'El nombre')
            ->decimalNoNegativo('puntoReorden', 'El punto de reorden')
            ->booleano('activo')
            ->validar();

        self::assertSame(3, $datos['idCategoria']);
        self::assertSame('Disfraz de dragón', $datos['nombre'], 'los espacios de los extremos se recortan');
        self::assertSame(5.0, $datos['puntoReorden']);
        self::assertTrue($datos['activo']);
    }

    public function testRechazaCantidadNegativaEnUnMovimiento(): void
    {
        $this->expectException(ErrorValidacion::class);

        (new Validador(['cantidad' => -4]))
            ->decimalMayorQueCero('cantidad', 'La cantidad')
            ->validar();
    }

    public function testRechazaCantidadCero(): void
    {
        $this->expectException(ErrorValidacion::class);

        (new Validador(['cantidad' => 0]))
            ->decimalMayorQueCero('cantidad', 'La cantidad')
            ->validar();
    }

    public function testRechazaUnTipoDeMovimientoInventado(): void
    {
        $this->expectException(ErrorValidacion::class);

        (new Validador(['tipo' => 'TRASPASO']))
            ->opcion('tipo', ['ENTRADA', 'SALIDA', 'DEVOLUCION'], 'El tipo')
            ->validar();
    }

    public function testNormalizaElTipoAMayusculas(): void
    {
        $datos = (new Validador(['tipo' => 'devolucion']))
            ->opcion('tipo', ['ENTRADA', 'SALIDA', 'DEVOLUCION'], 'El tipo')
            ->validar();

        self::assertSame('DEVOLUCION', $datos['tipo']);
    }

    public function testReuneTodosLosErroresEnUnSoloIntento(): void
    {
        try {
            (new Validador(['nombre' => '', 'idCategoria' => 'x', 'precio' => 'abc']))
                ->textoObligatorio('nombre', 200, 'El nombre')
                ->enteroPositivo('idCategoria', 'La categoría')
                ->decimalNoNegativo('precio', 'El precio', 2)
                ->validar();

            self::fail('Se esperaba un ErrorValidacion.');
        } catch (ErrorValidacion $e) {
            self::assertCount(3, $e->campos());
            self::assertArrayHasKey('nombre', $e->campos());
            self::assertArrayHasKey('idCategoria', $e->campos());
            self::assertArrayHasKey('precio', $e->campos());
        }
    }

    public function testElTextoOpcionalVacioLlegaComoNuloYNoComoCadena(): void
    {
        $datos = (new Validador(['descripcion' => '   ']))
            ->textoOpcional('descripcion', 400, 'La descripción')
            ->validar();

        self::assertNull($datos['descripcion']);
    }

    public function testRechazaUnTextoQueExcedeElLargoDeLaColumna(): void
    {
        $this->expectException(ErrorValidacion::class);

        (new Validador(['nombre' => str_repeat('a', 201)]))
            ->textoObligatorio('nombre', 200, 'El nombre')
            ->validar();
    }

    public function testRechazaUnCorreoMalFormado(): void
    {
        $this->expectException(ErrorValidacion::class);

        (new Validador(['email' => 'no-es-un-correo']))
            ->correo('email', 'El correo')
            ->validar();
    }

    public function testElCorreoSeGuardaEnMinusculas(): void
    {
        $datos = (new Validador(['email' => 'Admin@ERPPyme.CL']))
            ->correo('email', 'El correo')
            ->validar();

        self::assertSame('admin@erppyme.cl', $datos['email']);
    }
}
