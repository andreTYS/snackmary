-- =====================================================================
-- Snack Mary - Instalación desde cero
-- Importar en phpMyAdmin sobre una base de datos VACÍA.
-- Si ya tienes datos, usa migracion_v2.sql en su lugar.
--
-- Usuario inicial: admin / admin  (cámbiala apenas ingreses)
-- Al final se aplica la estructura de las versiones 3, 4 y 5 (migracion_v3, v4 y v5).
-- =====================================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "-05:00";
SET NAMES utf8;

CREATE TABLE `configuracion` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `telefono` varchar(15) NOT NULL,
  `email` varchar(100) NOT NULL,
  `direccion` text NOT NULL,
  `whatsapp` varchar(20) DEFAULT NULL,
  `codigo_pais` varchar(5) NOT NULL DEFAULT '51',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_spanish_ci;

INSERT INTO `configuracion` (`id`, `nombre`, `telefono`, `email`, `direccion`, `whatsapp`, `codigo_pais`) VALUES
(1, 'Snack Mary', '000000000', 'correo@ejemplo.com', 'Dirección del local', NULL, '51');

CREATE TABLE `usuario` (
  `idusuario` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `correo` varchar(100) NOT NULL,
  `usuario` varchar(20) NOT NULL,
  `clave` varchar(255) NOT NULL,
  `estado` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`idusuario`),
  UNIQUE KEY `uq_usuario` (`usuario`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_spanish_ci;

INSERT INTO `usuario` (`idusuario`, `nombre`, `correo`, `usuario`, `clave`, `estado`) VALUES
(1, 'Administrador', 'admin@ejemplo.com', 'admin', '$2y$10$am7acgRF63NNm2uVNnN4V.LUsu4lzGCXRZoackLqaS1h0YgdD1qQC', 1);

CREATE TABLE `permisos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(30) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `permisos` (`id`, `nombre`) VALUES
(1, 'configuracion'),
(2, 'usuarios'),
(3, 'clientes'),
(4, 'productos'),
(5, 'ventas'),
(6, 'nueva_venta'),
(7, 'mesas'),
(8, 'pedidos');

CREATE TABLE `detalle_permisos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_permiso` int(11) NOT NULL,
  `id_usuario` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_usuario` (`id_usuario`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `cliente` (
  `idcliente` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `telefono` varchar(15) NOT NULL,
  `direccion` varchar(200) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `estado` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`idcliente`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_spanish_ci;

INSERT INTO `cliente` (`idcliente`, `nombre`, `telefono`, `direccion`, `usuario_id`, `estado`) VALUES
(1, 'Público en General', '-', 'S/D', 1, 1);

CREATE TABLE `producto` (
  `codproducto` int(11) NOT NULL AUTO_INCREMENT,
  `codigo` varchar(20) NOT NULL,
  `descripcion` varchar(200) NOT NULL,
  `precio` decimal(10,2) NOT NULL,
  `existencia` int(11) NOT NULL,
  `usuario_id` int(11) NOT NULL,
  `estado` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`codproducto`),
  UNIQUE KEY `uq_codigo` (`codigo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_spanish_ci;

CREATE TABLE `mesas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(50) NOT NULL,
  `capacidad` int(11) NOT NULL DEFAULT 4,
  `estado` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_spanish_ci;

INSERT INTO `mesas` (`nombre`, `capacidad`) VALUES
('Mesa 1', 4), ('Mesa 2', 4), ('Mesa 3', 4), ('Mesa 4', 4);

CREATE TABLE `ventas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_cliente` int(11) NOT NULL,
  `total` decimal(10,2) NOT NULL,
  `id_usuario` int(11) NOT NULL,
  `fecha` timestamp NOT NULL DEFAULT current_timestamp(),
  `tipo` varchar(20) NOT NULL DEFAULT 'mostrador',
  `id_mesa` int(11) DEFAULT NULL,
  `estado` varchar(20) NOT NULL DEFAULT 'pagado',
  `metodo_pago` varchar(20) NOT NULL DEFAULT 'efectivo',
  `costo_envio` decimal(10,2) NOT NULL DEFAULT 0.00,
  `direccion_entrega` varchar(200) DEFAULT NULL,
  `telefono_entrega` varchar(20) DEFAULT NULL,
  `nota` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_estado` (`estado`),
  KEY `idx_mesa` (`id_mesa`),
  KEY `idx_fecha` (`fecha`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_spanish_ci;

CREATE TABLE `detalle_venta` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_producto` int(11) NOT NULL,
  `id_venta` int(11) NOT NULL,
  `cantidad` int(11) NOT NULL,
  `precio` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_venta` (`id_venta`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE `detalle_temp` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_usuario` varchar(50) NOT NULL,
  `id_producto` int(11) NOT NULL,
  `cantidad` int(11) NOT NULL,
  `precio_venta` decimal(10,2) NOT NULL,
  `total` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_usuario` (`id_usuario`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_spanish_ci;

-- ===================== Versión 3 =====================

-- Nuevos permisos
INSERT INTO `permisos` (`nombre`) SELECT 'caja' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `permisos` WHERE `nombre` = 'caja');
INSERT INTO `permisos` (`nombre`) SELECT 'cocina' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `permisos` WHERE `nombre` = 'cocina');
INSERT INTO `permisos` (`nombre`) SELECT 'reportes' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `permisos` WHERE `nombre` = 'reportes');
INSERT INTO `permisos` (`nombre`) SELECT 'repartidor' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `permisos` WHERE `nombre` = 'repartidor');

-- Configuración: costo de delivery para los pedidos desde la carta
ALTER TABLE `configuracion`
  ADD COLUMN IF NOT EXISTS `costo_envio` decimal(10,2) NOT NULL DEFAULT 0.00,
  ADD COLUMN IF NOT EXISTS `carta_activa` tinyint(1) NOT NULL DEFAULT 1;

-- Categorías de productos
CREATE TABLE IF NOT EXISTS `categorias` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(60) NOT NULL,
  `orden` int(11) NOT NULL DEFAULT 0,
  `cocina` tinyint(1) NOT NULL DEFAULT 1,
  `estado` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_spanish_ci;

-- Productos: categoría, foto y si controla stock (los platos preparados no)
ALTER TABLE `producto`
  ADD COLUMN IF NOT EXISTS `id_categoria` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `imagen` varchar(100) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `controla_stock` tinyint(1) NOT NULL DEFAULT 1;
ALTER TABLE `producto` ADD INDEX IF NOT EXISTS `idx_categoria` (`id_categoria`);

-- Pedidos: origen (local / web), caja, fecha de cobro, repartidor, ubicación, IP
ALTER TABLE `ventas`
  ADD COLUMN IF NOT EXISTS `origen` varchar(10) NOT NULL DEFAULT 'local',
  ADD COLUMN IF NOT EXISTS `id_caja` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `fecha_pago` datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `id_repartidor` int(11) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `ubicacion` varchar(60) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `ip` varchar(45) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `estado_cocina` varchar(12) NOT NULL DEFAULT 'no';
ALTER TABLE `ventas` ADD INDEX IF NOT EXISTS `idx_caja` (`id_caja`);
ALTER TABLE `ventas` ADD INDEX IF NOT EXISTS `idx_fecha_pago` (`fecha_pago`);
ALTER TABLE `ventas` ADD INDEX IF NOT EXISTS `idx_repartidor` (`id_repartidor`);

-- Pedidos activos que aún no salieron de cocina
UPDATE `ventas` SET `estado_cocina` = `estado` WHERE `estado_cocina` = 'no' AND `estado` IN ('pendiente', 'preparando');

-- Las ventas ya cobradas toman su fecha de creación como fecha de cobro
UPDATE `ventas` SET `fecha_pago` = `fecha` WHERE `estado` = 'pagado' AND `fecha_pago` IS NULL;

-- Rondas: cuando una mesa pide más, cocina ve solo lo nuevo
ALTER TABLE `detalle_venta` ADD COLUMN IF NOT EXISTS `ronda` int(11) NOT NULL DEFAULT 1;

-- Caja
CREATE TABLE IF NOT EXISTS `cajas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_usuario_apertura` int(11) NOT NULL,
  `fecha_apertura` datetime NOT NULL DEFAULT current_timestamp(),
  `monto_inicial` decimal(10,2) NOT NULL DEFAULT 0.00,
  `id_usuario_cierre` int(11) DEFAULT NULL,
  `fecha_cierre` datetime DEFAULT NULL,
  `efectivo_esperado` decimal(10,2) DEFAULT NULL,
  `efectivo_contado` decimal(10,2) DEFAULT NULL,
  `resumen` text DEFAULT NULL,
  `observacion` varchar(255) DEFAULT NULL,
  `estado` varchar(10) NOT NULL DEFAULT 'abierta',
  PRIMARY KEY (`id`),
  KEY `idx_estado` (`estado`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_spanish_ci;

CREATE TABLE IF NOT EXISTS `caja_movimientos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_caja` int(11) NOT NULL,
  `tipo` varchar(10) NOT NULL,
  `concepto` varchar(150) NOT NULL,
  `monto` decimal(10,2) NOT NULL,
  `metodo_pago` varchar(20) NOT NULL DEFAULT 'efectivo',
  `id_usuario` int(11) NOT NULL,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_caja` (`id_caja`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_spanish_ci;

-- Categorías iniciales
INSERT INTO `categorias` (`nombre`, `orden`, `cocina`) VALUES
('Hamburguesas', 1, 1), ('Salchipapas', 2, 1), ('Bebidas', 3, 0), ('Postres', 4, 1);

-- ===================== Versión 4 =====================

-- Grupos de opciones de un producto (ej: "Tipo", "Extras", "Bebida del combo")
-- minimo/maximo: cuántas opciones se pueden elegir del grupo
--   minimo 1, maximo 1 = obligatorio, elige una
--   minimo 0, maximo 1 = opcional, elige una
--   minimo 0, maximo N = opcional, varias
CREATE TABLE IF NOT EXISTS `opcion_grupos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_producto` int(11) NOT NULL,
  `nombre` varchar(60) NOT NULL,
  `minimo` int(11) NOT NULL DEFAULT 0,
  `maximo` int(11) NOT NULL DEFAULT 1,
  `orden` int(11) NOT NULL DEFAULT 0,
  `estado` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_producto` (`id_producto`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_spanish_ci;

-- Opciones de cada grupo. id_producto_stock: bebida (u otro producto con stock)
-- que se descuenta cuando se elige esta opción.
CREATE TABLE IF NOT EXISTS `opciones` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_grupo` int(11) NOT NULL,
  `nombre` varchar(60) NOT NULL,
  `precio` decimal(10,2) NOT NULL DEFAULT 0.00,
  `id_producto_stock` int(11) DEFAULT NULL,
  `orden` int(11) NOT NULL DEFAULT 0,
  `estado` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `idx_grupo` (`id_grupo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_spanish_ci;

-- Carrito y detalle de venta guardan lo elegido
ALTER TABLE `detalle_temp`
  ADD COLUMN IF NOT EXISTS `opciones` varchar(255) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `opciones_txt` varchar(255) NOT NULL DEFAULT '';

-- consumo: stock extra que consume CADA unidad (JSON {"id_producto": unidades}),
-- para devolverlo si se anula el pedido
ALTER TABLE `detalle_venta`
  ADD COLUMN IF NOT EXISTS `opciones` varchar(255) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `opciones_txt` varchar(255) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS `consumo` varchar(255) NOT NULL DEFAULT '';

-- ===================== Versión 5 =====================

-- Intentos de inicio de sesión (para bloquear fuerza bruta por usuario e IP)
CREATE TABLE IF NOT EXISTS `login_intentos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `usuario` varchar(50) NOT NULL,
  `ip` varchar(45) NOT NULL,
  `exito` tinyint(1) NOT NULL DEFAULT 0,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_usuario_fecha` (`usuario`, `fecha`),
  KEY `idx_ip_fecha` (`ip`, `fecha`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_spanish_ci;

-- Registro de acciones sensibles (quién hizo qué y cuándo)
CREATE TABLE IF NOT EXISTS `auditoria` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `fecha` datetime NOT NULL DEFAULT current_timestamp(),
  `id_usuario` int(11) DEFAULT NULL,
  `accion` varchar(50) NOT NULL,
  `detalle` varchar(255) NOT NULL DEFAULT '',
  `ip` varchar(45) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_fecha` (`fecha`),
  KEY `idx_accion` (`accion`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_spanish_ci;

-- ===================== Versión 6 =====================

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
