<?php

declare(strict_types=1);

namespace ErpPyme\Core;

use PDO;
use PDOException;

/**
 * Conexión PDO compartida durante la petición, para que servicios y
 * repositorios trabajen dentro de la misma transacción.
 */
final class Database
{
    private static ?PDO $conexion = null;

    public static function conexion(): PDO
    {
        if (self::$conexion instanceof PDO) {
            return self::$conexion;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            Config::texto('ERP_DB_HOST', '127.0.0.1'),
            Config::entero('ERP_DB_PORT', 3306),
            Config::texto('ERP_DB_NAME', 'erp_pyme')
        );

        try {
            self::$conexion = new PDO(
                $dsn,
                Config::texto('ERP_DB_USER', 'erp_user'),
                Config::texto('ERP_DB_PASS', 'erp_pass'),
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_STRINGIFY_FETCHES => false,
                ]
            );
        } catch (PDOException $e) {
            error_log('ERP Pyme: fallo al conectar con MySQL. ' . $e->getMessage());
            throw new \RuntimeException('No hay conexión con la base de datos.', 0, $e);
        }

        self::$conexion->exec("SET time_zone = '" . Config::texto('ERP_DB_TIMEZONE', '-04:00') . "'");
        self::$conexion->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');

        return self::$conexion;
    }

    /** Para pruebas. */
    public static function usar(?PDO $conexion): void
    {
        self::$conexion = $conexion;
    }
}
