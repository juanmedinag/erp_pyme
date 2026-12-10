CREATE TABLE conteo_movimientos_por_tipo (
    tipo VARCHAR(16) PRIMARY KEY,
    total BIGINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO conteo_movimientos_por_tipo (tipo) VALUES ('ENTRADA'), ('SALIDA'), ('DEVOLUCION'), ('AJUSTE');
UPDATE conteo_movimientos_por_tipo c
INNER JOIN (SELECT tipo, COUNT(*) AS total FROM movimiento_stock GROUP BY tipo) m ON m.tipo = c.tipo
SET c.total = m.total;

DELIMITER $$
CREATE TRIGGER conteo_movimientos_insertar AFTER INSERT ON movimiento_stock FOR EACH ROW
BEGIN
    UPDATE conteo_movimientos_por_tipo SET total = total + 1 WHERE tipo = NEW.tipo;
END$$
CREATE TRIGGER conteo_movimientos_eliminar AFTER DELETE ON movimiento_stock FOR EACH ROW
BEGIN
    UPDATE conteo_movimientos_por_tipo SET total = total - 1 WHERE tipo = OLD.tipo;
END$$
CREATE TRIGGER conteo_movimientos_actualizar AFTER UPDATE ON movimiento_stock FOR EACH ROW
BEGIN
    IF OLD.tipo <> NEW.tipo THEN
        UPDATE conteo_movimientos_por_tipo
        SET total = total + CASE WHEN tipo = NEW.tipo THEN 1 ELSE -1 END
        WHERE tipo IN (OLD.tipo, NEW.tipo)
        ORDER BY tipo;
    END IF;
END$$
DELIMITER ;
