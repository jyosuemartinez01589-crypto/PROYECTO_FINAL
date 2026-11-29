-- ============================================================
-- TAQUERIA — 03_users_roles.sql
-- Crea los usuarios de MySQL y sus privilegios diferenciados.
-- Ejecutar como root (único momento en que se usa root).
-- Orden de carga: 01_schema.sql -> seed -> triggers -> este archivo.
-- ============================================================

-- 1) Eliminar si existían (entorno de desarrollo)DRO
DROP USER IF EXISTS 'app_login'@'localhost';
DROP USER IF EXISTS 'app_admin'@'localhost';
DROP USER IF EXISTS 'app_mesero'@'localhost';
DROP USER IF EXISTS 'app_cajero'@'localhost';
DROP USER IF EXISTS 'app_cocinero'@'localhost';
DROP USER IF EXISTS 'app_auditor'@'localhost';
DROP USER IF EXISTS 'app_portal_cliente'@'localhost';
DROP USER IF EXISTS 'trigger_runner'@'localhost';

-- 2) Crear usuarios con contraseña fuerte
-- En producción: usa variables de entorno, NUNCA hardcodees en el repo.
CREATE USER 'app_login'@'localhost'
    IDENTIFIED BY 'L0g1n_Taqueria_2026!';
CREATE USER 'app_admin'@'localhost'
    IDENTIFIED BY 'Adm1n_Taqueria_2026!';
CREATE USER 'app_mesero'@'localhost'
    IDENTIFIED BY 'Mes3r0_Taqueria_2026!';
CREATE USER 'app_cajero'@'localhost'
    IDENTIFIED BY 'Caj4_Taqueria_2026!';
CREATE USER 'app_cocinero'@'localhost'
    IDENTIFIED BY 'C0c1n4_Taqueria_2026!';
CREATE USER 'app_auditor'@'localhost'
    IDENTIFIED BY 'Aud1t_Taqueria_2026!';
CREATE USER 'app_portal_cliente'@'localhost'
    IDENTIFIED BY 'Cl13nt3_Taqueria_2026!';
CREATE USER 'trigger_runner'@'localhost'
    IDENTIFIED BY 'Tr1gg3r_Taqueria_2026!';

-- 3) Vista pública para el portal (debe existir antes del GRANT)
-- v2: ademas del precio, expone cuantas porciones se pueden preparar con el
-- inventario actual (el portal nunca lee inventario directamente).
CREATE OR REPLACE VIEW taqueria.v_catalogo_online AS
SELECT
    p.id_platillo,
    p.nombre,
    p.precio,
    COALESCE((
        SELECT FLOOR(MIN(i.stock / r.cantidad))
        FROM taqueria.recetas AS r
        JOIN taqueria.inventario AS i ON i.id_inventario = r.id_inventario
        WHERE r.id_platillo = p.id_platillo
    ), 0) AS porciones_disponibles
FROM taqueria.platillos AS p
WHERE p.disponible = 1;

-- 4) app_admin: control total sobre su base
GRANT ALL PRIVILEGES ON taqueria.* TO 'app_admin'@'localhost';

-- 5) app_mesero: toma órdenes locales y libera/ocupa mesas.
--    El descuento de inventario lo hace el trigger (con los
--    privilegios de su definer), por eso no se da acceso a inventario.
GRANT SELECT, INSERT, UPDATE ON taqueria.ordenes
    TO 'app_mesero'@'localhost';
GRANT SELECT, INSERT, UPDATE ON taqueria.detalle_ordenes
    TO 'app_mesero'@'localhost';
GRANT SELECT, INSERT ON taqueria.pedidos_locales
    TO 'app_mesero'@'localhost';
GRANT SELECT, UPDATE ON taqueria.mesas
    TO 'app_mesero'@'localhost';
GRANT SELECT ON taqueria.platillos
    TO 'app_mesero'@'localhost';
GRANT SELECT ON taqueria.clientes
    TO 'app_mesero'@'localhost';

-- 6) app_cajero: solo cobra y hace corte de caja, no modifica catálogo
GRANT SELECT, UPDATE ON taqueria.ordenes
    TO 'app_cajero'@'localhost';
GRANT SELECT ON taqueria.detalle_ordenes
    TO 'app_cajero'@'localhost';
GRANT SELECT, INSERT ON taqueria.pagos
    TO 'app_cajero'@'localhost';
GRANT SELECT, INSERT ON taqueria.ventas
    TO 'app_cajero'@'localhost';
GRANT SELECT, INSERT, UPDATE ON taqueria.cortes_caja
    TO 'app_cajero'@'localhost';
GRANT SELECT ON taqueria.platillos
    TO 'app_cajero'@'localhost';

-- 7) app_cocinero: panel de cocina, solo puede cambiar el estado
GRANT SELECT ON taqueria.ordenes
    TO 'app_cocinero'@'localhost';
GRANT UPDATE (estado) ON taqueria.ordenes
    TO 'app_cocinero'@'localhost';
GRANT SELECT ON taqueria.detalle_ordenes
    TO 'app_cocinero'@'localhost';
GRANT SELECT ON taqueria.platillos
    TO 'app_cocinero'@'localhost';

-- 8) app_auditor: solo lectura, sin escritura
GRANT SELECT ON taqueria.* TO 'app_auditor'@'localhost';

-- 9) app_portal_cliente: ve la vista pública y crea pedidos en línea.
--    No recibe INSERT en pagos ni ventas: eso lo registra el cajero.
GRANT SELECT ON taqueria.v_catalogo_online
    TO 'app_portal_cliente'@'localhost';
GRANT INSERT ON taqueria.clientes
    TO 'app_portal_cliente'@'localhost';
GRANT INSERT ON taqueria.ordenes
    TO 'app_portal_cliente'@'localhost';
GRANT INSERT ON taqueria.detalle_ordenes
    TO 'app_portal_cliente'@'localhost';
GRANT INSERT ON taqueria.pedidos_en_linea
    TO 'app_portal_cliente'@'localhost';

-- 10) app_login: solo verifica credenciales antes de elegir el rol.
--     Es la única cuenta que lee password_hash; nada más.
GRANT SELECT ON taqueria.usuarios
    TO 'app_login'@'localhost';
GRANT SELECT ON taqueria.roles
    TO 'app_login'@'localhost';
GRANT SELECT (id_cliente, nombre, email, password_hash)
    ON taqueria.clientes
    TO 'app_login'@'localhost';

-- 11) trigger_runner: tiene DEFINER de los triggers para 
-- validar/descontar/devolver stock y escribir en auditoria.
GRANT SELECT, UPDATE ON taqueria.inventario 
    TO 'trigger_runner'@'localhost';
GRANT SELECT ON taqueria.recetas 
    TO 'trigger_runner'@'localhost';
GRANT SELECT ON taqueria.ordenes 
    TO 'trigger_runner'@'localhost';
GRANT SELECT ON taqueria.detalle_ordenes 
    TO 'trigger_runner'@'localhost';
GRANT SELECT ON taqueria.platillos 
    TO 'trigger_runner'@'localhost';
GRANT INSERT ON taqueria.auditoria 
    TO 'trigger_runner'@'localhost';

-- 11b) v2: permisos para actividades por rol, cobros, cancelaciones,
--      devoluciones, cocina (quien tomo el pedido) y compras.
--      Los EXECUTE de los procedimientos nuevos estan en 09_login_dashboards_backup.sql.

-- El personal consulta que actividades tiene su rol (rol_actividades).
GRANT SELECT ON taqueria.roles           TO 'app_mesero'@'localhost', 'app_cajero'@'localhost', 'app_cocinero'@'localhost';
GRANT SELECT ON taqueria.actividades     TO 'app_mesero'@'localhost', 'app_cajero'@'localhost', 'app_cocinero'@'localhost';
GRANT SELECT ON taqueria.rol_actividades TO 'app_mesero'@'localhost', 'app_cajero'@'localhost', 'app_cocinero'@'localhost';

-- Cajero: lista de cobros (ordenes + detalle + mesa/cliente), pagos, ventas,
-- cortes y devoluciones. Solo columnas de nombre de clientes y empleados.
GRANT SELECT ON taqueria.ordenes          TO 'app_cajero'@'localhost';
GRANT SELECT ON taqueria.detalle_ordenes  TO 'app_cajero'@'localhost';
GRANT SELECT ON taqueria.platillos        TO 'app_cajero'@'localhost';
GRANT SELECT ON taqueria.pedidos_locales  TO 'app_cajero'@'localhost';
GRANT SELECT ON taqueria.pedidos_en_linea TO 'app_cajero'@'localhost';
GRANT SELECT ON taqueria.mesas            TO 'app_cajero'@'localhost';
GRANT SELECT ON taqueria.pagos            TO 'app_cajero'@'localhost';
GRANT SELECT ON taqueria.ventas           TO 'app_cajero'@'localhost';
GRANT SELECT ON taqueria.cortes_caja      TO 'app_cajero'@'localhost';
GRANT SELECT ON taqueria.devoluciones     TO 'app_cajero'@'localhost';
GRANT SELECT (id_cliente, nombre)         ON taqueria.clientes  TO 'app_cajero'@'localhost';
GRANT SELECT (id_empleado, nombre, puesto) ON taqueria.empleados TO 'app_cajero'@'localhost';

-- Cocinero: ve quien tomo cada pedido (mesero o cliente en linea) y la mesa.
GRANT SELECT (id_empleado, nombre, puesto) ON taqueria.empleados TO 'app_cocinero'@'localhost';
GRANT SELECT (id_cliente, nombre)         ON taqueria.clientes  TO 'app_cocinero'@'localhost';
GRANT SELECT ON taqueria.pedidos_locales  TO 'app_cocinero'@'localhost';
GRANT SELECT ON taqueria.mesas            TO 'app_cocinero'@'localhost';

-- Mesero: lee el nombre del cliente al asignarlo a un pedido y su mesa.
GRANT SELECT ON taqueria.pedidos_locales  TO 'app_mesero'@'localhost';
GRANT SELECT (id_cliente, nombre)         ON taqueria.clientes  TO 'app_mesero'@'localhost';

-- El mesero ve cuantas porciones hay de cada platillo (la vista no expone inventario).
GRANT SELECT ON taqueria.v_catalogo_online TO 'app_mesero'@'localhost';

-- Los triggers de compras leen los renglones de la compra.
GRANT SELECT ON taqueria.detalle_compras  TO 'trigger_runner'@'localhost';

GRANT SELECT, TRIGGER ON taqueria.* TO 'trigger_runner'@'localhost';

-- 12) Aplicar cambios
FLUSH PRIVILEGES;

-- 13) Verificación
SHOW GRANTS FOR 'app_cajero'@'localhost';
SHOW GRANTS FOR 'app_auditor'@'localhost';
SHOW GRANTS FOR 'app_login'@'localhost';