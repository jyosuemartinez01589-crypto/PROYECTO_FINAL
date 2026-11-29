-- ============================================================
-- TAQUERIA — 09_login_dashboards_backup.sql
-- Complementa 03_user_roles.sql con lo que necesitan el login,
-- los dashboards por rol y los respaldos:
--   1) Tabla login_intentos (bloqueo por intentos fallidos).
--   2) EXECUTE sobre los procedimientos de reportes/caja.
--   3) Procedimiento sp_cliente_mis_ordenes (portal del cliente).
--   4) Usuario app_backup para mysqldump.
-- Ejecutar como root, DESPUÉS de 05_procedures.sql y 08_roles_seed.sql.
-- En producción cambia las contraseñas (y las de config/).
-- ============================================================

USE taqueria;
SET NAMES utf8mb4;

-- ------------------------------------------------------------
-- 1) Intentos de inicio de sesión
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS login_intentos (
    id_intento    BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    identificador VARCHAR(120) NOT NULL,           -- usuario o correo (en minúsculas)
    ip            VARCHAR(45)  NOT NULL,
    exito         TINYINT(1)   NOT NULL DEFAULT 0,
    fecha_hora    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_intentos_ident (identificador, ip, fecha_hora),
    INDEX idx_login_intentos_fecha (fecha_hora)
);

-- app_login registra los intentos y limpia los viejos.
-- (app_admin y app_auditor ya cubren la tabla con sus permisos de base.)
GRANT SELECT, INSERT, DELETE ON taqueria.login_intentos TO 'app_login'@'localhost';

-- ------------------------------------------------------------
-- 2) EXECUTE sobre procedimientos (app_admin ya tiene ALL)
-- ------------------------------------------------------------
GRANT EXECUTE ON PROCEDURE taqueria.sp_reporte_resumen_dashboard TO 'app_auditor'@'localhost';
GRANT EXECUTE ON PROCEDURE taqueria.sp_reporte_ventas_periodo    TO 'app_auditor'@'localhost';
GRANT EXECUTE ON PROCEDURE taqueria.sp_reporte_top_platillos     TO 'app_auditor'@'localhost';
GRANT EXECUTE ON PROCEDURE taqueria.sp_reporte_stock_bajo        TO 'app_auditor'@'localhost';
GRANT EXECUTE ON PROCEDURE taqueria.sp_reporte_ventas_empleado   TO 'app_auditor'@'localhost';
GRANT EXECUTE ON PROCEDURE taqueria.sp_reporte_consumo_insumos   TO 'app_auditor'@'localhost';
GRANT EXECUTE ON PROCEDURE taqueria.sp_reporte_platillos_sin_venta TO 'app_auditor'@'localhost';

GRANT EXECUTE ON PROCEDURE taqueria.sp_registrar_pago     TO 'app_cajero'@'localhost';
GRANT EXECUTE ON PROCEDURE taqueria.sp_cerrar_corte_caja  TO 'app_cajero'@'localhost';

-- ------------------------------------------------------------
-- 3) Portal del cliente: solo ve SUS órdenes
--    (app_portal_cliente no tiene SELECT sobre ordenes; el
--    procedimiento corre con los permisos de su creador).
-- ------------------------------------------------------------
DROP PROCEDURE IF EXISTS sp_cliente_mis_ordenes;

DELIMITER $$
CREATE PROCEDURE sp_cliente_mis_ordenes(IN p_id_cliente INT UNSIGNED)
SQL SECURITY DEFINER
BEGIN
    SELECT folio, estado, total, fecha_hora
      FROM ordenes
     WHERE id_cliente = p_id_cliente
     ORDER BY fecha_hora DESC
     LIMIT 10;
END$$
DELIMITER ;

GRANT EXECUTE ON PROCEDURE taqueria.sp_cliente_mis_ordenes TO 'app_portal_cliente'@'localhost';

-- ------------------------------------------------------------
-- 4) Usuario de respaldos (mysqldump)
--    Mínimo necesario: leer tablas/vistas, triggers, eventos,
--    rutinas y bloquear tablas. Credenciales en
--    config/mysql-backup.cnf (copia del .example).
-- ------------------------------------------------------------
DROP USER IF EXISTS 'app_backup'@'localhost';
CREATE USER 'app_backup'@'localhost' IDENTIFIED BY 'B4ckup_Taqueria_2026!';

GRANT SELECT, SHOW VIEW, TRIGGER, EVENT, LOCK TABLES ON taqueria.* TO 'app_backup'@'localhost';
GRANT SHOW_ROUTINE ON *.* TO 'app_backup'@'localhost';

FLUSH PRIVILEGES;

SHOW GRANTS FOR 'app_backup'@'localhost';
SHOW GRANTS FOR 'app_login'@'localhost';

-- ============================================================
-- v2: nuevos procedimientos y sus permisos EXECUTE
-- (los procedimientos viven en 05_procedures.sql; este archivo va despues)
-- ============================================================
DROP PROCEDURE IF EXISTS sp_cliente_mis_pedidos;

DELIMITER $$
CREATE PROCEDURE sp_cliente_mis_pedidos(IN p_id_cliente INT UNSIGNED)
BEGIN
    SELECT
        o.id_orden,
        o.folio,
        o.estado,
        o.total,
        o.fecha_hora,
        pl.direccion_envio,
        pl.costo_envio,
        pl.metodo_pago,
        (SELECT GROUP_CONCAT(CONCAT(d.cantidad, ' x ', p.nombre) ORDER BY p.nombre SEPARATOR ', ')
           FROM detalle_ordenes d
           JOIN platillos p ON p.id_platillo = d.id_platillo
          WHERE d.id_orden = o.id_orden) AS resumen
    FROM ordenes o
    LEFT JOIN pedidos_en_linea pl ON pl.id_orden = o.id_orden
    WHERE o.id_cliente = p_id_cliente
    ORDER BY o.fecha_hora DESC
    LIMIT 30;
END$$
DELIMITER ;

GRANT EXECUTE ON PROCEDURE taqueria.sp_cliente_mis_pedidos    TO 'app_portal_cliente'@'localhost';
GRANT EXECUTE ON PROCEDURE taqueria.sp_siguiente_folio_orden  TO 'app_portal_cliente'@'localhost';
GRANT EXECUTE ON PROCEDURE taqueria.sp_siguiente_folio_orden  TO 'app_mesero'@'localhost';
GRANT EXECUTE ON PROCEDURE taqueria.sp_cancelar_orden         TO 'app_mesero'@'localhost';
GRANT EXECUTE ON PROCEDURE taqueria.sp_cancelar_orden         TO 'app_cajero'@'localhost';
GRANT EXECUTE ON PROCEDURE taqueria.sp_abrir_corte_caja       TO 'app_cajero'@'localhost';
GRANT EXECUTE ON PROCEDURE taqueria.sp_registrar_devolucion   TO 'app_cajero'@'localhost';
GRANT EXECUTE ON PROCEDURE taqueria.sp_reporte_inversion_ingredientes TO 'app_auditor'@'localhost';
GRANT EXECUTE ON PROCEDURE taqueria.sp_reporte_pago_empleados         TO 'app_auditor'@'localhost';
GRANT EXECUTE ON PROCEDURE taqueria.sp_reporte_gastos_generales       TO 'app_auditor'@'localhost';
GRANT EXECUTE ON PROCEDURE taqueria.sp_reporte_ganancia_neta          TO 'app_auditor'@'localhost';

FLUSH PRIVILEGES;
