-- ============================================================
-- TAQUERIA — 08_roles_seed.sql
-- Carga los roles del sistema. Los nombres DEBEN coincidir con
-- las claves de conectarSegunRol() (config/database.php) y con
-- los dashboards de modules/dashboards/<rol>.php.
-- Es repetible: si el rol ya existe, solo actualiza descripción y nivel.
-- Orden de carga: ... -> 07_triggers_auditoria.sql -> este archivo.
-- Después crea los usuarios con:  php utilities/02_crear_usuarios_iniciales.php
-- ============================================================

USE taqueria;
SET NAMES utf8mb4;

INSERT INTO roles (nombre, descripcion, nivel_acceso, perfil_bd, activo) VALUES
    ('admin',    'Administración total: usuarios, auditoría y respaldos', 10, 'admin', 1),
    ('auditor',  'Solo lectura: bitácora, reportes y accesos fallidos',     7, 'auditor', 1),
    ('cajero',   'Cobros, ventas y corte de caja',                          5, 'cajero', 1),
    ('mesero',   'Toma de órdenes y control de mesas',                      3, 'mesero', 1),
    ('cocinero', 'Panel de cocina: avanza el estado de las órdenes',        2, 'cocinero', 1)
ON DUPLICATE KEY UPDATE
    descripcion  = VALUES(descripcion),
    nivel_acceso = VALUES(nivel_acceso),
    perfil_bd    = VALUES(perfil_bd);
SELECT id_rol, nombre, nivel_acceso, perfil_bd, activo FROM roles ORDER BY nivel_acceso DESC;

-- ============================================================
-- ACTIVIDADES (catalogo) y actividades por rol
-- El admin puede cambiarlas despues desde la app (Roles y actividades).
-- Es repetible: el catalogo se actualiza y las asignaciones no se duplican.
-- ============================================================
INSERT INTO actividades (codigo, nombre, descripcion, perfiles) VALUES
    ('usuarios.gestionar', 'Usuarios y empleados', 'Alta de empleados y cuentas, bajas y reactivaciones', 'admin'),
    ('roles.gestionar', 'Roles y actividades', 'Dar de alta roles y asignarles actividades', 'admin'),
    ('auditoria.ver', 'Bitácora de auditoría', 'Consultar quién hizo qué en el sistema', 'admin,auditor'),
    ('respaldos.gestionar', 'Respaldos', 'Generar y descargar respaldos de la base', 'admin'),
    ('ventas.ver', 'Historial de ventas', 'Consultar las ventas cobradas', 'admin,auditor,cajero'),
    ('compras.gestionar', 'Compras a proveedores', 'Registrar compras y marcarlas como recibidas', 'admin'),
    ('gastos.registrar', 'Gastos generales', 'Registrar gastos (renta, servicios, mantenimiento)', 'admin'),
    ('nomina.registrar', 'Pago de empleados', 'Registrar los pagos de nómina', 'admin'),
    ('finanzas.ver', 'Finanzas', 'Inversión en ingredientes, pago de empleados, gastos y ganancia neta', 'admin,auditor'),
    ('cobros.registrar', 'Cobros en caja', 'Cobrar los pedidos del local y las entregas en línea', 'admin,cajero'),
    ('corte.hacer', 'Cortes de caja', 'Abrir y cerrar el corte de caja', 'admin,cajero'),
    ('devoluciones.registrar', 'Devoluciones', 'Reembolsar lo que ya se cobró', 'admin,cajero'),
    ('ordenes.cancelar', 'Cancelar pedidos propios', 'Cancelar los pedidos pendientes que uno mismo tomó', 'admin,cajero,mesero'),
    ('ordenes.cancelar_todas', 'Cancelar cualquier pedido', 'Cancelar cualquier pedido que aún no se cobra', 'admin,cajero'),
    ('ordenes.crear', 'Dar de alta pedidos', 'Tomar pedidos del local', 'admin,mesero'),
    ('mesas.gestionar', 'Control de mesas', 'Ocupar y liberar mesas', 'admin,mesero'),
    ('cocina.preparar', 'Panel de cocina', 'Avanzar el estado de los pedidos', 'admin,cocinero'),
    ('cocina.ver_responsable', 'Ver quién tomó el pedido', 'Mostrar en cocina quién hizo cada pedido', 'admin,cocinero')
ON DUPLICATE KEY UPDATE
    nombre      = VALUES(nombre),
    descripcion = VALUES(descripcion),
    perfiles    = VALUES(perfiles);

INSERT IGNORE INTO rol_actividades (id_rol, id_actividad)
SELECT r.id_rol, a.id_actividad
FROM (
    SELECT 'admin' AS rol, 'usuarios.gestionar' AS actividad
    UNION ALL
    SELECT 'admin' AS rol, 'roles.gestionar' AS actividad
    UNION ALL
    SELECT 'admin' AS rol, 'auditoria.ver' AS actividad
    UNION ALL
    SELECT 'admin' AS rol, 'respaldos.gestionar' AS actividad
    UNION ALL
    SELECT 'admin' AS rol, 'ventas.ver' AS actividad
    UNION ALL
    SELECT 'admin' AS rol, 'compras.gestionar' AS actividad
    UNION ALL
    SELECT 'admin' AS rol, 'gastos.registrar' AS actividad
    UNION ALL
    SELECT 'admin' AS rol, 'nomina.registrar' AS actividad
    UNION ALL
    SELECT 'admin' AS rol, 'finanzas.ver' AS actividad
    UNION ALL
    SELECT 'admin' AS rol, 'cobros.registrar' AS actividad
    UNION ALL
    SELECT 'admin' AS rol, 'corte.hacer' AS actividad
    UNION ALL
    SELECT 'admin' AS rol, 'devoluciones.registrar' AS actividad
    UNION ALL
    SELECT 'admin' AS rol, 'ordenes.cancelar' AS actividad
    UNION ALL
    SELECT 'admin' AS rol, 'ordenes.cancelar_todas' AS actividad
    UNION ALL
    SELECT 'admin' AS rol, 'ordenes.crear' AS actividad
    UNION ALL
    SELECT 'admin' AS rol, 'mesas.gestionar' AS actividad
    UNION ALL
    SELECT 'admin' AS rol, 'cocina.preparar' AS actividad
    UNION ALL
    SELECT 'admin' AS rol, 'cocina.ver_responsable' AS actividad
    UNION ALL
    SELECT 'auditor' AS rol, 'auditoria.ver' AS actividad
    UNION ALL
    SELECT 'auditor' AS rol, 'ventas.ver' AS actividad
    UNION ALL
    SELECT 'auditor' AS rol, 'finanzas.ver' AS actividad
    UNION ALL
    SELECT 'cajero' AS rol, 'ventas.ver' AS actividad
    UNION ALL
    SELECT 'cajero' AS rol, 'cobros.registrar' AS actividad
    UNION ALL
    SELECT 'cajero' AS rol, 'corte.hacer' AS actividad
    UNION ALL
    SELECT 'cajero' AS rol, 'devoluciones.registrar' AS actividad
    UNION ALL
    SELECT 'cajero' AS rol, 'ordenes.cancelar' AS actividad
    UNION ALL
    SELECT 'cajero' AS rol, 'ordenes.cancelar_todas' AS actividad
    UNION ALL
    SELECT 'mesero' AS rol, 'ordenes.crear' AS actividad
    UNION ALL
    SELECT 'mesero' AS rol, 'ordenes.cancelar' AS actividad
    UNION ALL
    SELECT 'mesero' AS rol, 'mesas.gestionar' AS actividad
    UNION ALL
    SELECT 'cocinero' AS rol, 'cocina.preparar' AS actividad
    UNION ALL
    SELECT 'cocinero' AS rol, 'cocina.ver_responsable' AS actividad
) AS m
JOIN roles r ON r.nombre = m.rol
JOIN actividades a ON a.codigo = m.actividad;

SELECT r.nombre AS rol, COUNT(*) AS actividades
FROM rol_actividades ra JOIN roles r ON r.id_rol = ra.id_rol
GROUP BY r.nombre ORDER BY actividades DESC;

