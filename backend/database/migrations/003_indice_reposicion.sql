ALTER TABLE producto
    ADD COLUMN faltante_reposicion DECIMAL(14,3)
        GENERATED ALWAYS AS (
            CASE
                WHEN activo = 1 AND punto_reorden > 0 AND stock_actual <= punto_reorden
                THEN punto_reorden - stock_actual
                ELSE NULL
            END
        ) VIRTUAL,
    ADD INDEX idx_producto_reposicion (faltante_reposicion DESC, nombre, id_producto);
