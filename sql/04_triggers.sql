-- ============================================================
-- TAQUERIA — 04_triggers.sql
-- Guardar en UTF-8.
-- Escenario positivo: al insertar un detalle, el stock se
-- descuenta y la auditoría registra el cambio.
--
-- Ejecutar completo desde el cliente mysql con:
--   mysql> source C:/ruta/04_triggers.sql
-- (DELIMITER solo es necesario en el cliente mysql; Workbench/DBeaver
--  lo manejan distinto.)
-- ============================================================

USE taqueria;
SET NAMES utf8mb4;

-- Limpieza previa (se puede re-ejecutar el archivo completo)
DROP TRIGGER IF EXISTS trg_detalle_ordenes_stock;
DROP TRIGGER IF EXISTS trg_detalle_ordenes_ai_auditoria;
DROP TRIGGER IF EXISTS trg_ordenes_au_cancelar_stock_auditoria;

DELIMITER $$

-- ============================================================
-- TRIGGER 1 (BEFORE INSERT en detalle_ordenes):
-- 1) Escenario negativo B: receta en canal online produce error.
-- 2) Escenario negativo A: stock insuficiente produce error con mensaje legible.
-- 3) Descuenta el stock que corresponde en el inventario.
-- ============================================================
CREATE TRIGGER trg_detalle_ordenes_stock
BEFORE INSERT ON detalle_ordenes
FOR EACH ROW
BEGIN
    DECLARE v_tipo_orden VARCHAR(20);
    DECLARE v_tiene_receta INT DEFAULT 0;
    DECLARE v_insuficientes INT DEFAULT 0;
    DECLARE v_nombre_insumo VARCHAR(120);
    DECLARE v_stock_actual DECIMAL(10, 3);
    DECLARE v_requerido DECIMAL(10, 3);
    DECLARE v_msg VARCHAR(255);

    SELECT tipo_orden
    INTO v_tipo_orden
    FROM ordenes
    WHERE id_orden = NEW.id_orden;

    SELECT COUNT(*)
    INTO v_tiene_receta
    FROM recetas
    WHERE id_platillo = NEW.id_platillo;

    -- Escenario negativo B: receta en canal online
    IF v_tipo_orden = 'linea' AND v_tiene_receta > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'No se permiten platillos con receta en ordenes del canal en linea';
    END IF;

    -- Escenario negativo A: stock insuficiente
    SELECT COUNT(*)
    INTO v_insuficientes
    FROM recetas r
    JOIN inventario i ON i.id_inventario = r.id_inventario
    WHERE r.id_platillo = NEW.id_platillo
      AND i.stock < (r.cantidad * NEW.cantidad);

    IF v_insuficientes > 0 THEN
        SELECT i.nombre, i.stock, (r.cantidad * NEW.cantidad)
        INTO v_nombre_insumo, v_stock_actual, v_requerido
        FROM recetas r
        JOIN inventario i ON i.id_inventario = r.id_inventario
        WHERE r.id_platillo = NEW.id_platillo
          AND i.stock < (r.cantidad * NEW.cantidad)
        LIMIT 1;

        -- SIGNAL no acepta CONCAT() directo: se arma el mensaje en una variable
        SET v_msg = CONCAT(
            'Stock insuficiente para ', v_nombre_insumo,
            ': disponible ', v_stock_actual,
            ' requerido ', v_requerido
        );

        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = v_msg;
    END IF;

    -- Descuento de inventario según receta y cantidad vendida
    UPDATE inventario i
    JOIN recetas r ON r.id_inventario = i.id_inventario
    SET i.stock = i.stock - (r.cantidad * NEW.cantidad)
    WHERE r.id_platillo = NEW.id_platillo;
END$$

-- ============================================================
-- TRIGGER 2 (AFTER INSERT en detalle_ordenes):
-- Escenario positivo: Se registra en auditoria el detalle
-- y el descuento de inventario hecho.
-- ============================================================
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
        CURRENT_USER(),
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

-- ============================================================
-- TRIGGER 3 (AFTER UPDATE en ordenes):
-- Escenario positivo C: cancelar venta devuelve stock y audita.
-- Cuando una orden pasa a 'cancelado' estando en otro estado,
-- devuelve el stock y registra la cancelación en auditoria.
-- ============================================================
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
            CURRENT_USER(),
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

-- Verificar DEFINER y existencia de 3 triggers
SELECT
    TRIGGER_NAME, EVENT_MANIPULATION, EVENT_OBJECT_TABLE, ACTION_TIMING, DEFINER
FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = 'taqueria'
ORDER BY TRIGGER_NAME;  