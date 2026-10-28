<?php

declare(strict_types=1);

namespace ErpPyme\Modules\Auth;

use ErpPyme\Core\Config;
use ErpPyme\Core\ErrorValidacion;
use ErpPyme\Core\Jwt;
use ErpPyme\Core\Sesion;

/**
 * Login y renovación de sesión. El token de acceso va en la cabecera
 * Authorization y el de renovación en una cookie HttpOnly.
 */
final class ServicioAuth
{
    private const VIGENCIA_ACCESO = 1800;      // 30 min
    private const VIGENCIA_RENOVACION = 28800; // 8 h

    public function __construct(private readonly RepositorioUsuarios $usuarios = new RepositorioUsuarios())
    {
    }

    /**
     * @return array<string,mixed>
     * @throws ErrorValidacion
     */
    public function ingresar(string $email, string $password): array
    {
        $usuario = $this->usuarios->porEmail($email);

        // Mismo mensaje si el correo no existe o la clave es incorrecta.
        $credencialInvalida = new ErrorValidacion(
            'Correo o contraseña incorrectos.',
            [],
            'CREDENCIAL_INVALIDA'
        );

        if ($usuario === null) {
            // Se calcula un hash igual para que el tiempo de respuesta no
            // revele si el correo existe.
            password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
            Sesion::registrar('ingreso fallido para un correo no registrado');

            throw $credencialInvalida;
        }

        if (!password_verify($password, (string) $usuario['password_hash'])) {
            Sesion::registrar("ingreso fallido para el usuario {$usuario['id_usuario']}");

            throw $credencialInvalida;
        }

        if ((int) $usuario['activo'] !== 1) {
            Sesion::registrar("ingreso rechazado: usuario {$usuario['id_usuario']} desactivado");

            throw new ErrorValidacion('Tu cuenta está desactivada.', [], 'CUENTA_DESACTIVADA');
        }

        $this->usuarios->registrarIngreso((int) $usuario['id_usuario']);
        Sesion::registrar("ingreso correcto del usuario {$usuario['id_usuario']}");

        return $this->emitirSesion($usuario);
    }

    /**
     * @return array<string,mixed>
     * @throws ErrorValidacion
     */
    public function renovar(?string $tokenRenovacion): array
    {
        $expirada = new ErrorValidacion('Tu sesión expiró. Vuelve a ingresar.', [], 'SESION_EXPIRADA');

        if ($tokenRenovacion === null || $tokenRenovacion === '') {
            throw $expirada;
        }

        $datos = Jwt::verificar($tokenRenovacion);
        if ($datos === null || ($datos['tipo'] ?? '') !== 'renovacion') {
            throw $expirada;
        }

        $usuario = $this->usuarios->porId((int) ($datos['sub'] ?? 0));
        if ($usuario === null || (int) $usuario['activo'] !== 1) {
            throw $expirada;
        }

        return $this->emitirSesion($usuario);
    }

    /** @param array<string,mixed> $usuario */
    private function emitirSesion(array $usuario): array
    {
        $id = (int) $usuario['id_usuario'];
        $identidad = [
            'sub' => $id,
            'email' => (string) $usuario['email'],
            'nombre' => (string) $usuario['nombre'],
            'rol' => (string) $usuario['rol'],
        ];

        $this->guardarCookieRenovacion(
            Jwt::emitir($identidad + ['tipo' => 'renovacion'], self::VIGENCIA_RENOVACION)
        );

        return [
            'accessToken' => Jwt::emitir($identidad + ['tipo' => 'acceso'], self::VIGENCIA_ACCESO),
            'usuarioId' => $id,
            'email' => $identidad['email'],
            'nombre' => $identidad['nombre'],
            'rol' => $identidad['rol'],
        ];
    }

    public function cerrar(): void
    {
        $this->guardarCookieRenovacion('', -3600);
    }

    private function guardarCookieRenovacion(string $valor, ?int $vigencia = null): void
    {
        if (headers_sent()) {
            return;
        }

        $segura = Config::booleano('ERP_COOKIE_SEGURA', false);

        setcookie(Sesion::COOKIE_RENOVACION, $valor, [
            'expires' => time() + ($vigencia ?? self::VIGENCIA_RENOVACION),
            'path' => '/api/auth',
            'httponly' => true,
            // SameSite=None requiere HTTPS; en local (http) se usa Lax.
            'samesite' => $segura ? 'None' : 'Lax',
            'secure' => $segura,
        ]);
    }
}
