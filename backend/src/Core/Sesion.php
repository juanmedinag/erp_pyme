<?php

declare(strict_types=1);

namespace ErpPyme\Core;

/**
 * Usuario autenticado de la petición actual, obtenido desde el token Bearer.
 */
final class Sesion
{
    private static ?array $usuario = null;
    private static bool $resuelta = false;

    public const COOKIE_RENOVACION = 'erp_pyme_refresh';

    /** @return array<string,mixed>|null */
    public static function usuario(): ?array
    {
        if (self::$resuelta) {
            return self::$usuario;
        }

        self::$resuelta = true;
        $token = self::tokenDeCabecera();
        if ($token === null) {
            return self::$usuario = null;
        }

        $datos = Jwt::verificar($token);
        // El token de renovación no sirve para autorizar operaciones.
        if ($datos === null || ($datos['tipo'] ?? '') !== 'acceso') {
            return self::$usuario = null;
        }

        return self::$usuario = [
            'id' => (int) ($datos['sub'] ?? 0),
            'email' => (string) ($datos['email'] ?? ''),
            'nombre' => (string) ($datos['nombre'] ?? ''),
            'rol' => (string) ($datos['rol'] ?? 'OPERADOR'),
        ];
    }

    public static function exigirAutenticacion(): array
    {
        $usuario = self::usuario();
        if ($usuario === null || $usuario['id'] <= 0) {
            self::registrar('acceso denegado: sin credencial válida');
            Respuesta::noAutenticado();
            exit;
        }

        return $usuario;
    }

    public static function exigirAdministrador(): array
    {
        $usuario = self::exigirAutenticacion();
        if ($usuario['rol'] !== 'ADMINISTRADOR') {
            self::registrar("acceso denegado: rol {$usuario['rol']} sin privilegio de administración");
            Respuesta::prohibido();
            exit;
        }

        return $usuario;
    }

    public static function idUsuario(): ?int
    {
        $usuario = self::usuario();

        return $usuario === null ? null : $usuario['id'];
    }

    /** Escribe un evento de seguridad en el log. */
    public static function registrar(string $evento): void
    {
        error_log(sprintf(
            '[seguridad] %s - %s %s - ip %s',
            $evento,
            $_SERVER['REQUEST_METHOD'] ?? '-',
            $_SERVER['REQUEST_URI'] ?? '-',
            $_SERVER['REMOTE_ADDR'] ?? '-'
        ));
    }

    private static function tokenDeCabecera(): ?string
    {
        $cabecera = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? '';

        if ($cabecera === '' && function_exists('apache_request_headers')) {
            $cabeceras = array_change_key_case(apache_request_headers(), CASE_LOWER);
            $cabecera = $cabeceras['authorization'] ?? '';
        }

        if (!is_string($cabecera) || !preg_match('/^Bearer\s+(\S+)$/i', $cabecera, $coincidencia)) {
            return null;
        }

        return $coincidencia[1];
    }

    /** Para pruebas. */
    public static function reiniciar(): void
    {
        self::$usuario = null;
        self::$resuelta = false;
    }
}
