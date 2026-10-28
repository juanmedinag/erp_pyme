<?php

declare(strict_types=1);

namespace ErpPyme\Tests;

use ErpPyme\Core\Jwt;
use PHPUnit\Framework\TestCase;

final class JwtTest extends TestCase
{
    protected function setUp(): void
    {
        putenv('ERP_JWT_SECRET=clave-de-prueba-suficientemente-larga');
    }

    protected function tearDown(): void
    {
        putenv('ERP_JWT_SECRET');
    }

    public function testUnTokenEmitidoSeVerificaYConservaSusDatos(): void
    {
        $token = Jwt::emitir(['sub' => 7, 'rol' => 'ADMINISTRADOR', 'tipo' => 'acceso'], 60);
        $datos = Jwt::verificar($token);

        self::assertNotNull($datos);
        self::assertSame(7, $datos['sub']);
        self::assertSame('ADMINISTRADOR', $datos['rol']);
    }

    public function testUnTokenVencidoSeRechaza(): void
    {
        self::assertNull(Jwt::verificar(Jwt::emitir(['sub' => 1, 'tipo' => 'acceso'], -10)));
    }

    public function testUnTokenConLaCargaAlteradaSeRechaza(): void
    {
        $token = Jwt::emitir(['sub' => 7, 'rol' => 'OPERADOR', 'tipo' => 'acceso'], 60);
        [$cabecera, , $firma] = explode('.', $token);

        $cuerpoFalso = rtrim(strtr(base64_encode(json_encode([
            'sub' => 7,
            'rol' => 'ADMINISTRADOR',
            'tipo' => 'acceso',
            'exp' => time() + 60,
        ])), '+/', '-_'), '=');

        self::assertNull(Jwt::verificar("{$cabecera}.{$cuerpoFalso}.{$firma}"));
    }

    public function testUnTokenFirmadoConOtraClaveSeRechaza(): void
    {
        $token = Jwt::emitir(['sub' => 7, 'tipo' => 'acceso'], 60);

        putenv('ERP_JWT_SECRET=otra-clave-distinta-de-la-anterior');

        self::assertNull(Jwt::verificar($token));
    }

    public function testUnTokenSinFirmaConAlgNoneSeRechaza(): void
    {
        $codificar = static fn (array $valor): string => rtrim(
            strtr(base64_encode(json_encode($valor)), '+/', '-_'),
            '='
        );

        $token = $codificar(['alg' => 'none', 'typ' => 'JWT'])
            . '.' . $codificar(['sub' => 1, 'tipo' => 'acceso', 'exp' => time() + 60])
            . '.';

        self::assertNull(Jwt::verificar($token));
    }

    public function testUnaCadenaCualquieraNoEsUnToken(): void
    {
        self::assertNull(Jwt::verificar('esto-no-es-un-jwt'));
        self::assertNull(Jwt::verificar(''));
    }
}
