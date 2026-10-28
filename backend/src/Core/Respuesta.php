<?php

declare(strict_types=1);

namespace ErpPyme\Core;

/**
 * Respuestas JSON de la API. Los errores llevan `codigo`, `mensaje` y,
 * si corresponde, `campos`.
 */
final class Respuesta
{
    public static function json(mixed $carga, int $estado = 200): void
    {
        http_response_code($estado);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($carga, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function sinContenido(): void
    {
        http_response_code(204);
    }

    /** @param array<string,string> $campos */
    public static function error(int $estado, string $codigo, string $mensaje, array $campos = []): void
    {
        $carga = ['codigo' => $codigo, 'mensaje' => $mensaje];
        if ($campos !== []) {
            $carga['campos'] = $campos;
        }

        self::json($carga, $estado);
    }

    public static function noAutenticado(string $mensaje = 'Debes iniciar sesión.'): void
    {
        self::error(401, 'NO_AUTENTICADO', $mensaje);
    }

    public static function prohibido(string $mensaje = 'No tienes permiso para esta operación.'): void
    {
        self::error(403, 'PROHIBIDO', $mensaje);
    }

    public static function noEncontrado(string $mensaje = 'No encontramos lo que buscas.'): void
    {
        self::error(404, 'NO_ENCONTRADO', $mensaje);
    }
}
