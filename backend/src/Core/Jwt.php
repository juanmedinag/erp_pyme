<?php

declare(strict_types=1);

namespace ErpPyme\Core;

/**
 * Emisión y verificación de JWT con HS256.
 */
final class Jwt
{
    /** @param array<string,mixed> $datos */
    public static function emitir(array $datos, int $segundosVigencia): string
    {
        $ahora = time();
        $carga = $datos + [
            'iat' => $ahora,
            'exp' => $ahora + $segundosVigencia,
        ];

        $cabecera = self::base64Url(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $cuerpo = self::base64Url(json_encode($carga, JSON_THROW_ON_ERROR));
        $firma = self::firmar("{$cabecera}.{$cuerpo}");

        return "{$cabecera}.{$cuerpo}.{$firma}";
    }

    /** @return array<string,mixed>|null null si es inválido o expiró */
    public static function verificar(string $token): ?array
    {
        $partes = explode('.', $token);
        if (count($partes) !== 3) {
            return null;
        }

        [$cabecera, $cuerpo, $firma] = $partes;

        if (!hash_equals(self::firmar("{$cabecera}.{$cuerpo}"), $firma)) {
            return null;
        }

        $json = self::desdeBase64Url($cuerpo);
        if ($json === null) {
            return null;
        }

        $datos = json_decode($json, true);
        if (!is_array($datos)) {
            return null;
        }

        // Solo se acepta HS256 (evita tokens con "alg": "none").
        $alg = json_decode(self::desdeBase64Url($cabecera) ?? '{}', true)['alg'] ?? '';
        if ($alg !== 'HS256') {
            return null;
        }

        if (!isset($datos['exp']) || !is_int($datos['exp']) || $datos['exp'] < time()) {
            return null;
        }

        return $datos;
    }

    private static function firmar(string $mensaje): string
    {
        return self::base64Url(hash_hmac('sha256', $mensaje, Config::claveFirma(), true));
    }

    private static function base64Url(string $valor): string
    {
        return rtrim(strtr(base64_encode($valor), '+/', '-_'), '=');
    }

    private static function desdeBase64Url(string $valor): ?string
    {
        $decodificado = base64_decode(strtr($valor, '-_', '+/'), true);

        return $decodificado === false ? null : $decodificado;
    }
}
