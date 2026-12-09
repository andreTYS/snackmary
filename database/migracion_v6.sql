-- =====================================================================
-- Snack Mary - Migración a la versión 6: delivery opcional y compras de insumos
--
-- * configuracion.delivery_activo: el delivery queda APAGADO (primera etapa).
--   Se enciende en Configuración cuando el local empiece a repartir.
-- * insumos / compras / compras_detalle: registro de lo que se compra para
--   cocinar (pollo, papa, aceite, gaseosas...). El precio se guarda en cada
--   compra porque varía; así se ve el último precio, el promedio y el gasto.
--
-- Requiere haber aplicado antes migracion_v5.sql.
-- Se puede ejecutar más de una vez sin problema (MariaDB).
-- =====================================================================

ALTER TABLE `configuracion`
  ADD COLUMN IF NOT EXISTS `delivery_activo` tinyint(1) NOT NULL DEFAULT 0;

INSERT INTO `permisos` (`nombre`) SELECT 'compras' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `permisos` WHERE `nombre` = 'compras');

-- Lo que se compra. Si es algo que también se vende tal cual (una gaseosa),
-- se enlaza al producto y la compra suma stock: factor = unidades del producto
-- por cada unidad comprada (1 paquete = 12 botellas -> factor 12).
CREATE TABLE IF NOT EXISTS `insumos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `unidad` varchar(20) NOT NULL DEFAULT 'unidad',
  `categoria` varchar(50) NOT NULL DEFAULT '',
  `id_producto` int(11) DEFAULT NULL,
  `factor` int(11) NOT NULL DEFAULT 1,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_spanish_ci;

-- Una compra (boleta del mercado / proveedor)
CREATE TABLE IF NOT EXISTS `compras` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `fecha` date NOT NULL,
  `proveedor` varchar(100) NOT NULL DEFAULT '',
  `total` decimal(10,2) NOT NULL DEFAULT 0.00,
  `metodo_pago` varchar(20) NOT NULL DEFAULT 'efectivo',
  `id_caja` int(11) DEFAULT NULL,
  `id_movimiento` int(11) DEFAULT NULL,
  `nota` varchar(200) NOT NULL DEFAULT '',
  `id_usuario` int(11) NOT NULL,
  `creado` datetime NOT NULL DEFAULT current_timestamp(),
  `anulada` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_fecha` (`fecha`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_spanish_ci;

-- Lo comprado: cantidad y cuánto se pagó por esa línea (el precio por unidad se calcula)
CREATE TABLE IF NOT EXISTS `compras_detalle` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_compra` int(11) NOT NULL,
  `id_insumo` int(11) NOT NULL,
  `cantidad` decimal(10,3) NOT NULL,
  `subtotal` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_compra` (`id_compra`),
  KEY `idx_insumo` (`id_insumo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_spanish_ci;
