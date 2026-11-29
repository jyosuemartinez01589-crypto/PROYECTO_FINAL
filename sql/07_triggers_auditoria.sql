-- ============================================================
-- TAQUERIA — 07_triggers_auditoria.sql
-- Guardar en UTF-8.
-- Llena la tabla auditoria con TODO cambio (INSERT / UPDATE / DELETE)
-- en las tablas del sistema, usando triggers AFTER.
--
-- Orden de carga: 01_schema -> 02_seed -> 03_user_roles -> 04_triggers
--                 -> este archivo.
-- (03 debe ir antes porque crea al usuario trigger_runner, que es el
--  DEFINER de estos triggers; trigger_runner solo necesita INSERT en
--  auditoria, que ya le da 03_user_roles.sql.)
--
-- Tablas v2: tambien auditan gastos, pagos_nomina, devoluciones, actividades
-- y rol_actividades (los roles y sus actividades los administra el admin).
--
-- Reglas de este archivo:
--  * usuario = USER() (quien realmente se conecto). CURRENT_USER()
--    dentro de un trigger devuelve el DEFINER, o sea siempre
--    trigger_runner, y eso inutiliza la bitacora.
--  * Si la aplicacion hace  SET @usuario_app = 'username';  despues de
--    conectarse, ese nombre se agrega al registro.
--  * En los UPDATE solo se registran las columnas que cambiaron
--    (comparacion NULL-safe con <=>); si no cambio nada, no se escribe.
--  * password_hash NUNCA se guarda en la bitacora, solo "[oculto]".
--  * El INSERT de detalle_ordenes no se repite aqui: ya lo audita
--    trg_detalle_ordenes_ai_auditoria en 04_triggers.sql.
--  * Limitacion de MySQL: los cambios hechos por acciones en cascada
--    de una FK (ON DELETE CASCADE / SET NULL / ON UPDATE CASCADE) NO
--    activan triggers, por lo tanto no quedan en auditoria.
-- ============================================================

USE taqueria;
SET NAMES utf8mb4;


-- ------------------------------------------------------------
-- proveedores
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_proveedores_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_proveedores_ai
AFTER INSERT ON proveedores
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'proveedores',
        'INSERT',
        LEFT(CONCAT(CONCAT('id_proveedor=', NEW.id_proveedor), ' | ',
            CONCAT('nombre=', IFNULL(NEW.nombre, 'NULL')), ' | ',
            CONCAT('telefono=', IFNULL(NEW.telefono, 'NULL')), ' | ',
            CONCAT('direccion=', IFNULL(NEW.direccion, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_proveedores_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_proveedores_au
AFTER UPDATE ON proveedores
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.nombre <=> NEW.nombre) THEN
        SET v_cambios = CONCAT(v_cambios, 'nombre: ', IFNULL(OLD.nombre, 'NULL'), ' -> ', IFNULL(NEW.nombre, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.telefono <=> NEW.telefono) THEN
        SET v_cambios = CONCAT(v_cambios, 'telefono: ', IFNULL(OLD.telefono, 'NULL'), ' -> ', IFNULL(NEW.telefono, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.direccion <=> NEW.direccion) THEN
        SET v_cambios = CONCAT(v_cambios, 'direccion: ', IFNULL(OLD.direccion, 'NULL'), ' -> ', IFNULL(NEW.direccion, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'proveedores',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_proveedor=', NEW.id_proveedor), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_proveedores_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_proveedores_ad
AFTER DELETE ON proveedores
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'proveedores',
        'DELETE',
        LEFT(CONCAT(CONCAT('id_proveedor=', OLD.id_proveedor), ' | ',
            CONCAT('nombre=', IFNULL(OLD.nombre, 'NULL')), ' | ',
            CONCAT('telefono=', IFNULL(OLD.telefono, 'NULL')), ' | ',
            CONCAT('direccion=', IFNULL(OLD.direccion, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- inventario
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_inventario_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_inventario_ai
AFTER INSERT ON inventario
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'inventario',
        'INSERT',
        LEFT(CONCAT(CONCAT('id_inventario=', NEW.id_inventario), ' | ',
            CONCAT('nombre=', IFNULL(NEW.nombre, 'NULL')), ' | ',
            CONCAT('stock=', IFNULL(NEW.stock, 'NULL')), ' | ',
            CONCAT('stock_minimo=', IFNULL(NEW.stock_minimo, 'NULL')), ' | ',
            CONCAT('unidad_medida=', IFNULL(NEW.unidad_medida, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_inventario_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_inventario_au
AFTER UPDATE ON inventario
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.nombre <=> NEW.nombre) THEN
        SET v_cambios = CONCAT(v_cambios, 'nombre: ', IFNULL(OLD.nombre, 'NULL'), ' -> ', IFNULL(NEW.nombre, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.stock <=> NEW.stock) THEN
        SET v_cambios = CONCAT(v_cambios, 'stock: ', IFNULL(OLD.stock, 'NULL'), ' -> ', IFNULL(NEW.stock, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.stock_minimo <=> NEW.stock_minimo) THEN
        SET v_cambios = CONCAT(v_cambios, 'stock_minimo: ', IFNULL(OLD.stock_minimo, 'NULL'), ' -> ', IFNULL(NEW.stock_minimo, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.unidad_medida <=> NEW.unidad_medida) THEN
        SET v_cambios = CONCAT(v_cambios, 'unidad_medida: ', IFNULL(OLD.unidad_medida, 'NULL'), ' -> ', IFNULL(NEW.unidad_medida, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'inventario',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_inventario=', NEW.id_inventario), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_inventario_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_inventario_ad
AFTER DELETE ON inventario
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'inventario',
        'DELETE',
        LEFT(CONCAT(CONCAT('id_inventario=', OLD.id_inventario), ' | ',
            CONCAT('nombre=', IFNULL(OLD.nombre, 'NULL')), ' | ',
            CONCAT('stock=', IFNULL(OLD.stock, 'NULL')), ' | ',
            CONCAT('stock_minimo=', IFNULL(OLD.stock_minimo, 'NULL')), ' | ',
            CONCAT('unidad_medida=', IFNULL(OLD.unidad_medida, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- platillos
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_platillos_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_platillos_ai
AFTER INSERT ON platillos
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'platillos',
        'INSERT',
        LEFT(CONCAT(CONCAT('id_platillo=', NEW.id_platillo), ' | ',
            CONCAT('nombre=', IFNULL(NEW.nombre, 'NULL')), ' | ',
            CONCAT('precio=', IFNULL(NEW.precio, 'NULL')), ' | ',
            CONCAT('disponible=', IFNULL(NEW.disponible, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_platillos_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_platillos_au
AFTER UPDATE ON platillos
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.nombre <=> NEW.nombre) THEN
        SET v_cambios = CONCAT(v_cambios, 'nombre: ', IFNULL(OLD.nombre, 'NULL'), ' -> ', IFNULL(NEW.nombre, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.precio <=> NEW.precio) THEN
        SET v_cambios = CONCAT(v_cambios, 'precio: ', IFNULL(OLD.precio, 'NULL'), ' -> ', IFNULL(NEW.precio, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.disponible <=> NEW.disponible) THEN
        SET v_cambios = CONCAT(v_cambios, 'disponible: ', IFNULL(OLD.disponible, 'NULL'), ' -> ', IFNULL(NEW.disponible, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'platillos',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_platillo=', NEW.id_platillo), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_platillos_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_platillos_ad
AFTER DELETE ON platillos
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'platillos',
        'DELETE',
        LEFT(CONCAT(CONCAT('id_platillo=', OLD.id_platillo), ' | ',
            CONCAT('nombre=', IFNULL(OLD.nombre, 'NULL')), ' | ',
            CONCAT('precio=', IFNULL(OLD.precio, 'NULL')), ' | ',
            CONCAT('disponible=', IFNULL(OLD.disponible, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- recetas
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_recetas_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_recetas_ai
AFTER INSERT ON recetas
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'recetas',
        'INSERT',
        LEFT(CONCAT(CONCAT('id_receta=', NEW.id_receta), ' | ',
            CONCAT('id_platillo=', IFNULL(NEW.id_platillo, 'NULL')), ' | ',
            CONCAT('id_inventario=', IFNULL(NEW.id_inventario, 'NULL')), ' | ',
            CONCAT('cantidad=', IFNULL(NEW.cantidad, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_recetas_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_recetas_au
AFTER UPDATE ON recetas
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.id_platillo <=> NEW.id_platillo) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_platillo: ', IFNULL(OLD.id_platillo, 'NULL'), ' -> ', IFNULL(NEW.id_platillo, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.id_inventario <=> NEW.id_inventario) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_inventario: ', IFNULL(OLD.id_inventario, 'NULL'), ' -> ', IFNULL(NEW.id_inventario, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.cantidad <=> NEW.cantidad) THEN
        SET v_cambios = CONCAT(v_cambios, 'cantidad: ', IFNULL(OLD.cantidad, 'NULL'), ' -> ', IFNULL(NEW.cantidad, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'recetas',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_receta=', NEW.id_receta), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_recetas_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_recetas_ad
AFTER DELETE ON recetas
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'recetas',
        'DELETE',
        LEFT(CONCAT(CONCAT('id_receta=', OLD.id_receta), ' | ',
            CONCAT('id_platillo=', IFNULL(OLD.id_platillo, 'NULL')), ' | ',
            CONCAT('id_inventario=', IFNULL(OLD.id_inventario, 'NULL')), ' | ',
            CONCAT('cantidad=', IFNULL(OLD.cantidad, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- mesas
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_mesas_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_mesas_ai
AFTER INSERT ON mesas
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'mesas',
        'INSERT',
        LEFT(CONCAT(CONCAT('id_mesa=', NEW.id_mesa), ' | ',
            CONCAT('numero=', IFNULL(NEW.numero, 'NULL')), ' | ',
            CONCAT('estado=', IFNULL(NEW.estado, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_mesas_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_mesas_au
AFTER UPDATE ON mesas
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.numero <=> NEW.numero) THEN
        SET v_cambios = CONCAT(v_cambios, 'numero: ', IFNULL(OLD.numero, 'NULL'), ' -> ', IFNULL(NEW.numero, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.estado <=> NEW.estado) THEN
        SET v_cambios = CONCAT(v_cambios, 'estado: ', IFNULL(OLD.estado, 'NULL'), ' -> ', IFNULL(NEW.estado, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'mesas',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_mesa=', NEW.id_mesa), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_mesas_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_mesas_ad
AFTER DELETE ON mesas
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'mesas',
        'DELETE',
        LEFT(CONCAT(CONCAT('id_mesa=', OLD.id_mesa), ' | ',
            CONCAT('numero=', IFNULL(OLD.numero, 'NULL')), ' | ',
            CONCAT('estado=', IFNULL(OLD.estado, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- empleados
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_empleados_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_empleados_ai
AFTER INSERT ON empleados
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'empleados',
        'INSERT',
        LEFT(CONCAT(CONCAT('id_empleado=', NEW.id_empleado), ' | ',
            CONCAT('nombre=', IFNULL(NEW.nombre, 'NULL')), ' | ',
            CONCAT('telefono=', IFNULL(NEW.telefono, 'NULL')), ' | ',
            CONCAT('puesto=', IFNULL(NEW.puesto, 'NULL')), ' | ',
            CONCAT('hora_entrada=', IFNULL(NEW.hora_entrada, 'NULL')), ' | ',
            CONCAT('hora_salida=', IFNULL(NEW.hora_salida, 'NULL')), ' | ',
            CONCAT('salario=', IFNULL(NEW.salario, 'NULL')), ' | ',
            CONCAT('activo=', IFNULL(NEW.activo, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_empleados_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_empleados_au
AFTER UPDATE ON empleados
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.nombre <=> NEW.nombre) THEN
        SET v_cambios = CONCAT(v_cambios, 'nombre: ', IFNULL(OLD.nombre, 'NULL'), ' -> ', IFNULL(NEW.nombre, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.telefono <=> NEW.telefono) THEN
        SET v_cambios = CONCAT(v_cambios, 'telefono: ', IFNULL(OLD.telefono, 'NULL'), ' -> ', IFNULL(NEW.telefono, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.puesto <=> NEW.puesto) THEN
        SET v_cambios = CONCAT(v_cambios, 'puesto: ', IFNULL(OLD.puesto, 'NULL'), ' -> ', IFNULL(NEW.puesto, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.hora_entrada <=> NEW.hora_entrada) THEN
        SET v_cambios = CONCAT(v_cambios, 'hora_entrada: ', IFNULL(OLD.hora_entrada, 'NULL'), ' -> ', IFNULL(NEW.hora_entrada, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.hora_salida <=> NEW.hora_salida) THEN
        SET v_cambios = CONCAT(v_cambios, 'hora_salida: ', IFNULL(OLD.hora_salida, 'NULL'), ' -> ', IFNULL(NEW.hora_salida, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.salario <=> NEW.salario) THEN
        SET v_cambios = CONCAT(v_cambios, 'salario: ', IFNULL(OLD.salario, 'NULL'), ' -> ', IFNULL(NEW.salario, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.activo <=> NEW.activo) THEN
        SET v_cambios = CONCAT(v_cambios, 'activo: ', IFNULL(OLD.activo, 'NULL'), ' -> ', IFNULL(NEW.activo, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'empleados',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_empleado=', NEW.id_empleado), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_empleados_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_empleados_ad
AFTER DELETE ON empleados
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'empleados',
        'DELETE',
        LEFT(CONCAT(CONCAT('id_empleado=', OLD.id_empleado), ' | ',
            CONCAT('nombre=', IFNULL(OLD.nombre, 'NULL')), ' | ',
            CONCAT('telefono=', IFNULL(OLD.telefono, 'NULL')), ' | ',
            CONCAT('puesto=', IFNULL(OLD.puesto, 'NULL')), ' | ',
            CONCAT('hora_entrada=', IFNULL(OLD.hora_entrada, 'NULL')), ' | ',
            CONCAT('hora_salida=', IFNULL(OLD.hora_salida, 'NULL')), ' | ',
            CONCAT('salario=', IFNULL(OLD.salario, 'NULL')), ' | ',
            CONCAT('activo=', IFNULL(OLD.activo, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- clientes
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_clientes_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_clientes_ai
AFTER INSERT ON clientes
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'clientes',
        'INSERT',
        LEFT(CONCAT(CONCAT('id_cliente=', NEW.id_cliente), ' | ',
            CONCAT('nombre=', IFNULL(NEW.nombre, 'NULL')), ' | ',
            CONCAT('telefono=', IFNULL(NEW.telefono, 'NULL')), ' | ',
            CONCAT('email=', IFNULL(NEW.email, 'NULL')), ' | ',
            'password_hash=[oculto]', ' | ',
            CONCAT('fecha_registro=', IFNULL(NEW.fecha_registro, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_clientes_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_clientes_au
AFTER UPDATE ON clientes
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.nombre <=> NEW.nombre) THEN
        SET v_cambios = CONCAT(v_cambios, 'nombre: ', IFNULL(OLD.nombre, 'NULL'), ' -> ', IFNULL(NEW.nombre, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.telefono <=> NEW.telefono) THEN
        SET v_cambios = CONCAT(v_cambios, 'telefono: ', IFNULL(OLD.telefono, 'NULL'), ' -> ', IFNULL(NEW.telefono, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.email <=> NEW.email) THEN
        SET v_cambios = CONCAT(v_cambios, 'email: ', IFNULL(OLD.email, 'NULL'), ' -> ', IFNULL(NEW.email, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.password_hash <=> NEW.password_hash) THEN
        SET v_cambios = CONCAT(v_cambios, 'password_hash: [modificado]; ');
    END IF;
    IF NOT (OLD.fecha_registro <=> NEW.fecha_registro) THEN
        SET v_cambios = CONCAT(v_cambios, 'fecha_registro: ', IFNULL(OLD.fecha_registro, 'NULL'), ' -> ', IFNULL(NEW.fecha_registro, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'clientes',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_cliente=', NEW.id_cliente), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_clientes_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_clientes_ad
AFTER DELETE ON clientes
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'clientes',
        'DELETE',
        LEFT(CONCAT(CONCAT('id_cliente=', OLD.id_cliente), ' | ',
            CONCAT('nombre=', IFNULL(OLD.nombre, 'NULL')), ' | ',
            CONCAT('telefono=', IFNULL(OLD.telefono, 'NULL')), ' | ',
            CONCAT('email=', IFNULL(OLD.email, 'NULL')), ' | ',
            'password_hash=[oculto]', ' | ',
            CONCAT('fecha_registro=', IFNULL(OLD.fecha_registro, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- repartidores
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_repartidores_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_repartidores_ai
AFTER INSERT ON repartidores
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'repartidores',
        'INSERT',
        LEFT(CONCAT(CONCAT('id_repartidor=', NEW.id_repartidor), ' | ',
            CONCAT('id_empleado=', IFNULL(NEW.id_empleado, 'NULL')), ' | ',
            CONCAT('nombre=', IFNULL(NEW.nombre, 'NULL')), ' | ',
            CONCAT('telefono=', IFNULL(NEW.telefono, 'NULL')), ' | ',
            CONCAT('vehiculo=', IFNULL(NEW.vehiculo, 'NULL')), ' | ',
            CONCAT('placas=', IFNULL(NEW.placas, 'NULL')), ' | ',
            CONCAT('disponibilidad=', IFNULL(NEW.disponibilidad, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_repartidores_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_repartidores_au
AFTER UPDATE ON repartidores
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.id_empleado <=> NEW.id_empleado) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_empleado: ', IFNULL(OLD.id_empleado, 'NULL'), ' -> ', IFNULL(NEW.id_empleado, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.nombre <=> NEW.nombre) THEN
        SET v_cambios = CONCAT(v_cambios, 'nombre: ', IFNULL(OLD.nombre, 'NULL'), ' -> ', IFNULL(NEW.nombre, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.telefono <=> NEW.telefono) THEN
        SET v_cambios = CONCAT(v_cambios, 'telefono: ', IFNULL(OLD.telefono, 'NULL'), ' -> ', IFNULL(NEW.telefono, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.vehiculo <=> NEW.vehiculo) THEN
        SET v_cambios = CONCAT(v_cambios, 'vehiculo: ', IFNULL(OLD.vehiculo, 'NULL'), ' -> ', IFNULL(NEW.vehiculo, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.placas <=> NEW.placas) THEN
        SET v_cambios = CONCAT(v_cambios, 'placas: ', IFNULL(OLD.placas, 'NULL'), ' -> ', IFNULL(NEW.placas, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.disponibilidad <=> NEW.disponibilidad) THEN
        SET v_cambios = CONCAT(v_cambios, 'disponibilidad: ', IFNULL(OLD.disponibilidad, 'NULL'), ' -> ', IFNULL(NEW.disponibilidad, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'repartidores',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_repartidor=', NEW.id_repartidor), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_repartidores_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_repartidores_ad
AFTER DELETE ON repartidores
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'repartidores',
        'DELETE',
        LEFT(CONCAT(CONCAT('id_repartidor=', OLD.id_repartidor), ' | ',
            CONCAT('id_empleado=', IFNULL(OLD.id_empleado, 'NULL')), ' | ',
            CONCAT('nombre=', IFNULL(OLD.nombre, 'NULL')), ' | ',
            CONCAT('telefono=', IFNULL(OLD.telefono, 'NULL')), ' | ',
            CONCAT('vehiculo=', IFNULL(OLD.vehiculo, 'NULL')), ' | ',
            CONCAT('placas=', IFNULL(OLD.placas, 'NULL')), ' | ',
            CONCAT('disponibilidad=', IFNULL(OLD.disponibilidad, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- ordenes
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_ordenes_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_ordenes_ai
AFTER INSERT ON ordenes
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'ordenes',
        'INSERT',
        LEFT(CONCAT(CONCAT('folio=', NEW.folio, ' (id=', NEW.id_orden, ')'), ' | ',
            CONCAT('id_cliente=', IFNULL(NEW.id_cliente, 'NULL')), ' | ',
            CONCAT('id_empleado=', IFNULL(NEW.id_empleado, 'NULL')), ' | ',
            CONCAT('tipo_orden=', IFNULL(NEW.tipo_orden, 'NULL')), ' | ',
            CONCAT('estado=', IFNULL(NEW.estado, 'NULL')), ' | ',
            CONCAT('fecha_hora=', IFNULL(NEW.fecha_hora, 'NULL')), ' | ',
            CONCAT('total=', IFNULL(NEW.total, 'NULL')), ' | ',
            CONCAT('motivo_cancelacion=', IFNULL(NEW.motivo_cancelacion, 'NULL')), ' | ',
            CONCAT('cancelado_por=', IFNULL(NEW.cancelado_por, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_ordenes_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_ordenes_au
AFTER UPDATE ON ordenes
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.folio <=> NEW.folio) THEN
        SET v_cambios = CONCAT(v_cambios, 'folio: ', IFNULL(OLD.folio, 'NULL'), ' -> ', IFNULL(NEW.folio, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.id_cliente <=> NEW.id_cliente) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_cliente: ', IFNULL(OLD.id_cliente, 'NULL'), ' -> ', IFNULL(NEW.id_cliente, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.id_empleado <=> NEW.id_empleado) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_empleado: ', IFNULL(OLD.id_empleado, 'NULL'), ' -> ', IFNULL(NEW.id_empleado, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.tipo_orden <=> NEW.tipo_orden) THEN
        SET v_cambios = CONCAT(v_cambios, 'tipo_orden: ', IFNULL(OLD.tipo_orden, 'NULL'), ' -> ', IFNULL(NEW.tipo_orden, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.estado <=> NEW.estado) THEN
        SET v_cambios = CONCAT(v_cambios, 'estado: ', IFNULL(OLD.estado, 'NULL'), ' -> ', IFNULL(NEW.estado, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.fecha_hora <=> NEW.fecha_hora) THEN
        SET v_cambios = CONCAT(v_cambios, 'fecha_hora: ', IFNULL(OLD.fecha_hora, 'NULL'), ' -> ', IFNULL(NEW.fecha_hora, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.total <=> NEW.total) THEN
        SET v_cambios = CONCAT(v_cambios, 'total: ', IFNULL(OLD.total, 'NULL'), ' -> ', IFNULL(NEW.total, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.motivo_cancelacion <=> NEW.motivo_cancelacion) THEN
        SET v_cambios = CONCAT(v_cambios, 'motivo_cancelacion: ', IFNULL(OLD.motivo_cancelacion, 'NULL'), ' -> ', IFNULL(NEW.motivo_cancelacion, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.cancelado_por <=> NEW.cancelado_por) THEN
        SET v_cambios = CONCAT(v_cambios, 'cancelado_por: ', IFNULL(OLD.cancelado_por, 'NULL'), ' -> ', IFNULL(NEW.cancelado_por, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'ordenes',
            'UPDATE',
            LEFT(CONCAT(CONCAT('folio=', NEW.folio, ' (id=', NEW.id_orden, ')'), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_ordenes_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_ordenes_ad
AFTER DELETE ON ordenes
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'ordenes',
        'DELETE',
        LEFT(CONCAT(CONCAT('folio=', OLD.folio, ' (id=', OLD.id_orden, ')'), ' | ',
            CONCAT('id_cliente=', IFNULL(OLD.id_cliente, 'NULL')), ' | ',
            CONCAT('id_empleado=', IFNULL(OLD.id_empleado, 'NULL')), ' | ',
            CONCAT('tipo_orden=', IFNULL(OLD.tipo_orden, 'NULL')), ' | ',
            CONCAT('estado=', IFNULL(OLD.estado, 'NULL')), ' | ',
            CONCAT('fecha_hora=', IFNULL(OLD.fecha_hora, 'NULL')), ' | ',
            CONCAT('total=', IFNULL(OLD.total, 'NULL')), ' | ',
            CONCAT('motivo_cancelacion=', IFNULL(OLD.motivo_cancelacion, 'NULL')), ' | ',
            CONCAT('cancelado_por=', IFNULL(OLD.cancelado_por, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- detalle_ordenes
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_detalle_ordenes_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_detalle_ordenes_au
AFTER UPDATE ON detalle_ordenes
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.id_orden <=> NEW.id_orden) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_orden: ', IFNULL(OLD.id_orden, 'NULL'), ' -> ', IFNULL(NEW.id_orden, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.id_platillo <=> NEW.id_platillo) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_platillo: ', IFNULL(OLD.id_platillo, 'NULL'), ' -> ', IFNULL(NEW.id_platillo, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.cantidad <=> NEW.cantidad) THEN
        SET v_cambios = CONCAT(v_cambios, 'cantidad: ', IFNULL(OLD.cantidad, 'NULL'), ' -> ', IFNULL(NEW.cantidad, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.precio_unitario <=> NEW.precio_unitario) THEN
        SET v_cambios = CONCAT(v_cambios, 'precio_unitario: ', IFNULL(OLD.precio_unitario, 'NULL'), ' -> ', IFNULL(NEW.precio_unitario, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.subtotal <=> NEW.subtotal) THEN
        SET v_cambios = CONCAT(v_cambios, 'subtotal: ', IFNULL(OLD.subtotal, 'NULL'), ' -> ', IFNULL(NEW.subtotal, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.observaciones <=> NEW.observaciones) THEN
        SET v_cambios = CONCAT(v_cambios, 'observaciones: ', IFNULL(OLD.observaciones, 'NULL'), ' -> ', IFNULL(NEW.observaciones, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'detalle_ordenes',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_detalle_orden=', NEW.id_detalle_orden), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_detalle_ordenes_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_detalle_ordenes_ad
AFTER DELETE ON detalle_ordenes
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'detalle_ordenes',
        'DELETE',
        LEFT(CONCAT(CONCAT('id_detalle_orden=', OLD.id_detalle_orden), ' | ',
            CONCAT('id_orden=', IFNULL(OLD.id_orden, 'NULL')), ' | ',
            CONCAT('id_platillo=', IFNULL(OLD.id_platillo, 'NULL')), ' | ',
            CONCAT('cantidad=', IFNULL(OLD.cantidad, 'NULL')), ' | ',
            CONCAT('precio_unitario=', IFNULL(OLD.precio_unitario, 'NULL')), ' | ',
            CONCAT('subtotal=', IFNULL(OLD.subtotal, 'NULL')), ' | ',
            CONCAT('observaciones=', IFNULL(OLD.observaciones, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- pedidos_locales
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_pedidos_locales_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_pedidos_locales_ai
AFTER INSERT ON pedidos_locales
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'pedidos_locales',
        'INSERT',
        LEFT(CONCAT(CONCAT('id_pedido_local=', NEW.id_pedido_local), ' | ',
            CONCAT('id_orden=', IFNULL(NEW.id_orden, 'NULL')), ' | ',
            CONCAT('id_mesa=', IFNULL(NEW.id_mesa, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_pedidos_locales_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_pedidos_locales_au
AFTER UPDATE ON pedidos_locales
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.id_orden <=> NEW.id_orden) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_orden: ', IFNULL(OLD.id_orden, 'NULL'), ' -> ', IFNULL(NEW.id_orden, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.id_mesa <=> NEW.id_mesa) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_mesa: ', IFNULL(OLD.id_mesa, 'NULL'), ' -> ', IFNULL(NEW.id_mesa, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'pedidos_locales',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_pedido_local=', NEW.id_pedido_local), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_pedidos_locales_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_pedidos_locales_ad
AFTER DELETE ON pedidos_locales
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'pedidos_locales',
        'DELETE',
        LEFT(CONCAT(CONCAT('id_pedido_local=', OLD.id_pedido_local), ' | ',
            CONCAT('id_orden=', IFNULL(OLD.id_orden, 'NULL')), ' | ',
            CONCAT('id_mesa=', IFNULL(OLD.id_mesa, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- pedidos_en_linea
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_pedidos_en_linea_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_pedidos_en_linea_ai
AFTER INSERT ON pedidos_en_linea
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'pedidos_en_linea',
        'INSERT',
        LEFT(CONCAT(CONCAT('id_pedido_en_linea=', NEW.id_pedido_en_linea), ' | ',
            CONCAT('id_orden=', IFNULL(NEW.id_orden, 'NULL')), ' | ',
            CONCAT('id_repartidor=', IFNULL(NEW.id_repartidor, 'NULL')), ' | ',
            CONCAT('costo_envio=', IFNULL(NEW.costo_envio, 'NULL')), ' | ',
            CONCAT('direccion_envio=', IFNULL(NEW.direccion_envio, 'NULL')), ' | ',
            CONCAT('metodo_pago=', IFNULL(NEW.metodo_pago, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_pedidos_en_linea_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_pedidos_en_linea_au
AFTER UPDATE ON pedidos_en_linea
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.id_orden <=> NEW.id_orden) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_orden: ', IFNULL(OLD.id_orden, 'NULL'), ' -> ', IFNULL(NEW.id_orden, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.id_repartidor <=> NEW.id_repartidor) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_repartidor: ', IFNULL(OLD.id_repartidor, 'NULL'), ' -> ', IFNULL(NEW.id_repartidor, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.costo_envio <=> NEW.costo_envio) THEN
        SET v_cambios = CONCAT(v_cambios, 'costo_envio: ', IFNULL(OLD.costo_envio, 'NULL'), ' -> ', IFNULL(NEW.costo_envio, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.direccion_envio <=> NEW.direccion_envio) THEN
        SET v_cambios = CONCAT(v_cambios, 'direccion_envio: ', IFNULL(OLD.direccion_envio, 'NULL'), ' -> ', IFNULL(NEW.direccion_envio, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.metodo_pago <=> NEW.metodo_pago) THEN
        SET v_cambios = CONCAT(v_cambios, 'metodo_pago: ', IFNULL(OLD.metodo_pago, 'NULL'), ' -> ', IFNULL(NEW.metodo_pago, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'pedidos_en_linea',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_pedido_en_linea=', NEW.id_pedido_en_linea), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_pedidos_en_linea_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_pedidos_en_linea_ad
AFTER DELETE ON pedidos_en_linea
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'pedidos_en_linea',
        'DELETE',
        LEFT(CONCAT(CONCAT('id_pedido_en_linea=', OLD.id_pedido_en_linea), ' | ',
            CONCAT('id_orden=', IFNULL(OLD.id_orden, 'NULL')), ' | ',
            CONCAT('id_repartidor=', IFNULL(OLD.id_repartidor, 'NULL')), ' | ',
            CONCAT('costo_envio=', IFNULL(OLD.costo_envio, 'NULL')), ' | ',
            CONCAT('direccion_envio=', IFNULL(OLD.direccion_envio, 'NULL')), ' | ',
            CONCAT('metodo_pago=', IFNULL(OLD.metodo_pago, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- pagos
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_pagos_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_pagos_ai
AFTER INSERT ON pagos
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'pagos',
        'INSERT',
        LEFT(CONCAT(CONCAT('id_pago=', NEW.id_pago), ' | ',
            CONCAT('id_orden=', IFNULL(NEW.id_orden, 'NULL')), ' | ',
            CONCAT('metodo_pago=', IFNULL(NEW.metodo_pago, 'NULL')), ' | ',
            CONCAT('monto=', IFNULL(NEW.monto, 'NULL')), ' | ',
            CONCAT('fecha_hora=', IFNULL(NEW.fecha_hora, 'NULL')), ' | ',
            CONCAT('id_empleado=', IFNULL(NEW.id_empleado, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_pagos_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_pagos_au
AFTER UPDATE ON pagos
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.id_orden <=> NEW.id_orden) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_orden: ', IFNULL(OLD.id_orden, 'NULL'), ' -> ', IFNULL(NEW.id_orden, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.metodo_pago <=> NEW.metodo_pago) THEN
        SET v_cambios = CONCAT(v_cambios, 'metodo_pago: ', IFNULL(OLD.metodo_pago, 'NULL'), ' -> ', IFNULL(NEW.metodo_pago, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.monto <=> NEW.monto) THEN
        SET v_cambios = CONCAT(v_cambios, 'monto: ', IFNULL(OLD.monto, 'NULL'), ' -> ', IFNULL(NEW.monto, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.fecha_hora <=> NEW.fecha_hora) THEN
        SET v_cambios = CONCAT(v_cambios, 'fecha_hora: ', IFNULL(OLD.fecha_hora, 'NULL'), ' -> ', IFNULL(NEW.fecha_hora, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.id_empleado <=> NEW.id_empleado) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_empleado: ', IFNULL(OLD.id_empleado, 'NULL'), ' -> ', IFNULL(NEW.id_empleado, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'pagos',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_pago=', NEW.id_pago), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_pagos_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_pagos_ad
AFTER DELETE ON pagos
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'pagos',
        'DELETE',
        LEFT(CONCAT(CONCAT('id_pago=', OLD.id_pago), ' | ',
            CONCAT('id_orden=', IFNULL(OLD.id_orden, 'NULL')), ' | ',
            CONCAT('metodo_pago=', IFNULL(OLD.metodo_pago, 'NULL')), ' | ',
            CONCAT('monto=', IFNULL(OLD.monto, 'NULL')), ' | ',
            CONCAT('fecha_hora=', IFNULL(OLD.fecha_hora, 'NULL')), ' | ',
            CONCAT('id_empleado=', IFNULL(OLD.id_empleado, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- ventas
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_ventas_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_ventas_ai
AFTER INSERT ON ventas
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'ventas',
        'INSERT',
        LEFT(CONCAT(CONCAT('folio=', NEW.folio, ' (id=', NEW.id_venta, ')'), ' | ',
            CONCAT('id_orden=', IFNULL(NEW.id_orden, 'NULL')), ' | ',
            CONCAT('id_empleado=', IFNULL(NEW.id_empleado, 'NULL')), ' | ',
            CONCAT('fecha_hora=', IFNULL(NEW.fecha_hora, 'NULL')), ' | ',
            CONCAT('total=', IFNULL(NEW.total, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_ventas_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_ventas_au
AFTER UPDATE ON ventas
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.folio <=> NEW.folio) THEN
        SET v_cambios = CONCAT(v_cambios, 'folio: ', IFNULL(OLD.folio, 'NULL'), ' -> ', IFNULL(NEW.folio, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.id_orden <=> NEW.id_orden) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_orden: ', IFNULL(OLD.id_orden, 'NULL'), ' -> ', IFNULL(NEW.id_orden, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.id_empleado <=> NEW.id_empleado) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_empleado: ', IFNULL(OLD.id_empleado, 'NULL'), ' -> ', IFNULL(NEW.id_empleado, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.fecha_hora <=> NEW.fecha_hora) THEN
        SET v_cambios = CONCAT(v_cambios, 'fecha_hora: ', IFNULL(OLD.fecha_hora, 'NULL'), ' -> ', IFNULL(NEW.fecha_hora, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.total <=> NEW.total) THEN
        SET v_cambios = CONCAT(v_cambios, 'total: ', IFNULL(OLD.total, 'NULL'), ' -> ', IFNULL(NEW.total, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'ventas',
            'UPDATE',
            LEFT(CONCAT(CONCAT('folio=', NEW.folio, ' (id=', NEW.id_venta, ')'), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_ventas_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_ventas_ad
AFTER DELETE ON ventas
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'ventas',
        'DELETE',
        LEFT(CONCAT(CONCAT('folio=', OLD.folio, ' (id=', OLD.id_venta, ')'), ' | ',
            CONCAT('id_orden=', IFNULL(OLD.id_orden, 'NULL')), ' | ',
            CONCAT('id_empleado=', IFNULL(OLD.id_empleado, 'NULL')), ' | ',
            CONCAT('fecha_hora=', IFNULL(OLD.fecha_hora, 'NULL')), ' | ',
            CONCAT('total=', IFNULL(OLD.total, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- cortes_caja
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_cortes_caja_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_cortes_caja_ai
AFTER INSERT ON cortes_caja
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'cortes_caja',
        'INSERT',
        LEFT(CONCAT(CONCAT('id_corte_caja=', NEW.id_corte_caja), ' | ',
            CONCAT('id_empleado=', IFNULL(NEW.id_empleado, 'NULL')), ' | ',
            CONCAT('fecha_apertura=', IFNULL(NEW.fecha_apertura, 'NULL')), ' | ',
            CONCAT('fecha_cierre=', IFNULL(NEW.fecha_cierre, 'NULL')), ' | ',
            CONCAT('fondo_inicial=', IFNULL(NEW.fondo_inicial, 'NULL')), ' | ',
            CONCAT('total_efectivo=', IFNULL(NEW.total_efectivo, 'NULL')), ' | ',
            CONCAT('total_tarjeta=', IFNULL(NEW.total_tarjeta, 'NULL')), ' | ',
            CONCAT('total_transferencia=', IFNULL(NEW.total_transferencia, 'NULL')), ' | ',
            CONCAT('total_ventas=', IFNULL(NEW.total_ventas, 'NULL')), ' | ',
            CONCAT('devoluciones_efectivo=', IFNULL(NEW.devoluciones_efectivo, 'NULL')), ' | ',
            CONCAT('efectivo_esperado=', IFNULL(NEW.efectivo_esperado, 'NULL')), ' | ',
            CONCAT('efectivo_contado=', IFNULL(NEW.efectivo_contado, 'NULL')), ' | ',
            CONCAT('diferencia=', IFNULL(NEW.diferencia, 'NULL')), ' | ',
            CONCAT('observaciones=', IFNULL(NEW.observaciones, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_cortes_caja_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_cortes_caja_au
AFTER UPDATE ON cortes_caja
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.id_empleado <=> NEW.id_empleado) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_empleado: ', IFNULL(OLD.id_empleado, 'NULL'), ' -> ', IFNULL(NEW.id_empleado, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.fecha_apertura <=> NEW.fecha_apertura) THEN
        SET v_cambios = CONCAT(v_cambios, 'fecha_apertura: ', IFNULL(OLD.fecha_apertura, 'NULL'), ' -> ', IFNULL(NEW.fecha_apertura, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.fecha_cierre <=> NEW.fecha_cierre) THEN
        SET v_cambios = CONCAT(v_cambios, 'fecha_cierre: ', IFNULL(OLD.fecha_cierre, 'NULL'), ' -> ', IFNULL(NEW.fecha_cierre, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.fondo_inicial <=> NEW.fondo_inicial) THEN
        SET v_cambios = CONCAT(v_cambios, 'fondo_inicial: ', IFNULL(OLD.fondo_inicial, 'NULL'), ' -> ', IFNULL(NEW.fondo_inicial, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.total_efectivo <=> NEW.total_efectivo) THEN
        SET v_cambios = CONCAT(v_cambios, 'total_efectivo: ', IFNULL(OLD.total_efectivo, 'NULL'), ' -> ', IFNULL(NEW.total_efectivo, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.total_tarjeta <=> NEW.total_tarjeta) THEN
        SET v_cambios = CONCAT(v_cambios, 'total_tarjeta: ', IFNULL(OLD.total_tarjeta, 'NULL'), ' -> ', IFNULL(NEW.total_tarjeta, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.total_transferencia <=> NEW.total_transferencia) THEN
        SET v_cambios = CONCAT(v_cambios, 'total_transferencia: ', IFNULL(OLD.total_transferencia, 'NULL'), ' -> ', IFNULL(NEW.total_transferencia, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.total_ventas <=> NEW.total_ventas) THEN
        SET v_cambios = CONCAT(v_cambios, 'total_ventas: ', IFNULL(OLD.total_ventas, 'NULL'), ' -> ', IFNULL(NEW.total_ventas, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.devoluciones_efectivo <=> NEW.devoluciones_efectivo) THEN
        SET v_cambios = CONCAT(v_cambios, 'devoluciones_efectivo: ', IFNULL(OLD.devoluciones_efectivo, 'NULL'), ' -> ', IFNULL(NEW.devoluciones_efectivo, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.efectivo_esperado <=> NEW.efectivo_esperado) THEN
        SET v_cambios = CONCAT(v_cambios, 'efectivo_esperado: ', IFNULL(OLD.efectivo_esperado, 'NULL'), ' -> ', IFNULL(NEW.efectivo_esperado, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.efectivo_contado <=> NEW.efectivo_contado) THEN
        SET v_cambios = CONCAT(v_cambios, 'efectivo_contado: ', IFNULL(OLD.efectivo_contado, 'NULL'), ' -> ', IFNULL(NEW.efectivo_contado, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.diferencia <=> NEW.diferencia) THEN
        SET v_cambios = CONCAT(v_cambios, 'diferencia: ', IFNULL(OLD.diferencia, 'NULL'), ' -> ', IFNULL(NEW.diferencia, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.observaciones <=> NEW.observaciones) THEN
        SET v_cambios = CONCAT(v_cambios, 'observaciones: ', IFNULL(OLD.observaciones, 'NULL'), ' -> ', IFNULL(NEW.observaciones, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'cortes_caja',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_corte_caja=', NEW.id_corte_caja), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_cortes_caja_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_cortes_caja_ad
AFTER DELETE ON cortes_caja
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'cortes_caja',
        'DELETE',
        LEFT(CONCAT(CONCAT('id_corte_caja=', OLD.id_corte_caja), ' | ',
            CONCAT('id_empleado=', IFNULL(OLD.id_empleado, 'NULL')), ' | ',
            CONCAT('fecha_apertura=', IFNULL(OLD.fecha_apertura, 'NULL')), ' | ',
            CONCAT('fecha_cierre=', IFNULL(OLD.fecha_cierre, 'NULL')), ' | ',
            CONCAT('fondo_inicial=', IFNULL(OLD.fondo_inicial, 'NULL')), ' | ',
            CONCAT('total_efectivo=', IFNULL(OLD.total_efectivo, 'NULL')), ' | ',
            CONCAT('total_tarjeta=', IFNULL(OLD.total_tarjeta, 'NULL')), ' | ',
            CONCAT('total_transferencia=', IFNULL(OLD.total_transferencia, 'NULL')), ' | ',
            CONCAT('total_ventas=', IFNULL(OLD.total_ventas, 'NULL')), ' | ',
            CONCAT('devoluciones_efectivo=', IFNULL(OLD.devoluciones_efectivo, 'NULL')), ' | ',
            CONCAT('efectivo_esperado=', IFNULL(OLD.efectivo_esperado, 'NULL')), ' | ',
            CONCAT('efectivo_contado=', IFNULL(OLD.efectivo_contado, 'NULL')), ' | ',
            CONCAT('diferencia=', IFNULL(OLD.diferencia, 'NULL')), ' | ',
            CONCAT('observaciones=', IFNULL(OLD.observaciones, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- compras
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_compras_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_compras_ai
AFTER INSERT ON compras
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'compras',
        'INSERT',
        LEFT(CONCAT(CONCAT('folio=', NEW.folio, ' (id=', NEW.id_compra, ')'), ' | ',
            CONCAT('id_proveedor=', IFNULL(NEW.id_proveedor, 'NULL')), ' | ',
            CONCAT('id_empleado=', IFNULL(NEW.id_empleado, 'NULL')), ' | ',
            CONCAT('estado=', IFNULL(NEW.estado, 'NULL')), ' | ',
            CONCAT('fecha_compra=', IFNULL(NEW.fecha_compra, 'NULL')), ' | ',
            CONCAT('fecha_recepcion=', IFNULL(NEW.fecha_recepcion, 'NULL')), ' | ',
            CONCAT('total=', IFNULL(NEW.total, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_compras_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_compras_au
AFTER UPDATE ON compras
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.folio <=> NEW.folio) THEN
        SET v_cambios = CONCAT(v_cambios, 'folio: ', IFNULL(OLD.folio, 'NULL'), ' -> ', IFNULL(NEW.folio, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.id_proveedor <=> NEW.id_proveedor) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_proveedor: ', IFNULL(OLD.id_proveedor, 'NULL'), ' -> ', IFNULL(NEW.id_proveedor, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.id_empleado <=> NEW.id_empleado) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_empleado: ', IFNULL(OLD.id_empleado, 'NULL'), ' -> ', IFNULL(NEW.id_empleado, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.estado <=> NEW.estado) THEN
        SET v_cambios = CONCAT(v_cambios, 'estado: ', IFNULL(OLD.estado, 'NULL'), ' -> ', IFNULL(NEW.estado, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.fecha_compra <=> NEW.fecha_compra) THEN
        SET v_cambios = CONCAT(v_cambios, 'fecha_compra: ', IFNULL(OLD.fecha_compra, 'NULL'), ' -> ', IFNULL(NEW.fecha_compra, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.fecha_recepcion <=> NEW.fecha_recepcion) THEN
        SET v_cambios = CONCAT(v_cambios, 'fecha_recepcion: ', IFNULL(OLD.fecha_recepcion, 'NULL'), ' -> ', IFNULL(NEW.fecha_recepcion, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.total <=> NEW.total) THEN
        SET v_cambios = CONCAT(v_cambios, 'total: ', IFNULL(OLD.total, 'NULL'), ' -> ', IFNULL(NEW.total, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'compras',
            'UPDATE',
            LEFT(CONCAT(CONCAT('folio=', NEW.folio, ' (id=', NEW.id_compra, ')'), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_compras_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_compras_ad
AFTER DELETE ON compras
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'compras',
        'DELETE',
        LEFT(CONCAT(CONCAT('folio=', OLD.folio, ' (id=', OLD.id_compra, ')'), ' | ',
            CONCAT('id_proveedor=', IFNULL(OLD.id_proveedor, 'NULL')), ' | ',
            CONCAT('id_empleado=', IFNULL(OLD.id_empleado, 'NULL')), ' | ',
            CONCAT('estado=', IFNULL(OLD.estado, 'NULL')), ' | ',
            CONCAT('fecha_compra=', IFNULL(OLD.fecha_compra, 'NULL')), ' | ',
            CONCAT('fecha_recepcion=', IFNULL(OLD.fecha_recepcion, 'NULL')), ' | ',
            CONCAT('total=', IFNULL(OLD.total, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- detalle_compras
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_detalle_compras_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_detalle_compras_ai
AFTER INSERT ON detalle_compras
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'detalle_compras',
        'INSERT',
        LEFT(CONCAT(CONCAT('id_detalle_compra=', NEW.id_detalle_compra), ' | ',
            CONCAT('id_compra=', IFNULL(NEW.id_compra, 'NULL')), ' | ',
            CONCAT('id_inventario=', IFNULL(NEW.id_inventario, 'NULL')), ' | ',
            CONCAT('cantidad=', IFNULL(NEW.cantidad, 'NULL')), ' | ',
            CONCAT('precio_unitario=', IFNULL(NEW.precio_unitario, 'NULL')), ' | ',
            CONCAT('subtotal=', IFNULL(NEW.subtotal, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_detalle_compras_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_detalle_compras_au
AFTER UPDATE ON detalle_compras
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.id_compra <=> NEW.id_compra) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_compra: ', IFNULL(OLD.id_compra, 'NULL'), ' -> ', IFNULL(NEW.id_compra, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.id_inventario <=> NEW.id_inventario) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_inventario: ', IFNULL(OLD.id_inventario, 'NULL'), ' -> ', IFNULL(NEW.id_inventario, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.cantidad <=> NEW.cantidad) THEN
        SET v_cambios = CONCAT(v_cambios, 'cantidad: ', IFNULL(OLD.cantidad, 'NULL'), ' -> ', IFNULL(NEW.cantidad, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.precio_unitario <=> NEW.precio_unitario) THEN
        SET v_cambios = CONCAT(v_cambios, 'precio_unitario: ', IFNULL(OLD.precio_unitario, 'NULL'), ' -> ', IFNULL(NEW.precio_unitario, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.subtotal <=> NEW.subtotal) THEN
        SET v_cambios = CONCAT(v_cambios, 'subtotal: ', IFNULL(OLD.subtotal, 'NULL'), ' -> ', IFNULL(NEW.subtotal, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'detalle_compras',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_detalle_compra=', NEW.id_detalle_compra), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_detalle_compras_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_detalle_compras_ad
AFTER DELETE ON detalle_compras
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'detalle_compras',
        'DELETE',
        LEFT(CONCAT(CONCAT('id_detalle_compra=', OLD.id_detalle_compra), ' | ',
            CONCAT('id_compra=', IFNULL(OLD.id_compra, 'NULL')), ' | ',
            CONCAT('id_inventario=', IFNULL(OLD.id_inventario, 'NULL')), ' | ',
            CONCAT('cantidad=', IFNULL(OLD.cantidad, 'NULL')), ' | ',
            CONCAT('precio_unitario=', IFNULL(OLD.precio_unitario, 'NULL')), ' | ',
            CONCAT('subtotal=', IFNULL(OLD.subtotal, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- roles
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_roles_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_roles_ai
AFTER INSERT ON roles
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'roles',
        'INSERT',
        LEFT(CONCAT(CONCAT('id_rol=', NEW.id_rol), ' | ',
            CONCAT('nombre=', IFNULL(NEW.nombre, 'NULL')), ' | ',
            CONCAT('descripcion=', IFNULL(NEW.descripcion, 'NULL')), ' | ',
            CONCAT('nivel_acceso=', IFNULL(NEW.nivel_acceso, 'NULL')), ' | ',
            CONCAT('perfil_bd=', IFNULL(NEW.perfil_bd, 'NULL')), ' | ',
            CONCAT('activo=', IFNULL(NEW.activo, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_roles_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_roles_au
AFTER UPDATE ON roles
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.nombre <=> NEW.nombre) THEN
        SET v_cambios = CONCAT(v_cambios, 'nombre: ', IFNULL(OLD.nombre, 'NULL'), ' -> ', IFNULL(NEW.nombre, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.descripcion <=> NEW.descripcion) THEN
        SET v_cambios = CONCAT(v_cambios, 'descripcion: ', IFNULL(OLD.descripcion, 'NULL'), ' -> ', IFNULL(NEW.descripcion, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.nivel_acceso <=> NEW.nivel_acceso) THEN
        SET v_cambios = CONCAT(v_cambios, 'nivel_acceso: ', IFNULL(OLD.nivel_acceso, 'NULL'), ' -> ', IFNULL(NEW.nivel_acceso, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.perfil_bd <=> NEW.perfil_bd) THEN
        SET v_cambios = CONCAT(v_cambios, 'perfil_bd: ', IFNULL(OLD.perfil_bd, 'NULL'), ' -> ', IFNULL(NEW.perfil_bd, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.activo <=> NEW.activo) THEN
        SET v_cambios = CONCAT(v_cambios, 'activo: ', IFNULL(OLD.activo, 'NULL'), ' -> ', IFNULL(NEW.activo, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'roles',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_rol=', NEW.id_rol), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_roles_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_roles_ad
AFTER DELETE ON roles
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'roles',
        'DELETE',
        LEFT(CONCAT(CONCAT('id_rol=', OLD.id_rol), ' | ',
            CONCAT('nombre=', IFNULL(OLD.nombre, 'NULL')), ' | ',
            CONCAT('descripcion=', IFNULL(OLD.descripcion, 'NULL')), ' | ',
            CONCAT('nivel_acceso=', IFNULL(OLD.nivel_acceso, 'NULL')), ' | ',
            CONCAT('perfil_bd=', IFNULL(OLD.perfil_bd, 'NULL')), ' | ',
            CONCAT('activo=', IFNULL(OLD.activo, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- usuarios
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_usuarios_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_usuarios_ai
AFTER INSERT ON usuarios
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'usuarios',
        'INSERT',
        LEFT(CONCAT(CONCAT('id_usuario=', NEW.id_usuario), ' | ',
            CONCAT('username=', IFNULL(NEW.username, 'NULL')), ' | ',
            'password_hash=[oculto]', ' | ',
            CONCAT('id_empleado=', IFNULL(NEW.id_empleado, 'NULL')), ' | ',
            CONCAT('id_rol=', IFNULL(NEW.id_rol, 'NULL')), ' | ',
            CONCAT('activo=', IFNULL(NEW.activo, 'NULL')), ' | ',
            CONCAT('fecha_creacion=', IFNULL(NEW.fecha_creacion, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_usuarios_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_usuarios_au
AFTER UPDATE ON usuarios
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.username <=> NEW.username) THEN
        SET v_cambios = CONCAT(v_cambios, 'username: ', IFNULL(OLD.username, 'NULL'), ' -> ', IFNULL(NEW.username, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.password_hash <=> NEW.password_hash) THEN
        SET v_cambios = CONCAT(v_cambios, 'password_hash: [modificado]; ');
    END IF;
    IF NOT (OLD.id_empleado <=> NEW.id_empleado) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_empleado: ', IFNULL(OLD.id_empleado, 'NULL'), ' -> ', IFNULL(NEW.id_empleado, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.id_rol <=> NEW.id_rol) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_rol: ', IFNULL(OLD.id_rol, 'NULL'), ' -> ', IFNULL(NEW.id_rol, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.activo <=> NEW.activo) THEN
        SET v_cambios = CONCAT(v_cambios, 'activo: ', IFNULL(OLD.activo, 'NULL'), ' -> ', IFNULL(NEW.activo, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.fecha_creacion <=> NEW.fecha_creacion) THEN
        SET v_cambios = CONCAT(v_cambios, 'fecha_creacion: ', IFNULL(OLD.fecha_creacion, 'NULL'), ' -> ', IFNULL(NEW.fecha_creacion, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'usuarios',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_usuario=', NEW.id_usuario), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_usuarios_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_usuarios_ad
AFTER DELETE ON usuarios
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'usuarios',
        'DELETE',
        LEFT(CONCAT(CONCAT('id_usuario=', OLD.id_usuario), ' | ',
            CONCAT('username=', IFNULL(OLD.username, 'NULL')), ' | ',
            'password_hash=[oculto]', ' | ',
            CONCAT('id_empleado=', IFNULL(OLD.id_empleado, 'NULL')), ' | ',
            CONCAT('id_rol=', IFNULL(OLD.id_rol, 'NULL')), ' | ',
            CONCAT('activo=', IFNULL(OLD.activo, 'NULL')), ' | ',
            CONCAT('fecha_creacion=', IFNULL(OLD.fecha_creacion, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- gastos
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_gastos_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_gastos_ai
AFTER INSERT ON gastos
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'gastos',
        'INSERT',
        LEFT(CONCAT(CONCAT('id_gasto=', NEW.id_gasto), ' | ',
            CONCAT('concepto=', IFNULL(NEW.concepto, 'NULL')), ' | ',
            CONCAT('categoria=', IFNULL(NEW.categoria, 'NULL')), ' | ',
            CONCAT('monto=', IFNULL(NEW.monto, 'NULL')), ' | ',
            CONCAT('fecha=', IFNULL(NEW.fecha, 'NULL')), ' | ',
            CONCAT('id_empleado=', IFNULL(NEW.id_empleado, 'NULL')), ' | ',
            CONCAT('observaciones=', IFNULL(NEW.observaciones, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_gastos_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_gastos_au
AFTER UPDATE ON gastos
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.concepto <=> NEW.concepto) THEN
        SET v_cambios = CONCAT(v_cambios, 'concepto: ', IFNULL(OLD.concepto, 'NULL'), ' -> ', IFNULL(NEW.concepto, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.categoria <=> NEW.categoria) THEN
        SET v_cambios = CONCAT(v_cambios, 'categoria: ', IFNULL(OLD.categoria, 'NULL'), ' -> ', IFNULL(NEW.categoria, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.monto <=> NEW.monto) THEN
        SET v_cambios = CONCAT(v_cambios, 'monto: ', IFNULL(OLD.monto, 'NULL'), ' -> ', IFNULL(NEW.monto, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.fecha <=> NEW.fecha) THEN
        SET v_cambios = CONCAT(v_cambios, 'fecha: ', IFNULL(OLD.fecha, 'NULL'), ' -> ', IFNULL(NEW.fecha, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.id_empleado <=> NEW.id_empleado) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_empleado: ', IFNULL(OLD.id_empleado, 'NULL'), ' -> ', IFNULL(NEW.id_empleado, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.observaciones <=> NEW.observaciones) THEN
        SET v_cambios = CONCAT(v_cambios, 'observaciones: ', IFNULL(OLD.observaciones, 'NULL'), ' -> ', IFNULL(NEW.observaciones, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'gastos',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_gasto=', NEW.id_gasto), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_gastos_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_gastos_ad
AFTER DELETE ON gastos
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'gastos',
        'DELETE',
        LEFT(CONCAT(CONCAT('id_gasto=', OLD.id_gasto), ' | ',
            CONCAT('concepto=', IFNULL(OLD.concepto, 'NULL')), ' | ',
            CONCAT('categoria=', IFNULL(OLD.categoria, 'NULL')), ' | ',
            CONCAT('monto=', IFNULL(OLD.monto, 'NULL')), ' | ',
            CONCAT('fecha=', IFNULL(OLD.fecha, 'NULL')), ' | ',
            CONCAT('id_empleado=', IFNULL(OLD.id_empleado, 'NULL')), ' | ',
            CONCAT('observaciones=', IFNULL(OLD.observaciones, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- pagos_nomina
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_pagos_nomina_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_pagos_nomina_ai
AFTER INSERT ON pagos_nomina
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'pagos_nomina',
        'INSERT',
        LEFT(CONCAT(CONCAT('id_pago_nomina=', NEW.id_pago_nomina), ' | ',
            CONCAT('id_empleado=', IFNULL(NEW.id_empleado, 'NULL')), ' | ',
            CONCAT('periodo_inicio=', IFNULL(NEW.periodo_inicio, 'NULL')), ' | ',
            CONCAT('periodo_fin=', IFNULL(NEW.periodo_fin, 'NULL')), ' | ',
            CONCAT('monto=', IFNULL(NEW.monto, 'NULL')), ' | ',
            CONCAT('fecha_pago=', IFNULL(NEW.fecha_pago, 'NULL')), ' | ',
            CONCAT('registrado_por=', IFNULL(NEW.registrado_por, 'NULL')), ' | ',
            CONCAT('observaciones=', IFNULL(NEW.observaciones, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_pagos_nomina_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_pagos_nomina_au
AFTER UPDATE ON pagos_nomina
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.id_empleado <=> NEW.id_empleado) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_empleado: ', IFNULL(OLD.id_empleado, 'NULL'), ' -> ', IFNULL(NEW.id_empleado, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.periodo_inicio <=> NEW.periodo_inicio) THEN
        SET v_cambios = CONCAT(v_cambios, 'periodo_inicio: ', IFNULL(OLD.periodo_inicio, 'NULL'), ' -> ', IFNULL(NEW.periodo_inicio, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.periodo_fin <=> NEW.periodo_fin) THEN
        SET v_cambios = CONCAT(v_cambios, 'periodo_fin: ', IFNULL(OLD.periodo_fin, 'NULL'), ' -> ', IFNULL(NEW.periodo_fin, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.monto <=> NEW.monto) THEN
        SET v_cambios = CONCAT(v_cambios, 'monto: ', IFNULL(OLD.monto, 'NULL'), ' -> ', IFNULL(NEW.monto, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.fecha_pago <=> NEW.fecha_pago) THEN
        SET v_cambios = CONCAT(v_cambios, 'fecha_pago: ', IFNULL(OLD.fecha_pago, 'NULL'), ' -> ', IFNULL(NEW.fecha_pago, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.registrado_por <=> NEW.registrado_por) THEN
        SET v_cambios = CONCAT(v_cambios, 'registrado_por: ', IFNULL(OLD.registrado_por, 'NULL'), ' -> ', IFNULL(NEW.registrado_por, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.observaciones <=> NEW.observaciones) THEN
        SET v_cambios = CONCAT(v_cambios, 'observaciones: ', IFNULL(OLD.observaciones, 'NULL'), ' -> ', IFNULL(NEW.observaciones, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'pagos_nomina',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_pago_nomina=', NEW.id_pago_nomina), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_pagos_nomina_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_pagos_nomina_ad
AFTER DELETE ON pagos_nomina
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'pagos_nomina',
        'DELETE',
        LEFT(CONCAT(CONCAT('id_pago_nomina=', OLD.id_pago_nomina), ' | ',
            CONCAT('id_empleado=', IFNULL(OLD.id_empleado, 'NULL')), ' | ',
            CONCAT('periodo_inicio=', IFNULL(OLD.periodo_inicio, 'NULL')), ' | ',
            CONCAT('periodo_fin=', IFNULL(OLD.periodo_fin, 'NULL')), ' | ',
            CONCAT('monto=', IFNULL(OLD.monto, 'NULL')), ' | ',
            CONCAT('fecha_pago=', IFNULL(OLD.fecha_pago, 'NULL')), ' | ',
            CONCAT('registrado_por=', IFNULL(OLD.registrado_por, 'NULL')), ' | ',
            CONCAT('observaciones=', IFNULL(OLD.observaciones, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- devoluciones
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_devoluciones_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_devoluciones_ai
AFTER INSERT ON devoluciones
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'devoluciones',
        'INSERT',
        LEFT(CONCAT(CONCAT('folio=', NEW.folio, ' (id=', NEW.id_devolucion, ')'), ' | ',
            CONCAT('id_orden=', IFNULL(NEW.id_orden, 'NULL')), ' | ',
            CONCAT('id_empleado=', IFNULL(NEW.id_empleado, 'NULL')), ' | ',
            CONCAT('monto=', IFNULL(NEW.monto, 'NULL')), ' | ',
            CONCAT('metodo_reembolso=', IFNULL(NEW.metodo_reembolso, 'NULL')), ' | ',
            CONCAT('motivo=', IFNULL(NEW.motivo, 'NULL')), ' | ',
            CONCAT('fecha_hora=', IFNULL(NEW.fecha_hora, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_devoluciones_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_devoluciones_au
AFTER UPDATE ON devoluciones
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.folio <=> NEW.folio) THEN
        SET v_cambios = CONCAT(v_cambios, 'folio: ', IFNULL(OLD.folio, 'NULL'), ' -> ', IFNULL(NEW.folio, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.id_orden <=> NEW.id_orden) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_orden: ', IFNULL(OLD.id_orden, 'NULL'), ' -> ', IFNULL(NEW.id_orden, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.id_empleado <=> NEW.id_empleado) THEN
        SET v_cambios = CONCAT(v_cambios, 'id_empleado: ', IFNULL(OLD.id_empleado, 'NULL'), ' -> ', IFNULL(NEW.id_empleado, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.monto <=> NEW.monto) THEN
        SET v_cambios = CONCAT(v_cambios, 'monto: ', IFNULL(OLD.monto, 'NULL'), ' -> ', IFNULL(NEW.monto, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.metodo_reembolso <=> NEW.metodo_reembolso) THEN
        SET v_cambios = CONCAT(v_cambios, 'metodo_reembolso: ', IFNULL(OLD.metodo_reembolso, 'NULL'), ' -> ', IFNULL(NEW.metodo_reembolso, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.motivo <=> NEW.motivo) THEN
        SET v_cambios = CONCAT(v_cambios, 'motivo: ', IFNULL(OLD.motivo, 'NULL'), ' -> ', IFNULL(NEW.motivo, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.fecha_hora <=> NEW.fecha_hora) THEN
        SET v_cambios = CONCAT(v_cambios, 'fecha_hora: ', IFNULL(OLD.fecha_hora, 'NULL'), ' -> ', IFNULL(NEW.fecha_hora, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'devoluciones',
            'UPDATE',
            LEFT(CONCAT(CONCAT('folio=', NEW.folio, ' (id=', NEW.id_devolucion, ')'), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_devoluciones_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_devoluciones_ad
AFTER DELETE ON devoluciones
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'devoluciones',
        'DELETE',
        LEFT(CONCAT(CONCAT('folio=', OLD.folio, ' (id=', OLD.id_devolucion, ')'), ' | ',
            CONCAT('id_orden=', IFNULL(OLD.id_orden, 'NULL')), ' | ',
            CONCAT('id_empleado=', IFNULL(OLD.id_empleado, 'NULL')), ' | ',
            CONCAT('monto=', IFNULL(OLD.monto, 'NULL')), ' | ',
            CONCAT('metodo_reembolso=', IFNULL(OLD.metodo_reembolso, 'NULL')), ' | ',
            CONCAT('motivo=', IFNULL(OLD.motivo, 'NULL')), ' | ',
            CONCAT('fecha_hora=', IFNULL(OLD.fecha_hora, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- actividades
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_actividades_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_actividades_ai
AFTER INSERT ON actividades
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'actividades',
        'INSERT',
        LEFT(CONCAT(CONCAT('id_actividad=', NEW.id_actividad), ' | ',
            CONCAT('codigo=', IFNULL(NEW.codigo, 'NULL')), ' | ',
            CONCAT('nombre=', IFNULL(NEW.nombre, 'NULL')), ' | ',
            CONCAT('descripcion=', IFNULL(NEW.descripcion, 'NULL')), ' | ',
            CONCAT('perfiles=', IFNULL(NEW.perfiles, 'NULL'))), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_actividades_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_actividades_au
AFTER UPDATE ON actividades
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';

    IF NOT (OLD.codigo <=> NEW.codigo) THEN
        SET v_cambios = CONCAT(v_cambios, 'codigo: ', IFNULL(OLD.codigo, 'NULL'), ' -> ', IFNULL(NEW.codigo, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.nombre <=> NEW.nombre) THEN
        SET v_cambios = CONCAT(v_cambios, 'nombre: ', IFNULL(OLD.nombre, 'NULL'), ' -> ', IFNULL(NEW.nombre, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.descripcion <=> NEW.descripcion) THEN
        SET v_cambios = CONCAT(v_cambios, 'descripcion: ', IFNULL(OLD.descripcion, 'NULL'), ' -> ', IFNULL(NEW.descripcion, 'NULL'), '; ');
    END IF;
    IF NOT (OLD.perfiles <=> NEW.perfiles) THEN
        SET v_cambios = CONCAT(v_cambios, 'perfiles: ', IFNULL(OLD.perfiles, 'NULL'), ' -> ', IFNULL(NEW.perfiles, 'NULL'), '; ');
    END IF;

    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'actividades',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_actividad=', NEW.id_actividad), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_actividades_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_actividades_ad
AFTER DELETE ON actividades
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'actividades',
        'DELETE',
        LEFT(CONCAT(CONCAT('id_actividad=', OLD.id_actividad), ' | ',
            CONCAT('codigo=', IFNULL(OLD.codigo, 'NULL')), ' | ',
            CONCAT('nombre=', IFNULL(OLD.nombre, 'NULL')), ' | ',
            CONCAT('descripcion=', IFNULL(OLD.descripcion, 'NULL')), ' | ',
            CONCAT('perfiles=', IFNULL(OLD.perfiles, 'NULL'))), 60000)
    );
END$$
DELIMITER ;


-- ------------------------------------------------------------
-- rol_actividades
-- ------------------------------------------------------------

DROP TRIGGER IF EXISTS trg_aud_rol_actividades_ai;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_rol_actividades_ai
AFTER INSERT ON rol_actividades
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'rol_actividades',
        'INSERT',
        LEFT(CONCAT('id_rol=', NEW.id_rol, ' | ', 'id_actividad=', NEW.id_actividad), 60000)
    );
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_rol_actividades_au;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_rol_actividades_au
AFTER UPDATE ON rol_actividades
FOR EACH ROW
BEGIN
    DECLARE v_cambios TEXT DEFAULT '';



    IF v_cambios <> '' THEN
        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'rol_actividades',
            'UPDATE',
            LEFT(CONCAT(CONCAT('id_rol=', NEW.id_rol, ' | ', 'id_actividad=', NEW.id_actividad), ' | ', v_cambios), 60000)
        );
    END IF;
END$$
DELIMITER ;

DROP TRIGGER IF EXISTS trg_aud_rol_actividades_ad;
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_aud_rol_actividades_ad
AFTER DELETE ON rol_actividades
FOR EACH ROW
BEGIN
    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'rol_actividades',
        'DELETE',
        LEFT(CONCAT('id_rol=', OLD.id_rol, ' | ', 'id_actividad=', OLD.id_actividad), 60000)
    );
END$$
DELIMITER ;
