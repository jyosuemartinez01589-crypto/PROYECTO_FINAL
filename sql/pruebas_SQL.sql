-- ============================================================
-- TAQUERIA — 06_tests_v2.sql
-- Suite Integral de Pruebas QA (Sencillas, Intermedias y Avanzadas)
-- Cubre: Integridad referencial, Triggers, Procedimientos,
--        Consultas Analíticas, Auditoría y Seguridad de Roles.
-- Ejecutar como root o app_admin. Mantiene la base limpia al final.
-- ============================================================

USE taqueria;
SET NAMES utf8mb4;

-- ============================================================
-- NIVEL 1: CONSULTAS SENCILLAS DE SANIDAD (SMOKE TESTS / DQL)
-- Verifican que la carga inicial (seed) y catálogos estén íntegros.
-- ============================================================

-- QA-S01: Conteo rápido de registros por tabla principal
SELECT '=== QA-S01: Conteo de registros en tablas maestras ===' AS prueba;
SELECT 'proveedores' AS tabla, COUNT(*) AS total FROM proveedores
UNION ALL SELECT 'inventario', COUNT(*) FROM inventario
UNION ALL SELECT 'platillos', COUNT(*) FROM platillos
UNION ALL SELECT 'recetas', COUNT(*) FROM recetas
UNION ALL SELECT 'mesas', COUNT(*) FROM mesas
UNION ALL SELECT 'empleados', COUNT(*) FROM empleados
UNION ALL SELECT 'clientes', COUNT(*) FROM clientes
UNION ALL SELECT 'ordenes', COUNT(*) FROM ordenes
UNION ALL SELECT 'ventas', COUNT(*) FROM ventas
UNION ALL SELECT 'pagos', COUNT(*) FROM pagos
UNION ALL SELECT 'compras', COUNT(*) FROM compras;

-- QA-S02: Verificar platillos no disponibles y mesas ocupadas actualmente
SELECT '=== QA-S02: Estado operativo actual (mesas y menú) ===' AS prueba;
SELECT id_platillo, nombre, precio
FROM platillos
WHERE disponible = 0;

SELECT id_mesa, numero, estado
FROM mesas
WHERE estado = 'ocupada'
ORDER BY numero;

-- QA-S03: Insumos por debajo o exactamente en su stock mínimo
SELECT '=== QA-S03: Alerta temprana de inventario ===' AS prueba;
SELECT id_inventario, nombre, stock, stock_minimo, unidad_medida,
       (stock_minimo - stock) AS deficit
FROM inventario
WHERE stock <= stock_minimo
ORDER BY deficit DESC;

-- QA-S04: Verificar que los 3 triggers existan y tengan el DEFINER correcto
SELECT '=== QA-S04: Verificación de Triggers y DEFINER ===' AS prueba;
SELECT TRIGGER_NAME, EVENT_MANIPULATION, EVENT_OBJECT_TABLE, ACTION_TIMING, DEFINER
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = 'taqueria'
ORDER BY TRIGGER_NAME;


-- ============================================================
-- NIVEL 2: CONSULTAS DE AUDITORÍA DE INTEGRIDAD (QA DE DATOS)
-- Detectan inconsistencias financieras o estructurales ocultas.
-- ============================================================

-- QA-I01: Cuadre financiero entre ordenes, detalle_ordenes, pedidos_en_linea, pagos y ventas
-- Resultado esperado: 0 filas (ninguna orden entregada debe tener diferencias de dinero)
SELECT '=== QA-I01: Auditoría de cuadre financiero (debe devolver 0 filas) ===' AS prueba;
SELECT o.id_orden,
       o.folio,
       o.tipo_orden,
       o.estado,
       o.total AS total_orden,
       COALESCE(d.suma_detalles, 0) + COALESCE(pe.costo_envio, 0) AS total_calculado,
       COALESCE(p.suma_pagos, 0) AS total_pagado,
       v.total AS total_venta
FROM ordenes o
LEFT JOIN (
    SELECT id_orden, SUM(subtotal) AS suma_detalles
    FROM detalle_ordenes
    GROUP BY id_orden
) d ON d.id_orden = o.id_orden
LEFT JOIN pedidos_en_linea pe ON pe.id_orden = o.id_orden
LEFT JOIN (
    SELECT id_orden, SUM(monto) AS suma_pagos
    FROM pagos
    GROUP BY id_orden
) p ON p.id_orden = o.id_orden
LEFT JOIN ventas v ON v.id_orden = o.id_orden
WHERE o.estado = 'entregado'
  AND (
      o.total <> (COALESCE(d.suma_detalles, 0) + COALESCE(pe.costo_envio, 0))
      OR o.total <> COALESCE(p.suma_pagos, 0)
      OR o.total <> COALESCE(v.total, -1)
  );

-- QA-I02: Verificar especialización 1:1 exclusiva (local vs linea)
-- Resultado esperado: 0 filas (ninguna orden local en pedidos_en_linea ni viceversa, ni huérfanas)
SELECT '=== QA-I02: Integridad de subtipos de orden (debe devolver 0 filas) ===' AS prueba;
SELECT o.id_orden, o.folio, o.tipo_orden,
       pl.id_pedido_local, pe.id_pedido_en_linea
FROM ordenes o
LEFT JOIN pedidos_locales pl ON pl.id_orden = o.id_orden
LEFT JOIN pedidos_en_linea pe ON pe.id_orden = o.id_orden
WHERE (o.tipo_orden = 'local' AND (pl.id_pedido_local IS NULL OR pe.id_pedido_en_linea IS NOT NULL))
   OR (o.tipo_orden = 'linea' AND (pe.id_pedido_en_linea IS NULL OR pl.id_pedido_local IS NOT NULL));

-- QA-I03: Mesas ocupadas que NO tienen orden activa (pendiente, preparando o listo)
-- Resultado esperado: 0 filas (detecta mesas bloqueadas por error operativo)
SELECT '=== QA-I03: Mesas ocupadas sin orden activa (debe devolver 0 filas) ===' AS prueba;
SELECT m.id_mesa, m.numero, m.estado
FROM mesas m
WHERE m.estado = 'ocupada'
  AND NOT EXISTS (
      SELECT 1
      FROM pedidos_locales pl
      JOIN ordenes o ON o.id_orden = pl.id_orden
      WHERE pl.id_mesa = m.id_mesa
        AND o.estado IN ('pendiente', 'preparando', 'listo')
  );

-- QA-I04: Platillos marcados como disponibles pero sin receta configurada
-- (Evita vender platillos que no descuentan inventario)
SELECT '=== QA-I04: Platillos disponibles sin receta ===' AS prueba;
SELECT p.id_platillo, p.nombre, p.precio
FROM platillos p
LEFT JOIN recetas r ON r.id_platillo = p.id_platillo
WHERE p.disponible = 1
  AND r.id_receta IS NULL;


-- ============================================================
-- NIVEL 3: CONSULTAS AVANZADAS DE NEGOCIO (VENTANAS, CTEs, EXPLAIN)
-- Evalúan rendimiento de índices y lógica analítica compleja.
-- ============================================================

-- QA-A01: Ranking de platillos por ingresos y porcentaje de participación (CTE + Window Functions)
SELECT '=== QA-A01: Participación de ingresos por platillo (CTE + OVER) ===' AS prueba;
WITH ventas_platillo AS (
    SELECT p.id_platillo,
           p.nombre AS platillo,
           SUM(d.cantidad) AS piezas,
           SUM(d.subtotal) AS ingreso
    FROM detalle_ordenes d
    JOIN ordenes o ON o.id_orden = d.id_orden
    JOIN platillos p ON p.id_platillo = d.id_platillo
    WHERE o.estado = 'entregado'
    GROUP BY p.id_platillo, p.nombre
)
SELECT DENSE_RANK() OVER (ORDER BY ingreso DESC) AS ranking,
       platillo,
       piezas,
       ingreso,
       ROUND(ingreso * 100.0 / SUM(ingreso) OVER (), 2) AS porcentaje_venta,
       SUM(ingreso) OVER (ORDER BY ingreso DESC ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW) AS ingreso_acumulado
FROM ventas_platillo
ORDER BY ranking, platillo;

-- QA-A02: Capacidad máxima de producción por platillo según el stock actual (Cuello de botella)
SELECT '=== QA-A02: Simulación de capacidad máxima de venta por insumo limitante ===' AS prueba;
WITH capacidad_insumo AS (
    SELECT p.id_platillo,
           p.nombre AS platillo,
           i.nombre AS insumo,
           i.stock,
           r.cantidad AS consumo_unitario,
           FLOOR(i.stock / r.cantidad) AS porciones_posibles,
           ROW_NUMBER() OVER (
               PARTITION BY p.id_platillo
               ORDER BY FLOOR(i.stock / r.cantidad) ASC
           ) AS rn
    FROM platillos p
    JOIN recetas r ON r.id_platillo = p.id_platillo
    JOIN inventario i ON i.id_inventario = r.id_inventario
    WHERE p.disponible = 1
)
SELECT id_platillo,
       platillo,
       porciones_posibles AS max_unidades_vendibles,
       insumo AS insumo_cuello_de_botella,
       stock AS stock_disponible
FROM capacidad_insumo
WHERE rn = 1
ORDER BY max_unidades_vendibles ASC;

-- QA-A03: Rentabilidad teórica (Costo de receta vs Precio de venta) usando último costo de compra
SELECT '=== QA-A03: Margen bruto por platillo según última compra recibida ===' AS prueba;
WITH ultimo_costo_insumo AS (
    SELECT dc.id_inventario,
           dc.precio_unitario,
           ROW_NUMBER() OVER (
               PARTITION BY dc.id_inventario
               ORDER BY c.fecha_recepcion DESC, c.id_compra DESC
           ) AS rn
    FROM detalle_compras dc
    JOIN compras c ON c.id_compra = dc.id_compra
    WHERE c.estado = 'recibida'
)
SELECT p.id_platillo,
       p.nombre AS platillo,
       p.precio AS precio_venta,
       ROUND(SUM(r.cantidad * COALESCE(uc.precio_unitario, 0)), 2) AS costo_insumos,
       ROUND(p.precio - SUM(r.cantidad * COALESCE(uc.precio_unitario, 0)), 2) AS margen_bruto,
       ROUND(
           (p.precio - SUM(r.cantidad * COALESCE(uc.precio_unitario, 0))) * 100.0 / NULLIF(p.precio, 0),
           2
       ) AS margen_porcentaje
FROM platillos p
JOIN recetas r ON r.id_platillo = p.id_platillo
LEFT JOIN ultimo_costo_insumo uc
       ON uc.id_inventario = r.id_inventario AND uc.rn = 1
GROUP BY p.id_platillo, p.nombre, p.precio
ORDER BY margen_porcentaje DESC;

-- QA-A04: Verificación de uso de índices con EXPLAIN (Panel cocina y corte de caja)
SELECT '=== QA-A04: Planes de ejecución (EXPLAIN) ===' AS prueba;
EXPLAIN SELECT id_orden, folio, fecha_hora
FROM ordenes
WHERE estado = 'pendiente' AND tipo_orden = 'local';

EXPLAIN SELECT metodo_pago, SUM(monto)
FROM pagos
WHERE fecha_hora BETWEEN '2026-11-16 00:00:00' AND '2026-11-21 23:59:59'
GROUP BY metodo_pago;


-- ============================================================
-- NIVEL 4: PRUEBAS FUNCIONALES DE TRIGGERS Y STORED PROCEDURES
-- ============================================================

-- ------------------------------------------------------------
-- QA-T01: Descuento de stock multi-platillo + devolución exacta + idempotencia
-- ------------------------------------------------------------
SELECT '=== QA-T01: Triggers de inventario, cancelación e idempotencia ===' AS prueba;

CREATE TEMPORARY TABLE tmp_stock_antes AS
SELECT id_inventario, nombre, stock
FROM inventario
WHERE id_inventario IN (1, 4, 5, 8, 9, 10, 12);

INSERT INTO ordenes (folio, id_cliente, id_empleado, tipo_orden, estado, total)
VALUES ('O-TEST-0001', NULL, 4, 'local', 'preparando', 76.00);
SET @id_orden_t01 = LAST_INSERT_ID();

-- 2 Tacos de pastor (id 1) + 2 Tacos de carnitas (id 3)
INSERT INTO detalle_ordenes (id_orden, id_platillo, cantidad, precio_unitario, subtotal)
VALUES
    (@id_orden_t01, 1, 2, 18.00, 36.00),
    (@id_orden_t01, 3, 2, 20.00, 40.00);

-- Cancelar orden -> devuelve insumos
UPDATE ordenes SET estado = 'cancelado' WHERE id_orden = @id_orden_t01;

-- Segundo UPDATE a cancelado -> NO debe alterar el stock nuevamente
UPDATE ordenes SET estado = 'cancelado' WHERE id_orden = @id_orden_t01;

-- Validar que diferencia sea 0.000 en todos los insumos
SELECT i.id_inventario, i.nombre, a.stock AS inicial, i.stock AS final,
       (i.stock - a.stock) AS diferencia_esperada_cero
FROM inventario i
JOIN tmp_stock_antes a ON a.id_inventario = i.id_inventario;

-- Validar bitácora de auditoría
SELECT id_auditoria, usuario, tabla, accion, detalles
FROM auditoria
WHERE detalles LIKE '%O-TEST-0001%'
ORDER BY id_auditoria;

-- Limpieza QA-T01
DELETE FROM auditoria WHERE detalles LIKE '%O-TEST-0001%';
DELETE FROM ordenes WHERE id_orden = @id_orden_t01;
DROP TEMPORARY TABLE tmp_stock_antes;

-- ------------------------------------------------------------
-- QA-P01: Pago mixto (sp_registrar_pago) + generación de folio de venta
-- ------------------------------------------------------------
SELECT '=== QA-P01: Pago mixto y cierre automático de venta ===' AS prueba;

INSERT INTO ordenes (folio, id_cliente, id_empleado, tipo_orden, estado, total)
VALUES ('O-TEST-0002', NULL, 4, 'local', 'entregado', 250.00);
SET @id_orden_p01 = LAST_INSERT_ID();

-- Abono 1 (Efectivo)
CALL sp_registrar_pago(@id_orden_p01, 'efectivo', 100.00, 2, @saldo, @folio_v);
SELECT @saldo AS saldo_tras_abono_1, @folio_v AS folio_debe_ser_null;

-- Abono 2 (Transferencia)
CALL sp_registrar_pago(@id_orden_p01, 'transferencia', 50.00, 2, @saldo, @folio_v);
SELECT @saldo AS saldo_tras_abono_2, @folio_v AS folio_debe_ser_null;

-- Abono 3 (Tarjeta - liquida total)
CALL sp_registrar_pago(@id_orden_p01, 'tarjeta', 100.00, 2, @saldo, @folio_v);
SELECT @saldo AS saldo_final_cero, @folio_v AS folio_venta_generado;

-- Verificar registro en ventas y 3 registros en pagos
SELECT * FROM pagos WHERE id_orden = @id_orden_p01;
SELECT * FROM ventas WHERE id_orden = @id_orden_p01;

-- Limpieza QA-P01
DELETE FROM ventas WHERE id_orden = @id_orden_p01;
DELETE FROM pagos WHERE id_orden = @id_orden_p01;
DELETE FROM ordenes WHERE id_orden = @id_orden_p01;

-- ------------------------------------------------------------
-- QA-P02: Apertura y cierre de corte de caja (sp_cerrar_corte_caja)
-- ------------------------------------------------------------
SELECT '=== QA-P02: Cierre de corte de caja con arqueo ===' AS prueba;

INSERT INTO cortes_caja (id_empleado, fecha_apertura, fondo_inicial)
VALUES (2, '2026-11-16 09:00:00', 500.00);
SET @id_corte_p02 = LAST_INSERT_ID();

CALL sp_cerrar_corte_caja(@id_corte_p02, 1150.00, 'Arqueo QA automatizado', @esp, @dif);
SELECT id_corte_caja, fondo_inicial, total_efectivo, total_tarjeta,
       total_transferencia, total_ventas, efectivo_esperado,
       efectivo_contado, diferencia, fecha_cierre
FROM cortes_caja
WHERE id_corte_p02 = id_corte_caja;

-- Limpieza QA-P02
DELETE FROM cortes_caja WHERE id_corte_caja = @id_corte_p02;

-- ------------------------------------------------------------
-- QA-P03: Ejecución completa de los 7 reportes almacenados
-- ------------------------------------------------------------
SELECT '=== QA-P03: Batería de procedimientos de reporte ===' AS prueba;

CALL sp_reporte_resumen_dashboard(@vh, @ih, @vm, @im, @oa, @sb, @tm);
SELECT @vh AS ventas_hoy, @ih AS ingreso_hoy, @vm AS ventas_mes,
       @im AS ingreso_mes, @oa AS ordenes_activas,
       @sb AS insumos_stock_bajo, @tm AS ticket_mes;

CALL sp_reporte_ventas_periodo('2026-11-16', '2026-11-21');
CALL sp_reporte_top_platillos('2026-11-16', '2026-11-21', 5);
CALL sp_reporte_stock_bajo();
CALL sp_reporte_ventas_empleado('2026-11-16', '2026-11-21');
CALL sp_reporte_consumo_insumos('2026-11-16', '2026-11-16'); -- Frontera de 1 día
CALL sp_reporte_platillos_sin_venta('2026-11-16', '2026-11-21');


-- ============================================================
-- NIVEL 5: CASOS NEGATIVOS Y EXCEPCIONES (DESCOMENTAR UNO A UNO)
-- Cada sentencia debe abortar con error controlado (CHECK / 45000).
-- ============================================================
/*
-- QA-N01 (Trigger): Platillo con receta en orden 'linea' -> SQLSTATE 45000
INSERT INTO detalle_ordenes (id_orden, id_platillo, cantidad, precio_unitario, subtotal)
VALUES (11, 1, 1, 18.00, 18.00);

-- QA-N02 (Trigger): Stock insuficiente en frontera (Cilantro = 0.800 kg, pide 0.805 kg) -> SQLSTATE 45000.
INSERT INTO detalle_ordenes (id_orden, id_platillo, cantidad, precio_unitario, subtotal)
VALUES (13, 1, 161, 18.00, 2898.00);

-- QA-N03 (CHECK): Subtotal alterado manualmente -> Error 3819 (chk_detalle_subtotal)
INSERT INTO detalle_ordenes (id_orden, id_platillo, cantidad, precio_unitario, subtotal)
VALUES (13, 1, 2, 18.00, 10.00);

-- QA-N04 (CHECK): Correo sin formato válido -> Error 3819 (chk_clientes_email)
INSERT INTO clientes (nombre, telefono, email)
VALUES ('Usuario Inválido', '4490000000', 'correo_invalido');

-- QA-N05 (CHECK): Fecha de recepción anterior a fecha de compra -> Error 3819 (chk_compra_fechas)
INSERT INTO compras (folio, id_proveedor, id_empleado, estado, fecha_compra, fecha_recepcion, total)
VALUES ('C-ERR-01', 1, 1, 'recibida', '2026-11-20 12:00:00', '2026-11-20 08:00:00', 100.00);

-- QA-N06 (SP Pago): Cobrar una orden cancelada -> SQLSTATE 45000
CALL sp_registrar_pago(8, 'efectivo', 50.00, 2, @s, @f);

-- QA-N07 (SP Pago): Sobrepagar el saldo de una orden activa -> SQLSTATE 45000
CALL sp_registrar_pago(13, 'efectivo', 9999.00, 2, @s, @f);

-- QA-N08 (SP Corte): Efectivo contado negativo -> SQLSTATE 45000
CALL sp_cerrar_corte_caja(1, -50.00, 'Error', @e, @d);

-- QA-N09 (SP Reportes): Rango de fechas invertido -> SQLSTATE 45000
CALL sp_reporte_ventas_periodo('2026-11-25', '2026-11-16');
*/


-- ============================================================
-- NIVEL 6: MATRIZ DE PRUEBAS DE SEGURIDAD POR ROL (RBAC)
-- Iniciar sesión con cada usuario de 03_user_roles.sql para validar.
-- ============================================================
/*
-- [1] Sesión: mysql -u app_cocinero -p taqueria
SELECT * FROM ordenes WHERE estado = 'pendiente';              -- PASS (Permitido)
UPDATE ordenes SET estado = 'preparando' WHERE id_orden = 13;  -- PASS (Permitido)
UPDATE ordenes SET total = 0.00 WHERE id_orden = 13;           -- FAIL esperado (Solo columna estado)
DELETE FROM ordenes WHERE id_orden = 13;                       -- FAIL esperado (Sin DELETE)

-- [2] Sesión: mysql -u app_mesero -p taqueria
SELECT * FROM mesas;                                           -- PASS (Permitido)
UPDATE inventario SET stock = 999 WHERE id_inventario = 1;     -- FAIL esperado (Stock solo vía trigger)

-- [3] Sesión: mysql -u app_cajero -p taqueria
SELECT * FROM pagos;                                           -- PASS (Permitido)
INSERT INTO platillos (nombre, precio) VALUES ('Test', 10.00); -- FAIL esperado (Sin escritura en catálogo)
SELECT * FROM usuarios;                                        -- FAIL esperado (Sin acceso a credenciales)

-- [4] Sesión: mysql -u app_portal_cliente -p taqueria
SELECT * FROM v_catalogo_online;                               -- PASS (Permitido)
SELECT * FROM platillos;                                       -- FAIL esperado (Debe usar la vista)
INSERT INTO ventas (folio, id_orden, id_empleado, total)
VALUES ('V-HACK', 11, 2, 1.00);                                -- FAIL esperado (Sin acceso a ventas)

-- [5] Sesión: mysql -u app_auditor -p taqueria
SELECT * FROM auditoria LIMIT 10;                              -- PASS (Solo lectura global)
UPDATE auditoria SET accion = 'MODIFICADO';                    -- FAIL esperado (Inmutabilidad de bitácora)
*/




USE taqueria;

-- 1. Asegurar que exista el rol 'admin'
INSERT INTO roles (nombre, descripcion, nivel_acceso, activo)
VALUES ('admin', 'Administrador del sistema', 10, 1)
ON DUPLICATE KEY UPDATE
    descripcion = VALUES(descripcion),
    nivel_acceso = VALUES(nivel_acceso),
    activo = 1;

-- 2. Insertar el usuario 'admin' vinculado a un empleado existente
-- Contraseña: Admin1234!
INSERT INTO usuarios (username, password_hash, id_empleado, id_rol, activo)
SELECT
    'admin',
    '$2y$10$8K1p/a0dL1LXMw0v5G3e.e9qR5yZ6X7mN8oP9qR0sT1uV2wX3yZ4a',
    e.id_empleado,
    r.id_rol,
    1
FROM empleados e
CROSS JOIN roles r
WHERE r.nombre = 'admin'
ORDER BY e.id_empleado ASC
LIMIT 1
ON DUPLICATE KEY UPDATE
    password_hash = VALUES(password_hash),
    id_rol = VALUES(id_rol),
    activo = 1;


    USE taqueria;

INSERT INTO roles (nombre, descripcion, nivel_acceso, activo)
VALUES ('admin', 'Administrador del sistema', 10, 1)
ON DUPLICATE KEY UPDATE
    descripcion = VALUES(descripcion),
    nivel_acceso = VALUES(nivel_acceso),
    activo = 1;

SELECT * FROM roles WHERE nombre = 'admin';

USE taqueria;
SHOW TRIGGERS LIKE 'roles';
GRANT TRIGGER ON taqueria.* TO 'trigger_runner'@'localhost';
FLUSH PRIVILEGES;



--------------------------
INSERT INTO roles (nombre, descripcion, nivel_acceso, activo)
VALUES ('admin', 'Administrador del sistema', 10, 1)
ON DUPLICATE KEY UPDATE
    descripcion = VALUES(descripcion),
    nivel_acceso = VALUES(nivel_acceso),
    activo = 1;


USE taqueria;

GRANT SELECT, INSERT, TRIGGER ON taqueria.* TO 'trigger_runner'@'localhost';
FLUSH PRIVILEGES;
USE taqueria;

INSERT INTO roles (nombre, descripcion, nivel_acceso, activo)
VALUES ('admin', 'Administrador del sistema', 10, 1)
ON DUPLICATE KEY UPDATE
    descripcion = VALUES(descripcion),
    nivel_acceso = VALUES(nivel_acceso),
    activo = 1;

INSERT INTO usuarios (username, password_hash, id_empleado, id_rol, activo)
SELECT
    'admin',
    '$2y$10$8K1p/a0dL1LXMw0v5G3e.e9qR5yZ6X7mN8oP9qR0sT1uV2wX3yZ4a',
    e.id_empleado,
    r.id_rol,
    1
FROM empleados e
INNER JOIN roles r ON r.nombre = 'admin'
ORDER BY e.id_empleado ASC
LIMIT 1
ON DUPLICATE KEY UPDATE
    password_hash = VALUES(password_hash),
    id_rol = VALUES(id_rol),
    activo = 1;


USE taqueria;

INSERT IGNORE INTO roles (nombre, descripcion, nivel_acceso, activo) VALUES
('admin', 'Administrador general', 10, 1),
('mesero', 'Atención en salón y órdenes locales', 4, 1),
('cajero', 'Cobro de órdenes y cortes de caja', 5, 1),
('cocinero', 'Gestión de estados en cocina', 3, 1),
('auditor', 'Consulta de reportes y auditoría', 6, 1);

INSERT INTO usuarios (username, password_hash, id_empleado, id_rol, activo)
VALUES (
    'admin',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
    1,
    (SELECT id_rol FROM roles WHERE nombre = 'admin' LIMIT 1),
    1
);


USE taqueria;

INSERT IGNORE INTO roles (nombre, descripcion, nivel_acceso, activo)
VALUES ('admin', 'Administrador general', 10, 1);

DELETE FROM usuarios WHERE username = 'admin';

