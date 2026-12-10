CREATE TEMPORARY TABLE origen AS SELECT * FROM movimiento_stock ORDER BY id_movimiento LIMIT 1;
CREATE VIEW verificar_conteo_movimiento AS
SELECT COUNT(*) AS exacto
FROM conteo_movimientos_por_tipo c
WHERE c.total <> (SELECT COUNT(*) FROM movimiento_stock m WHERE m.tipo = c.tipo);

SELECT exacto = 0 FROM verificar_conteo_movimiento;
START TRANSACTION;
INSERT INTO movimiento_stock (id_producto, id_usuario, tipo, cantidad, stock_anterior, stock_posterior, motivo)
SELECT id_producto, id_usuario, 'ENTRADA', 1, 0, 1, 'Prueba aislada del conteo' FROM origen;
SET @id = LAST_INSERT_ID();
SELECT exacto = 0 FROM verificar_conteo_movimiento;
UPDATE movimiento_stock SET tipo = 'DEVOLUCION' WHERE id_movimiento = @id;
SELECT exacto = 0 FROM verificar_conteo_movimiento;
DELETE FROM movimiento_stock WHERE id_movimiento = @id;
SELECT exacto = 0 FROM verificar_conteo_movimiento;
INSERT INTO movimiento_stock (id_producto, id_usuario, tipo, cantidad, stock_anterior, stock_posterior, motivo)
SELECT id_producto, id_usuario, 'ENTRADA', 2, 0, 2, 'Verificación de reversión' FROM origen;
ROLLBACK;
SELECT exacto = 0 FROM verificar_conteo_movimiento;

DROP VIEW verificar_conteo_movimiento;
