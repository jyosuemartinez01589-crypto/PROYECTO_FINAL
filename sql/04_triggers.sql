-- ============================================================
-- TAQUERIA - 04_triggers.sql
-- Triggers de negocio (inventario, validaciones y compras).
-- Guardar en UTF-8. Ejecutar como root, despues de 03_user_roles.sql
-- (el DEFINER de todos es trigger_runner).
--
-- Resumen:
--   1. trg_ordenes_bi_validaciones          BEFORE INSERT ordenes
--        - orden 'linea' exige cliente; orden 'local' exige empleado.
--   2. trg_detalle_ordenes_stock            BEFORE INSERT detalle_ordenes
--        - valida stock suficiente y descuenta insumos segun la receta.
--   3. trg_detalle_ordenes_ai_auditoria     AFTER INSERT detalle_ordenes
--   4. trg_ordenes_au_cancelar_stock_auditoria  AFTER UPDATE ordenes
--        - al cancelar una orden devuelve el stock.
--   5. trg_compras_bu_estado                BEFORE UPDATE compras
--        - solo una compra 'pendiente' puede cambiar de estado.
--   6. trg_compras_au_recibir_stock         AFTER UPDATE compras
--        - al pasar a 'recibida' suma las cantidades al inventario.
--
-- Cambios respecto a la version anterior:
--   * Se quito la regla "no se permiten platillos con receta en ordenes en
--     linea": todos los platillos tienen receta (son sus ingredientes) y la
--     regla impedia cualquier pedido en linea.
--   * Se corrigio el mensaje de stock insuficiente (typo y espacios).
--   * La auditoria usa USER() (quien se conecto) y no CURRENT_USER().
--   * Nuevos: validaciones de ordenes y suma de stock en compras recibidas.
-- ============================================================

USE taqueria;
SET NAMES utf8mb4;

DROP TRIGGER IF EXISTS trg_ordenes_bi_validaciones;
DROP TRIGGER IF EXISTS trg_detalle_ordenes_stock;
DROP TRIGGER IF EXISTS trg_detalle_ordenes_ai_auditoria;
DROP TRIGGER IF EXISTS trg_ordenes_au_cancelar_stock_auditoria;
DROP TRIGGER IF EXISTS trg_compras_bu_estado;
DROP TRIGGER IF EXISTS trg_compras_au_recibir_stock;

-- ============================================================
-- TRIGGER 1 (BEFORE INSERT en ordenes): reglas condicionales por tipo.
--   * 'linea' exige cliente (el pedido lo hace una cuenta del portal).
--   * 'local' exige empleado (el mesero que tomo el pedido).
-- ============================================================
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_ordenes_bi_validaciones
BEFORE INSERT ON ordenes
FOR EACH ROW
BEGIN
    IF NEW.tipo_orden = 'linea' AND NEW.id_cliente IS NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Las ordenes en linea requieren un cliente registrado';
    END IF;

    IF NEW.tipo_orden = 'local' AND NEW.id_empleado IS NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Las ordenes locales requieren el empleado que las tomo';
    END IF;
END$$
DELIMITER ;

-- ============================================================
-- TRIGGER 2 (BEFORE INSERT en detalle_ordenes):
-- 1) Si algun insumo de la receta no alcanza, rechaza el INSERT con un
--    mensaje legible (indica insumo, stock disponible y requerido).
-- 2) Si alcanza, descuenta del inventario segun receta * cantidad.
-- ============================================================
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_detalle_ordenes_stock
BEFORE INSERT ON detalle_ordenes
FOR EACH ROW
BEGIN
    DECLARE v_insuficientes INT DEFAULT 0;
    DECLARE v_nombre_insumo VARCHAR(120);
    DECLARE v_stock_actual DECIMAL(10,3);
    DECLARE v_requerido DECIMAL(10,3);
    DECLARE v_msg VARCHAR(255);

    SELECT COUNT(*)
      INTO v_insuficientes
      FROM recetas AS r
      JOIN inventario AS i ON i.id_inventario = r.id_inventario
     WHERE r.id_platillo = NEW.id_platillo
       AND i.stock < (r.cantidad * NEW.cantidad);

    IF v_insuficientes > 0 THEN
        SELECT i.nombre, i.stock, (r.cantidad * NEW.cantidad)
          INTO v_nombre_insumo, v_stock_actual, v_requerido
          FROM recetas AS r
          JOIN inventario AS i ON i.id_inventario = r.id_inventario
         WHERE r.id_platillo = NEW.id_platillo
           AND i.stock < (r.cantidad * NEW.cantidad)
         LIMIT 1;

        SET v_msg = CONCAT(
            'Stock insuficiente de ', v_nombre_insumo,
            ' (disponible: ', v_stock_actual, ', requerido: ', v_requerido, ')'
        );
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = v_msg;
    END IF;

    UPDATE inventario AS i
      JOIN recetas AS r ON r.id_inventario = i.id_inventario
       SET i.stock = i.stock - (r.cantidad * NEW.cantidad)
     WHERE r.id_platillo = NEW.id_platillo;
END$$
DELIMITER ;

-- ============================================================
-- TRIGGER 3 (AFTER INSERT en detalle_ordenes): auditoria del detalle
-- y del descuento de inventario.
-- ============================================================
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_detalle_ordenes_ai_auditoria
AFTER INSERT ON detalle_ordenes
FOR EACH ROW
BEGIN
    DECLARE v_folio VARCHAR(20);
    DECLARE v_platillo VARCHAR(120);

    SELECT folio INTO v_folio
      FROM ordenes
     WHERE id_orden = NEW.id_orden;

    SELECT nombre INTO v_platillo
      FROM platillos
     WHERE id_platillo = NEW.id_platillo;

    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
        'detalle_ordenes',
        'INSERT_DETALLE_DESCUENTO_STOCK',
        CONCAT(
            'Orden ', COALESCE(v_folio, CONCAT('id=', NEW.id_orden)),
            ' | Detalle ID ', NEW.id_detalle_orden,
            ' | Platillo: ', COALESCE(v_platillo, CONCAT('id=', NEW.id_platillo)),
            ' | Cantidad: ', NEW.cantidad,
            ' | Subtotal: ', NEW.subtotal,
            ' | Stock descontado segun receta'
        )
    );
END$$
DELIMITER ;

-- ============================================================
-- TRIGGER 4 (AFTER UPDATE en ordenes): cuando una orden pasa a
-- 'cancelado' devuelve el stock de todos sus platillos y lo audita.
-- ============================================================
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_ordenes_au_cancelar_stock_auditoria
AFTER UPDATE ON ordenes
FOR EACH ROW
BEGIN
    IF OLD.estado <> 'cancelado' AND NEW.estado = 'cancelado' THEN
        UPDATE inventario AS i
          JOIN (
              SELECT r.id_inventario, SUM(d.cantidad * r.cantidad) AS total_devolver
                FROM detalle_ordenes d
                JOIN recetas AS r ON r.id_platillo = d.id_platillo
               WHERE d.id_orden = NEW.id_orden
               GROUP BY r.id_inventario
          ) dev ON dev.id_inventario = i.id_inventario
           SET i.stock = i.stock + dev.total_devolver;

        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'ordenes',
            'CANCELAR_ORDEN_DEVOLVER_STOCK',
            CONCAT(
                'Orden ', NEW.folio,
                ' (ID ', NEW.id_orden, ') cambio de estado "',
                OLD.estado, '" a "cancelado". Stock devuelto segun recetas.'
            )
        );
    END IF;
END$$
DELIMITER ;

-- ============================================================
-- TRIGGER 5 (BEFORE UPDATE en compras): control del cambio de estado.
--   * Solo una compra 'pendiente' puede pasar a 'recibida' o 'cancelada'.
--   * No se puede recibir una compra sin renglones.
--   * Al recibir, si no se indico fecha_recepcion se pone la actual.
-- ============================================================
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_compras_bu_estado
BEFORE UPDATE ON compras
FOR EACH ROW
BEGIN
    DECLARE v_renglones INT DEFAULT 0;

    IF OLD.estado <> NEW.estado THEN
        IF OLD.estado <> 'pendiente' THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Una compra recibida o cancelada ya no puede cambiar de estado';
        END IF;

        IF NEW.estado = 'recibida' THEN
            SELECT COUNT(*) INTO v_renglones
              FROM detalle_compras
             WHERE id_compra = OLD.id_compra;

            IF v_renglones = 0 THEN
                SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'No se puede recibir una compra sin renglones';
            END IF;

            IF NEW.fecha_recepcion IS NULL THEN
                SET NEW.fecha_recepcion = NOW();
            END IF;
        END IF;
    END IF;
END$$
DELIMITER ;

-- ============================================================
-- TRIGGER 6 (AFTER UPDATE en compras): al pasar de 'pendiente' a
-- 'recibida' suma al inventario lo comprado y lo audita.
-- Una compra 'pendiente' o 'cancelada' NO afecta el stock.
-- ============================================================
DELIMITER $$
CREATE DEFINER = 'trigger_runner'@'localhost' TRIGGER trg_compras_au_recibir_stock
AFTER UPDATE ON compras
FOR EACH ROW
BEGIN
    IF OLD.estado = 'pendiente' AND NEW.estado = 'recibida' THEN
        UPDATE inventario AS i
          JOIN (
              SELECT id_inventario, SUM(cantidad) AS total_recibido
                FROM detalle_compras
               WHERE id_compra = NEW.id_compra
               GROUP BY id_inventario
          ) d ON d.id_inventario = i.id_inventario
           SET i.stock = i.stock + d.total_recibido;

        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            LEFT(CONCAT(USER(), IF(@usuario_app IS NULL, '', CONCAT(' (app: ', @usuario_app, ')'))), 100),
            'compras',
            'COMPRA_RECIBIDA_SUMAR_STOCK',
            CONCAT(
                'Compra ', NEW.folio, ' (ID ', NEW.id_compra,
                ') recibida. Stock sumado al inventario segun sus renglones.'
            )
        );
    END IF;
END$$
DELIMITER ;

-- Verificar DEFINER y existencia de los 6 triggers de negocio
SELECT
    TRIGGER_NAME, EVENT_MANIPULATION, EVENT_OBJECT_TABLE, ACTION_TIMING, DEFINER
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = 'taqueria'
  AND TRIGGER_NAME NOT LIKE 'trg\_aud\_%'
ORDER BY TRIGGER_NAME;
