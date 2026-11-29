-- ============================================================
-- TAQUERIA — Esquema de base de datos
-- Archivo: 01_schema.sql
-- Requiere: MySQL 8.0.16 o superior
-- Guardar en UTF-8.
-- ============================================================
-- CONVENCIONES:
--   * snake_case, tablas en plural, sin acentos ni eñes.
--   * PK = id_<tabla>; las FK llevan el mismo nombre que la PK referenciada.
--   * Booleanos = TINYINT(1).
--   * folio = identificador de negocio (ticket); id_* = identificador técnico.
--   * Borrado: CASCADE en detalles, RESTRICT en catálogos, SET NULL en opcionales.
-- ============================================================

-- Solo para desarrollo/taller: en producción NUNCA usar DROP DATABASE.
DROP DATABASE IF EXISTS taqueria;

CREATE DATABASE taqueria
CHARACTER SET utf8mb4
COLLATE utf8mb4_0900_ai_ci;

USE taqueria;

-- ============================================================
-- 1. PROVEEDORES
-- ============================================================

CREATE TABLE proveedores (
    id_proveedor INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL UNIQUE,
    telefono VARCHAR(20),
    direccion VARCHAR(200)
);

-- ============================================================
-- 2. INVENTARIO
-- stock con DECIMAL porque hay kg y lt; el CHECK impide stock negativo.
-- ============================================================

CREATE TABLE inventario (
    id_inventario INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL UNIQUE,
    stock DECIMAL(10,3) NOT NULL DEFAULT 0
        CHECK (stock >= 0),
    stock_minimo DECIMAL(10,3) NOT NULL DEFAULT 0
        CHECK (stock_minimo >= 0),
    unidad_medida ENUM('kg','lt','pza') NOT NULL
);

-- ============================================================
-- 3. PLATILLOS
-- ============================================================

CREATE TABLE platillos (
    id_platillo INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL UNIQUE,
    precio DECIMAL(10,2) NOT NULL
        CHECK (precio >= 0),
    disponible TINYINT(1) NOT NULL DEFAULT 1
);

-- ============================================================
-- 4. RECETAS
-- Cuánto insumo consume cada platillo; permite descontar
-- inventario al vender (trigger).
-- ============================================================

CREATE TABLE recetas (
    id_receta INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_platillo INT UNSIGNED NOT NULL,
    id_inventario INT UNSIGNED NOT NULL,
    cantidad DECIMAL(10,3) NOT NULL
        CHECK (cantidad > 0),

    UNIQUE (id_platillo, id_inventario),

    FOREIGN KEY (id_platillo)
        REFERENCES platillos(id_platillo)
        ON DELETE CASCADE ON UPDATE CASCADE,

    FOREIGN KEY (id_inventario)
        REFERENCES inventario(id_inventario)
        ON DELETE RESTRICT ON UPDATE CASCADE
);

-- ============================================================
-- 5. MESAS
-- ============================================================

CREATE TABLE mesas (
    id_mesa INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    numero INT NOT NULL UNIQUE
        CHECK (numero > 0),
    estado ENUM('libre','ocupada') NOT NULL DEFAULT 'libre'
);

-- ============================================================
-- 6. EMPLEADOS
-- ============================================================

CREATE TABLE empleados (
    id_empleado INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    telefono VARCHAR(20),
    puesto VARCHAR(80),
    hora_entrada TIME,
    hora_salida TIME,
    salario DECIMAL(10,2)
        CHECK (salario IS NULL OR salario >= 0),
    activo TINYINT(1) NOT NULL DEFAULT 1
);

-- ============================================================
-- 7. CLIENTES
-- email y password_hash son opcionales: un cliente de mostrador
-- no necesita cuenta; solo los clientes del portal en línea la tienen.
-- ============================================================

CREATE TABLE clientes (
    id_cliente INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    telefono VARCHAR(20) UNIQUE,
    email VARCHAR(120) UNIQUE,            -- NULL: cliente de mostrador
    password_hash VARCHAR(255) NULL,      -- NULL: no tiene cuenta en línea
    fecha_registro DATE NOT NULL DEFAULT (CURRENT_DATE),

    CONSTRAINT chk_clientes_email
        CHECK (email IS NULL OR email LIKE '%@%.%')
);

-- ============================================================
-- 8. REPARTIDORES
-- Si se borra el empleado, se conserva el historial (SET NULL).
-- ============================================================

CREATE TABLE repartidores (
    id_repartidor INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_empleado INT UNSIGNED NULL,
    nombre VARCHAR(120) NOT NULL,
    telefono VARCHAR(20),
    vehiculo VARCHAR(80),
    placas VARCHAR(20) UNIQUE,
    disponibilidad ENUM('libre','ocupado') NOT NULL DEFAULT 'libre',

    FOREIGN KEY (id_empleado)
        REFERENCES empleados(id_empleado)
        ON DELETE SET NULL ON UPDATE CASCADE
);

-- ============================================================
-- 9. ORDENES
-- id_cliente NULL: en mostrador se vende a "público general".
-- id_empleado NULL: las órdenes en línea no las toma un empleado.
-- Regla condicional (tipo 'linea' exige cliente) -> trigger, porque
-- MySQL no permite CHECK sobre columnas con ON DELETE/UPDATE en su FK.
-- ============================================================

CREATE TABLE ordenes (
    id_orden INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    folio VARCHAR(20) NOT NULL UNIQUE,    -- ej. 'O-2026-0001'
    id_cliente INT UNSIGNED NULL,
    id_empleado INT UNSIGNED NULL,
    tipo_orden ENUM('linea','local') NOT NULL,
    estado ENUM(
        'pendiente',
        'preparando',
        'listo',
        'entregado',
        'cancelado'
    ) NOT NULL DEFAULT 'pendiente',
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    total DECIMAL(10,2) NOT NULL DEFAULT 0
        CHECK (total >= 0),
    motivo_cancelacion VARCHAR(200) NULL,
    cancelado_por INT UNSIGNED NULL,

    FOREIGN KEY (id_cliente)
        REFERENCES clientes(id_cliente)
        ON DELETE SET NULL ON UPDATE CASCADE,

    FOREIGN KEY (id_empleado)
        REFERENCES empleados(id_empleado)
        ON DELETE RESTRICT ON UPDATE CASCADE,

    FOREIGN KEY (cancelado_por)
        REFERENCES empleados(id_empleado)
        ON DELETE SET NULL ON UPDATE CASCADE
);

-- ============================================================
-- 10. DETALLE DE ORDENES
-- precio_unitario se guarda: el precio del platillo cambia,
-- la historia no.
-- ============================================================

CREATE TABLE detalle_ordenes (
    id_detalle_orden INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_orden INT UNSIGNED NOT NULL,
    id_platillo INT UNSIGNED NOT NULL,
    cantidad INT NOT NULL
        CHECK (cantidad > 0),
    precio_unitario DECIMAL(10,2) NOT NULL
        CHECK (precio_unitario >= 0),
    subtotal DECIMAL(10,2) NOT NULL
        CHECK (subtotal >= 0),
    observaciones TEXT,
    -- Regla de negocio: el subtotal siempre es cantidad * precio.
    CONSTRAINT chk_detalle_subtotal
        CHECK (subtotal = cantidad * precio_unitario),
    FOREIGN KEY (id_orden)
        REFERENCES ordenes(id_orden)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_platillo)
        REFERENCES platillos(id_platillo)
        ON DELETE RESTRICT ON UPDATE CASCADE
);


-- ============================================================
-- 11. PEDIDOS LOCALES (1:1 con ordenes de tipo 'local')
-- ============================================================

CREATE TABLE pedidos_locales (
    id_pedido_local INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_orden INT UNSIGNED NOT NULL UNIQUE,
    id_mesa INT UNSIGNED NOT NULL,

    FOREIGN KEY (id_orden)
        REFERENCES ordenes(id_orden)
        ON DELETE CASCADE ON UPDATE CASCADE,

    FOREIGN KEY (id_mesa)
        REFERENCES mesas(id_mesa)
        ON DELETE RESTRICT ON UPDATE CASCADE
);

-- ============================================================
-- 12. PEDIDOS EN LINEA (1:1 con ordenes de tipo 'linea')
-- El cliente ya está en ordenes.id_cliente; no se duplica aquí.
-- ============================================================

CREATE TABLE pedidos_en_linea (
    id_pedido_en_linea INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_orden INT UNSIGNED NOT NULL UNIQUE,
    id_repartidor INT UNSIGNED NULL,
    costo_envio DECIMAL(10,2) NOT NULL DEFAULT 0
        CHECK (costo_envio >= 0),
    direccion_envio VARCHAR(200) NOT NULL,
    -- Forma de pago que elige el cliente; el cajero la cobra al entregar.
    metodo_pago ENUM('efectivo','tarjeta','transferencia')
        NOT NULL DEFAULT 'efectivo',

    FOREIGN KEY (id_orden)
        REFERENCES ordenes(id_orden)
        ON DELETE CASCADE ON UPDATE CASCADE,

    FOREIGN KEY (id_repartidor)
        REFERENCES repartidores(id_repartidor)
        ON DELETE SET NULL ON UPDATE CASCADE
);

-- ============================================================
-- 13. PAGOS
-- Una orden puede pagarse en partes (pago mixto) -> 1:N
-- ============================================================

CREATE TABLE pagos (
    id_pago INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_orden INT UNSIGNED NOT NULL,
    metodo_pago ENUM(
        'efectivo',
        'tarjeta',
        'transferencia'
    ) NOT NULL,
    monto DECIMAL(10,2) NOT NULL
        CHECK (monto > 0),
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    id_empleado INT UNSIGNED NULL,        -- cajero que cobro (el corte suma solo sus pagos)

    FOREIGN KEY (id_orden)
        REFERENCES ordenes(id_orden)
        ON DELETE RESTRICT ON UPDATE CASCADE,

    FOREIGN KEY (id_empleado)
        REFERENCES empleados(id_empleado)
        ON DELETE SET NULL ON UPDATE CASCADE
);

-- ============================================================
-- 14. VENTAS
-- Una venta cerrada por orden (1:1). Los pagos se suman por id_orden.
-- id_empleado NOT NULL: quién cerró/cobró la venta.
-- ============================================================

CREATE TABLE ventas (
    id_venta INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    folio VARCHAR(20) NOT NULL UNIQUE,    -- ej. 'V-2026-0001'
    id_orden INT UNSIGNED NOT NULL UNIQUE,
    id_empleado INT UNSIGNED NOT NULL,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    total DECIMAL(10,2) NOT NULL
        CHECK (total >= 0),

    FOREIGN KEY (id_orden)
        REFERENCES ordenes(id_orden)
        ON DELETE RESTRICT ON UPDATE CASCADE,

    FOREIGN KEY (id_empleado)
        REFERENCES empleados(id_empleado)
        ON DELETE RESTRICT ON UPDATE CASCADE
);

-- ============================================================
-- 15. CORTES DE CAJA
-- ============================================================

CREATE TABLE cortes_caja (
    id_corte_caja INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_empleado INT UNSIGNED NOT NULL,
    fecha_apertura DATETIME NOT NULL,
    fecha_cierre DATETIME NULL,
    fondo_inicial DECIMAL(10,2) NOT NULL DEFAULT 0
        CHECK (fondo_inicial >= 0),
    total_efectivo DECIMAL(10,2) NOT NULL DEFAULT 0
        CHECK (total_efectivo >= 0),
    total_tarjeta DECIMAL(10,2) NOT NULL DEFAULT 0
        CHECK (total_tarjeta >= 0),
    total_transferencia DECIMAL(10,2) NOT NULL DEFAULT 0
        CHECK (total_transferencia >= 0),
    total_ventas DECIMAL(10,2) NOT NULL DEFAULT 0
        CHECK (total_ventas >= 0),
    devoluciones_efectivo DECIMAL(10,2) NOT NULL DEFAULT 0
        CHECK (devoluciones_efectivo >= 0),
    efectivo_esperado DECIMAL(10,2) NOT NULL DEFAULT 0
        CHECK (efectivo_esperado >= 0),
    efectivo_contado DECIMAL(10,2)
        CHECK (efectivo_contado IS NULL OR efectivo_contado >= 0),
    diferencia DECIMAL(10,2),             -- puede ser negativa (faltante)
    observaciones TEXT,

    CONSTRAINT chk_corte_fechas
        CHECK (
            fecha_cierre IS NULL
            OR fecha_cierre >= fecha_apertura
        ),

    FOREIGN KEY (id_empleado)
        REFERENCES empleados(id_empleado)
        ON DELETE RESTRICT ON UPDATE CASCADE
);

-- ============================================================
-- 16. COMPRAS
-- Una compra 'pendiente' no afecta stock; al pasar a 'recibida'
-- un trigger suma el inventario.
-- ============================================================

CREATE TABLE compras (
    id_compra INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    folio VARCHAR(20) NOT NULL UNIQUE,    -- ej. 'C-2026-0001'
    id_proveedor INT UNSIGNED NOT NULL,
    id_empleado INT UNSIGNED NOT NULL,
    estado ENUM(
        'pendiente',
        'recibida',
        'cancelada'
    ) NOT NULL DEFAULT 'pendiente',
    fecha_compra DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_recepcion DATETIME NULL,
    total DECIMAL(10,2) NOT NULL DEFAULT 0
        CHECK (total >= 0),

    CONSTRAINT chk_compra_fechas
        CHECK (
            fecha_recepcion IS NULL
            OR fecha_recepcion >= fecha_compra
        ),

    FOREIGN KEY (id_proveedor)
        REFERENCES proveedores(id_proveedor)
        ON DELETE RESTRICT ON UPDATE CASCADE,

    FOREIGN KEY (id_empleado)
        REFERENCES empleados(id_empleado)
        ON DELETE RESTRICT ON UPDATE CASCADE
);

-- ============================================================
-- 17. DETALLE DE COMPRAS
-- precio_unitario histórico: el costo cambia con el tiempo.
-- cantidad tiene 3 decimales y precio 2, por eso el CHECK
-- redondea a 2 decimales (igual que subtotal).
-- ============================================================

CREATE TABLE detalle_compras (
    id_detalle_compra INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_compra INT UNSIGNED NOT NULL,
    id_inventario INT UNSIGNED NOT NULL,
    cantidad DECIMAL(10,3) NOT NULL
        CHECK (cantidad > 0),
    precio_unitario DECIMAL(10,2) NOT NULL
        CHECK (precio_unitario > 0),
    subtotal DECIMAL(10,2) NOT NULL
        CHECK (subtotal >= 0),

    CONSTRAINT chk_detalle_compra_subtotal
        CHECK (subtotal = ROUND(cantidad * precio_unitario, 2)),

    FOREIGN KEY (id_compra)
        REFERENCES compras(id_compra)
        ON DELETE CASCADE ON UPDATE CASCADE,

    FOREIGN KEY (id_inventario)
        REFERENCES inventario(id_inventario)
        ON DELETE RESTRICT ON UPDATE CASCADE
);

-- ============================================================
-- 18. ROLES
-- ============================================================

CREATE TABLE roles (
    id_rol INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL UNIQUE,
    descripcion VARCHAR(200),
    nivel_acceso TINYINT UNSIGNED NOT NULL
        CHECK (nivel_acceso BETWEEN 1 AND 10),
    -- Perfil de conexion: con que cuenta de MySQL (app_<perfil>) y con que
    -- panel trabaja este rol. Un rol nuevo hereda los permisos de BD de su perfil.
    perfil_bd ENUM('admin','auditor','cajero','mesero','cocinero')
        NOT NULL DEFAULT 'mesero',
    activo TINYINT(1) NOT NULL DEFAULT 1
);

-- ============================================================
-- 19. USUARIOS (personal que inicia sesión en la app local)
-- password_hash debe guardar un hash seguro, nunca texto plano.
-- Los clientes del portal en línea inician sesión desde `clientes`.
-- ============================================================

CREATE TABLE usuarios (
    id_usuario INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    id_empleado INT UNSIGNED NOT NULL UNIQUE,   -- una cuenta por empleado
    id_rol INT UNSIGNED NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_usuario_empleado
        FOREIGN KEY (id_empleado)
        REFERENCES empleados(id_empleado)
        ON DELETE RESTRICT ON UPDATE CASCADE,

    CONSTRAINT fk_usuario_rol
        FOREIGN KEY (id_rol)
        REFERENCES roles(id_rol)
        ON DELETE RESTRICT ON UPDATE CASCADE
);

-- ============================================================
-- 20. AUDITORIA
-- La llenan los triggers (archivo aparte). `usuario` guarda
-- CURRENT_USER() y no es FK: así captura también los cambios
-- hechos por scripts directos en MySQL.
-- BIGINT: es la tabla que más crece.
-- ============================================================

CREATE TABLE auditoria (
    id_auditoria BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    usuario VARCHAR(100) NOT NULL,
    tabla VARCHAR(64) NOT NULL,
    accion VARCHAR(100) NOT NULL,
    detalles TEXT
);

-- ============================================================
-- 21. ACTIVIDADES Y PERMISOS POR ROL (los administra el admin desde la app)
-- actividades = catalogo de lo que se puede hacer en el sistema.
-- perfiles    = con que perfiles de conexion es compatible la actividad
--               (la BD solo permite lo que la cuenta app_<perfil> puede).
-- rol_actividades = que actividades tiene cada rol (N:M).
-- ============================================================

CREATE TABLE actividades (
    id_actividad INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(50) NOT NULL UNIQUE,
    nombre VARCHAR(100) NOT NULL,
    descripcion VARCHAR(200),
    perfiles SET('admin','auditor','cajero','mesero','cocinero') NOT NULL
);

CREATE TABLE rol_actividades (
    id_rol INT UNSIGNED NOT NULL,
    id_actividad INT UNSIGNED NOT NULL,
    PRIMARY KEY (id_rol, id_actividad),

    FOREIGN KEY (id_rol)
        REFERENCES roles(id_rol)
        ON DELETE CASCADE ON UPDATE CASCADE,

    FOREIGN KEY (id_actividad)
        REFERENCES actividades(id_actividad)
        ON DELETE CASCADE ON UPDATE CASCADE
);

-- ============================================================
-- 22. GASTOS GENERALES (renta, servicios, mantenimiento...)
-- ============================================================

CREATE TABLE gastos (
    id_gasto INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    concepto VARCHAR(120) NOT NULL,
    categoria ENUM(
        'renta',
        'servicios',
        'mantenimiento',
        'publicidad',
        'impuestos',
        'otros'
    ) NOT NULL DEFAULT 'otros',
    monto DECIMAL(10,2) NOT NULL
        CHECK (monto > 0),
    fecha DATE NOT NULL,
    id_empleado INT UNSIGNED NULL,        -- quien lo registro
    observaciones VARCHAR(200) NULL,

    FOREIGN KEY (id_empleado)
        REFERENCES empleados(id_empleado)
        ON DELETE SET NULL ON UPDATE CASCADE
);

-- ============================================================
-- 23. PAGOS DE NOMINA (pago de empleados)
-- ============================================================

CREATE TABLE pagos_nomina (
    id_pago_nomina INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_empleado INT UNSIGNED NOT NULL,
    periodo_inicio DATE NOT NULL,
    periodo_fin DATE NOT NULL,
    monto DECIMAL(10,2) NOT NULL
        CHECK (monto > 0),
    fecha_pago DATE NOT NULL,
    registrado_por INT UNSIGNED NULL,
    observaciones VARCHAR(200) NULL,

    CONSTRAINT chk_nomina_periodo
        CHECK (periodo_fin >= periodo_inicio),

    FOREIGN KEY (id_empleado)
        REFERENCES empleados(id_empleado)
        ON DELETE RESTRICT ON UPDATE CASCADE,

    FOREIGN KEY (registrado_por)
        REFERENCES empleados(id_empleado)
        ON DELETE SET NULL ON UPDATE CASCADE
);

-- ============================================================
-- 24. DEVOLUCIONES (reembolso de lo ya cobrado en una orden)
-- La suma de devoluciones de una orden no puede pasar de lo cobrado:
-- lo valida sp_registrar_devolucion.
-- ============================================================

CREATE TABLE devoluciones (
    id_devolucion INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    folio VARCHAR(20) NOT NULL UNIQUE,    -- ej. 'D-2026-0001'
    id_orden INT UNSIGNED NOT NULL,
    id_empleado INT UNSIGNED NOT NULL,    -- cajero que la proceso
    monto DECIMAL(10,2) NOT NULL
        CHECK (monto > 0),
    metodo_reembolso ENUM(
        'efectivo',
        'tarjeta',
        'transferencia'
    ) NOT NULL,
    motivo VARCHAR(200) NOT NULL,
    fecha_hora DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (id_orden)
        REFERENCES ordenes(id_orden)
        ON DELETE RESTRICT ON UPDATE CASCADE,

    FOREIGN KEY (id_empleado)
        REFERENCES empleados(id_empleado)
        ON DELETE RESTRICT ON UPDATE CASCADE
);

-- ============================================================
-- 25. INDICES JUSTIFICADOS
-- (MySQL ya indexa PK, UNIQUE y FK. Probar con EXPLAIN antes/después.)
-- ============================================================

-- Panel de cocina: WHERE estado = 'pendiente' AND tipo_orden = 'local'
CREATE INDEX idx_ordenes_estado_tipo
ON ordenes (estado, tipo_orden);

-- Reporte de ventas del día/rango: WHERE fecha_hora BETWEEN ...
CREATE INDEX idx_ordenes_fecha
ON ordenes (fecha_hora);

-- Corte de caja: SUM(monto) por método de pago en un rango de fechas
CREATE INDEX idx_pagos_fecha_metodo
ON pagos (fecha_hora, metodo_pago);

-- Reporte de ventas por empleado y fecha
CREATE INDEX idx_ventas_fecha_empleado
ON ventas (fecha_hora, id_empleado);

-- Cortes de un cajero
CREATE INDEX idx_cortes_empleado_apertura
ON cortes_caja (id_empleado, fecha_apertura);

-- Investigar incidentes: "¿quién tocó la tabla platillos esta semana?"
CREATE INDEX idx_auditoria_tabla_fecha
ON auditoria (tabla, fecha_hora);

-- Pagos de un cajero en un rango (corte de caja por empleado)
CREATE INDEX idx_pagos_empleado_fecha
ON pagos (id_empleado, fecha_hora);

-- Reporte de gastos por fecha
CREATE INDEX idx_gastos_fecha
ON gastos (fecha);

-- Reporte de nomina por fecha de pago
CREATE INDEX idx_nomina_fecha_pago
ON pagos_nomina (fecha_pago);

-- Devoluciones por orden y por fecha (corte y ganancia neta)
CREATE INDEX idx_devoluciones_fecha
ON devoluciones (fecha_hora);
