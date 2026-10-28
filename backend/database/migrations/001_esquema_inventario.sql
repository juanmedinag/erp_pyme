-- ERP Pyme - esquema del módulo de inventario (Anexo B)

SET NAMES utf8mb4;
SET time_zone = '-04:00';

CREATE TABLE usuario (
    id_usuario     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email          VARCHAR(150) NOT NULL,
    nombre         VARCHAR(120) NOT NULL,
    password_hash  VARCHAR(255) NOT NULL, -- bcrypt
    rol            ENUM('ADMINISTRADOR', 'OPERADOR') NOT NULL DEFAULT 'OPERADOR',
    activo         TINYINT(1)   NOT NULL DEFAULT 1,
    ultimo_ingreso DATETIME     NULL,
    creado_en      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_usuario),
    UNIQUE KEY uq_usuario_email (email)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE categoria (
    id_categoria   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre         VARCHAR(120) NOT NULL,
    descripcion    VARCHAR(400) NULL,
    activo         TINYINT(1)   NOT NULL DEFAULT 1,
    creado_en      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_categoria),
    UNIQUE KEY uq_categoria_nombre (nombre)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE producto (
    id_producto    INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    id_categoria   INT UNSIGNED  NOT NULL,
    sku            VARCHAR(50)   NOT NULL,
    nombre         VARCHAR(200)  NOT NULL,
    descripcion    VARCHAR(600)  NULL,
    unidad_medida  VARCHAR(20)   NOT NULL DEFAULT 'UN',
    stock_actual   DECIMAL(14,3) NOT NULL DEFAULT 0, -- solo se modifica al registrar movimientos
    punto_reorden  DECIMAL(14,3) NOT NULL DEFAULT 0, -- 0 = sin alerta
    precio_compra  DECIMAL(14,2) NOT NULL DEFAULT 0,
    precio_venta   DECIMAL(14,2) NOT NULL DEFAULT 0,
    activo         TINYINT(1)    NOT NULL DEFAULT 1,
    creado_en      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_producto),
    UNIQUE KEY uq_producto_sku (sku),
    CONSTRAINT fk_producto_categoria FOREIGN KEY (id_categoria)
        REFERENCES categoria (id_categoria) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT ck_producto_stock CHECK (stock_actual >= 0),
    CONSTRAINT ck_producto_reorden CHECK (punto_reorden >= 0),
    CONSTRAINT ck_producto_precios CHECK (precio_compra >= 0 AND precio_venta >= 0),
    KEY idx_producto_categoria (id_categoria),
    KEY idx_producto_activo_nombre (activo, nombre)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE movimiento_stock (
    id_movimiento   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_producto     INT UNSIGNED    NOT NULL,
    id_usuario      INT UNSIGNED    NULL,
    tipo            ENUM('ENTRADA', 'SALIDA', 'DEVOLUCION') NOT NULL,
    cantidad        DECIMAL(14,3)   NOT NULL, -- siempre positiva, el signo lo da el tipo
    stock_anterior  DECIMAL(14,3)   NOT NULL,
    stock_posterior DECIMAL(14,3)   NOT NULL,
    precio_unitario DECIMAL(14,2)   NULL,
    motivo          VARCHAR(300)    NULL,
    referencia      VARCHAR(80)     NULL,
    creado_en       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_movimiento),
    CONSTRAINT fk_movimiento_producto FOREIGN KEY (id_producto)
        REFERENCES producto (id_producto) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_movimiento_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuario (id_usuario) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT ck_movimiento_cantidad CHECK (cantidad > 0),
    CONSTRAINT ck_movimiento_stock CHECK (stock_anterior >= 0 AND stock_posterior >= 0),
    KEY idx_movimiento_producto_fecha (id_producto, creado_en),
    KEY idx_movimiento_fecha (creado_en),
    KEY idx_movimiento_tipo (tipo)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Productos en o bajo el punto de reorden (RF03)
CREATE VIEW v_reposicion AS
SELECT p.id_producto,
       p.sku,
       p.nombre,
       p.unidad_medida,
       p.stock_actual,
       p.punto_reorden,
       p.punto_reorden - p.stock_actual AS faltante,
       c.id_categoria,
       c.nombre AS categoria
FROM producto p
JOIN categoria c ON c.id_categoria = p.id_categoria
WHERE p.activo = 1
  AND p.punto_reorden > 0
  AND p.stock_actual <= p.punto_reorden;
