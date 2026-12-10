<?php

declare(strict_types=1);

/** Prepara los índices y el resumen del tablero antes de iniciar la API. */
function instalarRnf01(PDO $pdo): void
{
    $bloqueo = "CONCAT('erp_pyme_rnf01_', MD5(DATABASE()))";
    if ((int)$pdo->query("SELECT GET_LOCK({$bloqueo}, 30)")->fetchColumn() !== 1) {
        throw new RuntimeException('No se obtuvo el bloqueo de instalación de RNF01.');
    }

    try {
        $buscarIndice = $pdo->prepare(
            "SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'producto' AND INDEX_NAME = :nombre
              LIMIT 1"
        );
        foreach ([
            'idx_producto_resumen' => 'activo, stock_actual, precio_compra, faltante_reposicion',
            'idx_producto_nombre' => 'nombre',
        ] as $nombre => $columnas) {
            $buscarIndice->execute(['nombre' => $nombre]);
            if ($buscarIndice->fetchColumn() === false) {
                $pdo->exec("ALTER TABLE producto ADD INDEX {$nombre} ({$columnas})");
            }
        }

        // Los contadores pueden recibir deltas antes de la conciliación inicial del historial.
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS conteo_movimientos_por_tipo (
                tipo VARCHAR(16) PRIMARY KEY,
                total BIGINT NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $pdo->exec(
            "INSERT IGNORE INTO conteo_movimientos_por_tipo (tipo)
             VALUES ('ENTRADA'), ('SALIDA'), ('DEVOLUCION'), ('AJUSTE')"
        );
        $pdo->exec(
            'CREATE TRIGGER IF NOT EXISTS conteo_movimientos_insertar AFTER INSERT ON movimiento_stock FOR EACH ROW
             UPDATE conteo_movimientos_por_tipo SET total = total + 1 WHERE tipo = NEW.tipo'
        );
        $pdo->exec(
            'CREATE TRIGGER IF NOT EXISTS conteo_movimientos_eliminar AFTER DELETE ON movimiento_stock FOR EACH ROW
             UPDATE conteo_movimientos_por_tipo SET total = total - 1 WHERE tipo = OLD.tipo'
        );
        $pdo->exec(
            'CREATE TRIGGER IF NOT EXISTS conteo_movimientos_actualizar AFTER UPDATE ON movimiento_stock FOR EACH ROW
             UPDATE conteo_movimientos_por_tipo
             SET total = total + CASE WHEN tipo = NEW.tipo THEN 1 ELSE -1 END
             WHERE OLD.tipo <> NEW.tipo AND tipo IN (OLD.tipo, NEW.tipo)
             ORDER BY tipo'
        );

        // Las escrituras esperan mientras el conteo se sincroniza con el historial de una instalación existente.
        $pdo->exec('LOCK TABLES movimiento_stock READ, conteo_movimientos_por_tipo WRITE');
        try {
            $pdo->exec(
                'UPDATE conteo_movimientos_por_tipo
                 SET total = (SELECT COUNT(*) FROM movimiento_stock
                               WHERE movimiento_stock.tipo = conteo_movimientos_por_tipo.tipo)'
            );
        } finally {
            $pdo->exec('UNLOCK TABLES');
        }
    } finally {
        $pdo->query("SELECT RELEASE_LOCK({$bloqueo})");
    }
}
