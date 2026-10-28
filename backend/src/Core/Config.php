<?php

declare(strict_types=1);

namespace ErpPyme\Core;

/**
 * Lectura de variables de entorno.
 */
final class Config
{
    public static function texto(string $clave, string $porDefecto = ''): string
    {
        $valor = getenv($clave);
        if ($valor === false || $valor === '') {
            return $porDefecto;
        }

        return $valor;
    }

    public static function entero(string $clave, int $porDefecto): int
    {
        $valor = getenv($clave);
        if ($valor === false || $valor === '' || !is_numeric($valor)) {
            return $porDefecto;
        }

        return (int) $valor;
    }

    public static function booleano(string $clave, bool $porDefecto): bool
    {
        $valor = getenv($clave);
        if ($valor === false || $valor === '') {
            return $porDefecto;
        }

        return in_array(strtolower($valor), ['1', 'true', 'si', 'sí', 'yes', 'on'], true);
    }

    /**
     * Clave para firmar los JWT. Fuera del entorno local es obligatoria.
     */
    public static function claveFirma(): string
    {
        $clave = self::texto('ERP_JWT_SECRET');
        if ($clave !== '') {
            return $clave;
        }

        if (self::texto('ERP_APP_ENV', 'local') !== 'local') {
            throw new \RuntimeException('ERP_JWT_SECRET es obligatoria fuera del entorno local.');
        }

        error_log('ERP Pyme: ERP_JWT_SECRET no definida; se usa la clave de desarrollo.');

        return 'clave-de-desarrollo-no-usar-en-produccion';
    }

    /** Orígenes permitidos para CORS. */
    public static function origenesPermitidos(): array
    {
        $crudo = self::texto('ERP_CORS_ORIGINS', 'http://localhost:3100,http://127.0.0.1:3100');

        return array_values(array_filter(array_map('trim', explode(',', $crudo))));
    }
}
