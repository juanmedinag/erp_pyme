<?php

/**
 * Crea el esquema (si no existe) y el usuario administrador.
 *
 *   php scripts/instalar.php
 *   php scripts/instalar.php --recrear   borra las tablas y las vuelve a crear
 */

declare(strict_types=1);

use ErpPyme\Core\Config;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/instalar_rnf01.php';

$recrear = in_array('--recrear', $argv, true);

$host = Config::texto('ERP_DB_HOST', '127.0.0.1');
$puerto = Config::entero('ERP_DB_PORT', 3306);
$base = Config::texto('ERP_DB_NAME', 'erp_pyme');
$usuario = Config::texto('ERP_DB_USER', 'erp_user');
$clave = Config::texto('ERP_DB_PASS', 'erp_pass');

function informar(string $mensaje): void
{
    fwrite(STDOUT, $mensaje . PHP_EOL);
}

// MySQL puede tardar en aceptar conexiones al arrancar el contenedor.
$pdo = null;
for ($intento = 1; $intento <= 30; $intento++) {
    try {
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $puerto, $base),
            $usuario,
            $clave,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
        break;
    } catch (PDOException $e) {
        if ($intento === 30) {
            fwrite(STDERR, "No se pudo conectar a MySQL en {$host}:{$puerto}. " . $e->getMessage() . PHP_EOL);
            exit(1);
        }
        informar("Esperando a MySQL… ({$intento}/30)");
        sleep(2);
    }
}

if ($recrear) {
    informar('Descartando el esquema anterior.');
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $pdo->exec('DROP VIEW IF EXISTS v_reposicion');
    foreach (['movimiento_stock', 'conteo_movimientos_por_tipo', 'producto', 'categoria', 'usuario'] as $tabla) {
        $pdo->exec("DROP TABLE IF EXISTS {$tabla}");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

$yaInstalado = $pdo->query("SHOW TABLES LIKE 'producto'")->fetchColumn() !== false;

if ($yaInstalado) {
    $tipo = $pdo->query(
        "SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'movimiento_stock' AND COLUMN_NAME = 'tipo'"
    )->fetchColumn();
    if (!is_string($tipo)) {
        throw new RuntimeException('Falta la columna tipo de movimiento_stock.');
    }

    $migraciones = str_contains($tipo, "'AJUSTE'")
        ? []
        : [dirname(__DIR__) . '/database/migrations/002_ajuste_inventario.sql'];
    $indiceReposicion = $pdo->query(
        "SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'producto' AND INDEX_NAME = 'idx_producto_reposicion'"
    )->fetchColumn();
    if ($indiceReposicion === false) {
        $migraciones[] = dirname(__DIR__) . '/database/migrations/003_indice_reposicion.sql';
    }
} else {
    $migraciones = glob(dirname(__DIR__) . '/database/migrations/*.sql') ?: [];
    sort($migraciones);
}

foreach ($migraciones as $ruta) {
    informar('Aplicando ' . basename($ruta));
    $sql = file_get_contents($ruta);
    if ($sql === false) {
        fwrite(STDERR, 'No se pudo leer ' . $ruta . PHP_EOL);
        exit(1);
    }
    $pdo->exec($sql);
}

instalarRnf01($pdo);

// Usuario administrador
$emailAdmin = mb_strtolower(Config::texto('ERP_ADMIN_EMAIL', 'admin@erppyme.cl'));
$claveAdmin = Config::texto('ERP_ADMIN_PASSWORD', 'Inventario2026');
$nombreAdmin = Config::texto('ERP_ADMIN_NOMBRE', 'Administrador');

$existente = $pdo->prepare('SELECT id_usuario FROM usuario WHERE email = :email');
$existente->execute(['email' => $emailAdmin]);

if ($existente->fetchColumn() === false) {
    $sentencia = $pdo->prepare(
        'INSERT INTO usuario (email, nombre, password_hash, rol, activo)
         VALUES (:email, :nombre, :hash, :rol, 1)'
    );
    $sentencia->execute([
        'email' => $emailAdmin,
        'nombre' => $nombreAdmin,
        'hash' => password_hash($claveAdmin, PASSWORD_BCRYPT, ['cost' => 12]),
        'rol' => 'ADMINISTRADOR',
    ]);
    informar("Usuario administrador creado: {$emailAdmin}");
} else {
    informar("El usuario {$emailAdmin} ya existe; no se modifica su contraseña.");
}

informar('Instalación terminada.');
