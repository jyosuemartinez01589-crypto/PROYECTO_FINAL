-- ============================================================
-- TAQUERIA — Esquema de base de datos
-- Archivo: 01_schema.sql
-- Requiere: MySQL 8.0.16n. Guardar en UTF-8.
DROP DATABASE IF EXISTS taqueria;
CREATE DATABASE taqueria
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_0900_ai_ci;
USE taqueria;
-- 1.1 PROVEEDORES: quién surte los insumos (se usa en compras)
CREATE TABLE proveedores (
    id_proveedor INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre       VARCHAR(120) NOT NULL UNIQUE,
    telefono     VARCHAR(20),
    direccion    VARCHAR(200)
);

-- 1.2 INVENTARIO: insumos (tortillas, carne, refrescos...)
-- stock con DECIMAL porque hay kg y lt; el CHECK impide stock negativo.
CREATE TABLE inventario (
    id_inventario INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre        VARCHAR(120) NOT NULL UNIQUE,
    stock         DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (stock >= 0),
    stock_minimo  DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (stock_minimo >= 0),
    unidad_medida ENUM('kg','lt','pza') NOT NULL  -- ENUM: conjunto cerrado
);

-- 1.3 PLATILLOS (antes "menu"): lo que se vende
CREATE TABLE platillos (
    id_platillo INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre      VARCHAR(120) NOT NULL UNIQUE,
    precio      DECIMAL(10,2) NOT NULL CHECK (precio >= 0),
    disponible  TINYINT(1) NOT NULL DEFAULT 1
);

-- 1.4 RECETAS: cuánto insumo consume cada platillo.
-- Sin esta tabla no se puede descontar inventario al vender (trigger).
CREATE TABLE recetas (
    id_receta     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_platillo   INT UNSIGNED NOT NULL,
    id_inventario INT UNSIGNED NOT NULL,
    cantidad      DECIMAL(10,3) NOT NULL CHECK (cantidad > 0),
    UNIQUE (id_platillo, id_inventario),  -- un insumo solo una vez por platillo
    FOREIGN KEY (id_platillo)   REFERENCES platillos(id_platillo)   ON DELETE CASCADE  ON UPDATE CASCADE,
    FOREIGN KEY (id_inventario) REFERENCES inventario(id_inventario) ON DELETE RESTRICT ON UPDATE CASCADE
);

-- 1.5 MESAS
CREATE TABLE mesas (
    id_mesa INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    numero  INT NOT NULL UNIQUE CHECK (numero > 0),
    estado  ENUM('libre','ocupada') NOT NULL DEFAULT 'libre'
);
-- 2.1 EMPLEADOS 
CREATE TABLE empleados (
    id_empleado  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre       VARCHAR(120) NOT NULL,
    telefono     VARCHAR(20),
    puesto       VARCHAR(80),
    hora_entrada TIME,
    hora_salida  TIME,
    salario      DECIMAL(10,2) CHECK (salario IS NULL OR salario >= 0),
    activo       TINYINT(1) NOT NULL DEFAULT 1
);

-- 2.2 CLIENTES
CREATE TABLE clientes (
    id_cliente     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre         VARCHAR(120) NOT NULL,
    telefono       VARCHAR(20) UNIQUE,
    fecha_registro DATE NOT NULL DEFAULT (CURRENT_DATE)
);

-- 2.3 REPARTIDORES: si se borra el empleado, se conserva el historial (SET NULL)
CREATE TABLE repartidores (
    id_repartidor  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_empleado    INT UNSIGNED NULL,
    nombre         VARCHAR(120) NOT NULL,
    telefono       VARCHAR(20),
    vehiculo       VARCHAR(80),
    placas         VARCHAR(20) UNIQUE,
    disponibilidad ENUM('libre','ocupado') NOT NULL DEFAULT 'libre',
    FOREIGN KEY (id_empleado) REFERENCES empleados(id_empleado) ON DELETE SET NULL ON UPDATE CASCADE
);

-- id_cliente NULL: en mostrador se vende a "público general".
-- id_empleado NULL: las órdenes en línea no las toma un empleado.
-- Regla condicional (tipo 'linea' exige cliente) -> trigger, porque MySQL
-- no permite CHECK sobre columnas con ON DELETE/UPDATE en su FK.
CREATE TABLE ordenes (
    id_orden    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    folio       VARCHAR(20) NOT NULL UNIQUE,            -- ej. 'O-2026-0001'
    id_cliente  INT UNSIGNED NULL,
    id_empleado INT UNSIGNED NULL,
    tipo_orden  ENUM('linea','local') NOT NULL,
    estado      ENUM('pendiente','preparando','listo','entregado','cancelado')
                NOT NULL DEFAULT 'pendiente',
    fecha_hora  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    total       DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (total >= 0),
    FOREIGN KEY (id_cliente)  REFERENCES clientes(id_cliente)   ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (id_empleado) REFERENCES empleados(id_empleado) ON DELETE RESTRICT ON UPDATE CASCADE
);

-- 3.2 DETALLE_ORDENES
-- precio_unitario se guarda: el precio del platillo cambia, la historia no.
CREATE TABLE detalle_ordenes (
    id_detalle_orden INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_orden         INT UNSIGNED NOT NULL,
    id_platillo      INT UNSIGNED NOT NULL,
    cantidad         INT NOT NULL CHECK (cantidad > 0),
    precio_unitario  DECIMAL(10,2) NOT NULL CHECK (precio_unitario >= 0),
    subtotal         DECIMAL(10,2) NOT NULL CHECK (subtotal >= 0),
    observaciones    TEXT,
    -- Regla de negocio: el subtotal siempre es cantidad * precio.
    CONSTRAINT chk_detalle_subtotal CHECK (subtotal = cantidad * precio_unitario),
    FOREIGN KEY (id_orden)    REFERENCES ordenes(id_orden)       ON DELETE CASCADE  ON UPDATE CASCADE,
    FOREIGN KEY (id_platillo) REFERENCES platillos(id_platillo)  ON DELETE RESTRICT ON UPDATE CASCADE
);

-- 3.3 PEDIDOS_LOCALES (1:1 con ordenes de tipo 'local')
CREATE TABLE pedidos_locales (
    id_pedido_local INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_orden        INT UNSIGNED NOT NULL UNIQUE,
    id_mesa         INT UNSIGNED NOT NULL,
    FOREIGN KEY (id_orden) REFERENCES ordenes(id_orden) ON DELETE CASCADE  ON UPDATE CASCADE,
    FOREIGN KEY (id_mesa)  REFERENCES mesas(id_mesa)    ON DELETE RESTRICT ON UPDATE CASCADE
);

-- 3.4 PEDIDOS_EN_LINEA (1:1 con ordenes de tipo 'linea')
-- El cliente ya está en ordenes.id_cliente; no se duplica aquí.
CREATE TABLE pedidos_en_linea (
    id_pedido_en_linea INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_orden           INT UNSIGNED NOT NULL UNIQUE,
    id_repartidor      INT UNSIGNED NULL,
    costo_envio        DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (costo_envio >= 0),
    direccion_envio    VARCHAR(200) NOT NULL,
    FOREIGN KEY (id_orden)      REFERENCES ordenes(id_orden)            ON DELETE CASCADE  ON UPDATE CASCADE,
    FOREIGN KEY (id_repartidor) REFERENCES repartidores(id_repartidor)  ON DELETE SET NULL ON UPDATE CASCADE
);

-- 3.5 PAGOS: una orden puede pagarse en partes (pago mixto) -> 1:N
CREATE TABLE pagos (
    id_pago     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_orden    INT UNSIGNED NOT NULL,
    metodo_pago ENUM('efectivo','tarjeta','transferencia') NOT NULL,
    monto       DECIMAL(10,2) NOT NULL CHECK (monto > 0),
    fecha_hora  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_orden) REFERENCES ordenes(id_orden) ON DELETE RESTRICT ON UPDATE CASCADE
);

-- 3.6 VENTAS: una venta cerrada por orden (1:1). Ya NO referencia un solo
-- pago, para no contradecir el pago mixto; los pagos se suman por id_orden.
-- id_empleado NOT NULL: quién cerró/cobró (en línea, el empleado que confirma).
CREATE TABLE ventas (
    id_venta    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    folio       VARCHAR(20) NOT NULL UNIQUE,            -- ej. 'V-2026-0001'
    id_orden    INT UNSIGNED NOT NULL UNIQUE,
    id_empleado INT UNSIGNED NOT NULL,
    fecha_hora  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    total_venta DECIMAL(10,2) NOT NULL CHECK (total_venta >= 0),
    FOREIGN KEY (id_orden)    REFERENCES ordenes(id_orden)       ON DELETE RESTRICT ON UPDATE CASCADE,
    FOREIGN KEY (id_empleado) REFERENCES empleados(id_empleado)  ON DELETE RESTRICT ON UPDATE CASCADE
);

-- 3.7 CORTES_CAJA
CREATE TABLE cortes_caja (
    id_corte_caja       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_empleado         INT UNSIGNED NOT NULL,
    fecha_apertura      DATETIME NOT NULL,
    fecha_cierre        DATETIME NULL,
    fondo_inicial       DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (fondo_inicial >= 0),
    total_efectivo      DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (total_efectivo >= 0),
    total_tarjeta       DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (total_tarjeta >= 0),
    total_transferencia DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (total_transferencia >= 0),
    total_ventas        DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (total_ventas >= 0),
    efectivo_esperado   DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (efectivo_esperado >= 0),
    efectivo_contado    DECIMAL(10,2) CHECK (efectivo_contado IS NULL OR efectivo_contado >= 0),
    diferencia          DECIMAL(10,2),  -- puede ser negativa (faltante)
    observaciones       TEXT,
    CONSTRAINT chk_corte_fechas CHECK (fecha_cierre IS NULL OR fecha_cierre >= fecha_apertura),
    FOREIGN KEY (id_empleado) REFERENCES empleados(id_empleado) ON DELETE RESTRICT ON UPDATE CASCADE
);

--una compra 'pendiente' no afecta stock; al pasar a 'recibida'
-- un trigger suma el inventario.
CREATE TABLE compras (
    id_compra       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    folio           VARCHAR(20) NOT NULL UNIQUE,        -- ej. 'C-2026-0001'
    id_proveedor    INT UNSIGNED NOT NULL,
    id_empleado     INT UNSIGNED NOT NULL,
    estado          ENUM('pendiente','recibida','cancelada') NOT NULL DEFAULT 'pendiente',
    fecha_compra    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_recepcion DATETIME NULL,
    total           DECIMAL(10,2) NOT NULL DEFAULT 0 CHECK (total >= 0),
    CONSTRAINT chk_compra_fechas CHECK (fecha_recepcion IS NULL OR fecha_recepcion >= fecha_compra),
    FOREIGN KEY (id_proveedor) REFERENCES proveedores(id_proveedor) ON DELETE RESTRICT ON UPDATE CASCADE,
    FOREIGN KEY (id_empleado)  REFERENCES empleados(id_empleado)    ON DELETE RESTRICT ON UPDATE CASCADE
);

-- DETALLE_COMPRAS: precio_unitario histórico (el costo cambia con el tiempo)
CREATE TABLE detalle_compras (
    id_detalle_compra INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_compra         INT UNSIGNED NOT NULL,
    id_inventario     INT UNSIGNED NOT NULL,
    cantidad          DECIMAL(10,2) NOT NULL CHECK (cantidad > 0),
    precio_unitario   DECIMAL(10,2) NOT NULL CHECK (precio_unitario > 0),
    subtotal          DECIMAL(10,2) NOT NULL CHECK (subtotal >= 0),
    CONSTRAINT chk_detalle_compra_subtotal CHECK (subtotal = cantidad * precio_unitario),
    FOREIGN KEY (id_compra)     REFERENCES compras(id_compra)         ON DELETE CASCADE  ON UPDATE CASCADE,
    FOREIGN KEY (id_inventario) REFERENCES inventario(id_inventario)  ON DELETE RESTRICT ON UPDATE CASCADE
);

-- usuario_bd (CURRENT_USER()) en lugar de FK a empleados: así captura también
-- los cambios hechos por scripts directos en MySQL. BIGINT: tabla de alto volumen.
CREATE TABLE auditoria (
    id_auditoria   BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tabla          VARCHAR(64) NOT NULL,
    accion         VARCHAR(30) NOT NULL,                -- 'UPDATE_PRECIO', 'CANCEL_ORDEN'...
    id_registro    INT UNSIGNED NULL,
    valor_anterior VARCHAR(255),
    valor_nuevo    VARCHAR(255),
    usuario_bd     VARCHAR(100) NOT NULL,
    fecha_hora     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE roles (
id_rol         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
nombre         VARCHAR(30) NOT NULL,
descripcion    TEXT        NULL,
nivel_acceso   TINYINT UNSIGNED NOT NULL DEFAULT 1,
activo         TINYINT(1)  NOT NULL DEFAULT 1,
fecha_creacion DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
CONSTRAINT uq_roles_nombre UNIQUE (nombre),
CONSTRAINT chk_roles_nivel CHECK (nivel_acceso BETWEEN 1 AND 10)
);

-- Panel de cocina: SELECT ... FROM ordenes WHERE estado='pendiente' AND tipo_orden='local'
CREATE INDEX idx_ordenes_estado_tipo ON ordenes (estado, tipo_orden);

-- Reporte de ventas del día/rango: WHERE fecha_hora BETWEEN ... en ordenes
CREATE INDEX idx_ordenes_fecha ON ordenes (fecha_hora);

-- Corte de caja: SUM(monto) agrupado por metodo_pago en un rango de fechas
CREATE INDEX idx_pagos_fecha_metodo ON pagos (fecha_hora, metodo_pago);

-- Reporte de ventas por empleado y fecha
CREATE INDEX idx_ventas_fecha_empleado ON ventas (fecha_hora, id_empleado);

-- Buscar el corte abierto/histórico de un cajero
CREATE INDEX idx_cortes_empleado_apertura ON cortes_caja (id_empleado, fecha_apertura);

-- Investigar incidentes: "¿quién tocó la tabla platillos esta semana?"
CREATE INDEX idx_auditoria_tabla_fecha ON auditoria (tabla, fecha_hora);
