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

INSERT INTO roles (nombre, descripcion, nivel_acceso, activo) VALUES
    ('admin',    'Administración total: usuarios, auditoría y respaldos', 10, 1),
    ('auditor',  'Solo lectura: bitácora, reportes y accesos fallidos',     7, 1),
    ('cajero',   'Cobros, ventas y corte de caja',                          5, 1),
    ('mesero',   'Toma de órdenes y control de mesas',                      3, 1),
    ('cocinero', 'Panel de cocina: avanza el estado de las órdenes',        2, 1)
AS nuevo
ON DUPLICATE KEY UPDATE
    descripcion  = nuevo.descripcion,
    nivel_acceso = nuevo.nivel_acceso;

SELECT id_rol, nombre, nivel_acceso, activo FROM roles ORDER BY nivel_acceso DESC;
