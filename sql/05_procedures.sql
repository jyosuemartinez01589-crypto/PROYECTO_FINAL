-- ==========================================
-- TAQUERIA - 05_procedures.sql
-- 
-- Procedimientos (v2: corte por cajero, cancelaciones, devoluciones, reportes financieros)  
-- 
-- ==========================================
-- Siete reportes y dos procesos que modifican datos 
-- (cerrar caja y registrar pagos).
USE taqueria;

-- ========================================== 
-- P1: RESUMEN DEL DASHBOARD
-- Se calculan siete números sueltos para la pantalla principal:
-- ventas y total de hoy, ventas y total del mes, órdenes activas,
-- insumos con stock bajo y ticket promedio del mes.
-- ==========================================
DROP PROCEDURE IF EXISTS sp_reporte_resumen_dashboard;

DELIMITER $$
CREATE PROCEDURE sp_reporte_resumen_dashboard(
    OUT p_ventas_hoy INT,
    OUT p_ingreso_hoy DECIMAL(12,2),
    OUT p_ventas_mes INT,
    OUT p_ingreso_mes DECIMAL(12,2),
    OUT p_ordenes_activas INT,
    OUT p_insumos_stock_bajo INT,
    OUT p_ticket_mes DECIMAL(12,2)
)
BEGIN
    -- Ventas de hoy: 
    -- Se usa rango de fechas y no DATE(fecha_hora) para no perder
    -- el índice. COALESCE para que salga 0 si no hay ventas.
    SELECT COUNT(*), COALESCE(SUM(total), 0)
      INTO p_ventas_hoy, p_ingreso_hoy
      FROM ventas
     WHERE fecha_hora >= CURDATE()
       AND fecha_hora <  CURDATE() + INTERVAL 1 DAY;

    -- Ventas del mes en curso
    SELECT COUNT(*), COALESCE(SUM(total), 0), COALESCE(ROUND(AVG(total), 2), 0)
      INTO p_ventas_mes, p_ingreso_mes, p_ticket_mes
      FROM ventas
     WHERE fecha_hora >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
       AND fecha_hora <  DATE_FORMAT(CURDATE(), '%Y-%m-01') + INTERVAL 1 MONTH;

    -- Órdenes activas: las que aún no se entregan ni se cancelan. Se
    -- leen de ordenes y no de ventas, porque una orden en cocina
    -- todavía no tiene venta.
    SELECT COUNT(*)
      INTO p_ordenes_activas
      FROM ordenes
     WHERE estado IN ('pendiente', 'preparando', 'listo');

    -- Insumos por debajo de su mínimo: se comparan dos columnas de la
    -- misma fila (stock contra stock_minimo).
    SELECT COUNT(*)
      INTO p_insumos_stock_bajo
      FROM inventario
     WHERE stock < stock_minimo;
END$$
DELIMITER ;

-- ============================================================
-- P2: VENTAS POR DÍA EN UN RANGO DE FECHAS
-- Se muestra, para cada día entre p_desde y p_hasta, cuántas ventas
-- hubo, cuánto se ingresó, el ticket promedio y cuántas ventas
-- fueron del local y cuántas en línea.

-- Se usa: CALL sp_reporte_ventas_periodo('2026-11-16','2026-11-21');
-- ============================================================
DROP PROCEDURE IF EXISTS sp_reporte_ventas_periodo;

DELIMITER $$
CREATE PROCEDURE sp_reporte_ventas_periodo(
    IN p_desde DATE,
    IN p_hasta DATE
)
BEGIN
    -- Revición de fechas
    IF p_desde IS NULL OR p_hasta IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Las fechas desde y hasta son obligatorias.';
    END IF;

    IF p_desde > p_hasta THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'La fecha desde no puede ser mayor que la fecha hasta.';
    END IF;

    -- El JOIN con ordenes es para saber si fue local o en línea, porque
    -- ese dato no está en ventas. SUM(condición) funciona como contador:
    -- suma 1 cuando se cumple y 0 cuando no. El "+ 1 día" del final es
    -- para que entre todo el último día del rango.
    SELECT DATE(v.fecha_hora) AS dia,
           COUNT(*) AS num_ventas,
           SUM(v.total) AS ingreso,
           ROUND(AVG(v.total), 2) AS ticket_promedio,
           SUM(o.tipo_orden = 'local') AS ventas_local,
           SUM(o.tipo_orden = 'linea') AS ventas_linea
      FROM ventas v
      JOIN ordenes o ON o.id_orden = v.id_orden
     WHERE v.fecha_hora >= p_desde
       AND v.fecha_hora <  p_hasta + INTERVAL 1 DAY
     GROUP BY DATE(v.fecha_hora)
     ORDER BY dia;
END$$
DELIMITER ;

-- ============================================================
-- P3: TOP DE PLATILLOS MÁS VENDIDOS
-- Ordena los platillos por piezas vendidas y devuelve solo los
-- primeros 5
-- ============================================================
DROP PROCEDURE IF EXISTS sp_reporte_top_platillos;

DELIMITER $$
CREATE PROCEDURE sp_reporte_top_platillos(
    IN p_desde  DATE,
    IN p_hasta  DATE,
    IN p_limite INT
)
BEGIN
    -- Validación del rango de fechas.
    IF p_desde IS NULL OR p_hasta IS NULL OR p_desde > p_hasta THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Rango de fechas invalido.';
    END IF;

    -- Un top de 0 o de -3 platillos no tiene sentido

    IF p_limite IS NULL OR p_limite <= 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El limite debe ser un entero mayor que 0.';
    END IF;

    -- Se juntan tres tablas: detalle (qué se vendió), ordenes (para el
    -- estado y la fecha) y platillos (para el nombre). Solo cuentan las
    -- órdenes entregadas; una cancelada no es una venta real.
    SELECT p.id_platillo,
           p.nombre,
           SUM(d.cantidad) AS unidades_vendidas,
           SUM(d.subtotal) AS ingreso
      FROM detalle_ordenes d
      JOIN ordenes as o ON o.id_orden    = d.id_orden
      JOIN platillos as p ON p.id_platillo = d.id_platillo
     WHERE o.estado = 'entregado'
       AND o.fecha_hora >= p_desde
       AND o.fecha_hora <  p_hasta + INTERVAL 1 DAY
     GROUP BY p.id_platillo, p.nombre
     ORDER BY unidades_vendidas DESC, ingreso DESC
     LIMIT p_limite;
END$$
DELIMITER ;

-- ============================================================
-- P4: INSUMOS CON STOCK BAJO Y COSTO DE REPOSICIÓN
-- Se listan los insumos que están por debajo de su mínimo,
-- cuánto les falta y cuánto dinero haría falta para reponerlos, 
-- usando el último precio al que se compraron.
-- ============================================================
DROP PROCEDURE IF EXISTS sp_reporte_stock_bajo;

DELIMITER $$
CREATE PROCEDURE sp_reporte_stock_bajo()
BEGIN
    -- Se usa una subconsulta en el FROM (tabla derivada "t") para
    -- calcular faltante y ultimo_precio una sola vez. Así el SELECT
    -- externo puede multiplicarlos sin repetir la lógica; en SQL no se
    -- puede reutilizar un alias calculado dentro del mismo SELECT.
    SELECT t.id_inventario,
           t.insumo,
           t.unidad_medida,
           t.stock,
           t.stock_minimo,
           t.faltante,
           t.ultimo_precio,
           ROUND(t.faltante * COALESCE(t.ultimo_precio, 0), 2) AS inversion_reposicion
      FROM (
            SELECT i.id_inventario,
                   i.nombre AS insumo,
                   i.unidad_medida,
                   i.stock,
                   i.stock_minimo,
                   (i.stock_minimo - i.stock) AS faltante,
                   -- Precio de la compra recibida más reciente de este insumo.
                   -- Las pendientes o canceladas no cuentan porque no llegaron.
                   (SELECT dc.precio_unitario
                      FROM detalle_compras dc
                      JOIN compras c ON c.id_compra = dc.id_compra
                     WHERE dc.id_inventario = i.id_inventario
                       AND c.estado = 'recibida'
                     ORDER BY c.fecha_recepcion DESC
                     LIMIT 1) AS ultimo_precio
              FROM inventario i
             WHERE i.stock < i.stock_minimo
           ) t
     ORDER BY t.faltante DESC;
END$$
DELIMITER ;

-- ============================================================
-- P5: VENTAS POR CAJERA/O EN UN RANGO
-- Se muestra cuántas ventas y cuánto dinero cobró cada cajera en el
-- periodo. Las que no cobraron nada también aparecen, con 0.
-- ============================================================
DROP PROCEDURE IF EXISTS sp_reporte_ventas_empleado;

DELIMITER $$
CREATE PROCEDURE sp_reporte_ventas_empleado(
    IN p_desde DATE,
    IN p_hasta DATE
)
BEGIN
    IF p_desde IS NULL OR p_hasta IS NULL OR p_desde > p_hasta THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Rango de fechas invalido.';
    END IF;

    -- las fechas van en el ON del LEFT JOIN y no en el
    -- WHERE. Si estuvieran en el WHERE, las cajeras sin ventas en ese
    -- rango se perderían y el LEFT JOIN no serviría de nada.
    -- COUNT(v.id_venta) da 0 cuando no hay ventas; COUNT(*) daría 1.
    
    SELECT e.id_empleado,
           e.nombre,
           e.puesto,
           COUNT(v.id_venta) AS num_ventas,
           COALESCE(SUM(v.total), 0) AS total_cobrado,
           COALESCE(ROUND(AVG(v.total), 2), 0) AS ticket_promedio
      FROM empleados as e
      LEFT JOIN ventas v
             ON v.id_empleado = e.id_empleado
            AND v.fecha_hora >= p_desde
            AND v.fecha_hora <  p_hasta + INTERVAL 1 DAY
     WHERE e.puesto LIKE 'Cajer%'
       AND e.activo = 1
     GROUP BY e.id_empleado, e.nombre, e.puesto
     ORDER BY total_cobrado DESC;
END$$
DELIMITER ;

-- ============================================================
-- P6: CONSUMO DE INSUMOS Y DÍAS DE INVENTARIO (CURSOR)
-- Para cada insumo calcula cuánto se gastó en el rango y para cuántos
-- días alcanza lo que queda. El gasto no está guardado en ningún lado,
-- se saca de las recetas: cantidad de la receta × piezas vendidas.
-- El cursor recorre los insumos uno por uno y va llenando una tabla
-- temporal con los resultados.
-- ============================================================
DROP PROCEDURE IF EXISTS sp_reporte_consumo_insumos;

DELIMITER $$
CREATE PROCEDURE sp_reporte_consumo_insumos(
    IN p_desde DATE,
    IN p_hasta DATE
)
BEGIN
    -- Variables donde se guardan los datos de cada insumo mientras
    -- el cursor avanza, y los valores calculados
    DECLARE v_id INT UNSIGNED;
    DECLARE v_nombre VARCHAR(120);
    DECLARE v_unidad VARCHAR(10);
    DECLARE v_stock DECIMAL(10,3);
    DECLARE v_consumo DECIMAL(12,3);
    DECLARE v_diario DECIMAL(12,3);
    DECLARE v_dias_rest DECIMAL(10,1);
    DECLARE v_estado VARCHAR(20);
    DECLARE v_dias_periodo INT;
    -- Bandera que indica que el cursor ya no tiene más filas
    DECLARE v_fin          TINYINT(1) DEFAULT 0;

    -- El cursor: la lista de insumos que se van a recorrer 
    DECLARE cur_insumos CURSOR FOR
        SELECT id_inventario, nombre, unidad_medida, stock
          FROM inventario
         ORDER BY nombre;

    -- Cuando el cursor ya no tiene más filas, MySQL avisa con NOT FOUND.
    -- Este handler evita el error y solo enciende la bandera v_fin.
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_fin = 1;

    IF p_desde IS NULL OR p_hasta IS NULL OR p_desde > p_hasta THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Rango de fechas invalido.';
    END IF;

    -- Días del rango. Lleva +1 porque cuenta el primer y el último día
    SET v_dias_periodo = DATEDIFF(p_hasta, p_desde) + 1;

    -- Tabla temporal donde se arma el reporte fila por fila.
    -- Guarda el resultado de cada insumo, desaparece al cerrar la sesión
    DROP TEMPORARY TABLE IF EXISTS tmp_consumo_insumos;
    CREATE TEMPORARY TABLE tmp_consumo_insumos (
        id_inventario   INT UNSIGNED,
        insumo VARCHAR(120),
        unidad VARCHAR(10),
        stock_actual DECIMAL(10,3),
        consumo_periodo DECIMAL(12,3),
        consumo_diario DECIMAL(12,3),
        dias_restantes DECIMAL(10,1) NULL,
        estado VARCHAR(20)
    );

    OPEN cur_insumos;

    leer_insumos: LOOP
        -- Trae el siguiente insumo. Si ya no hay, v_fin queda en 1 y salimos.
        FETCH cur_insumos INTO v_id, v_nombre, v_unidad, v_stock;
        IF v_fin = 1 THEN
            LEAVE leer_insumos;
        END IF;

        -- Consumo de este insumo: se cruzan recetas (cuánto lleva cada
        -- platillo) con detalle_ordenes (cuántos se vendieron). Se
        -- excluyen las canceladas porque esa comida nunca se preparó.
        SELECT COALESCE(SUM(r.cantidad * d.cantidad), 0)
          INTO v_consumo
          FROM recetas r
          JOIN detalle_ordenes d ON d.id_platillo = r.id_platillo
          JOIN ordenes o         ON o.id_orden    = d.id_orden
         WHERE r.id_inventario = v_id
           AND o.estado <> 'cancelado'
           AND o.fecha_hora >= p_desde
           AND o.fecha_hora <  p_hasta + INTERVAL 1 DAY;

        -- Consumo promedio por día en el periodo.
        SET v_diario = v_consumo / v_dias_periodo;

        -- Días que alcanza el stock = stock actual / consumo diario.
        -- Si no hubo consumo se deja NULL, porque dividir entre 0
        -- daría error o un valor sin sentido.
        IF v_diario > 0 THEN
            SET v_dias_rest = ROUND(v_stock / v_diario, 1);
        ELSE
            SET v_dias_rest = NULL;
        END IF;

        -- Etiqueta según qué tan urgente sea comprar
        SET v_estado = CASE
            WHEN v_dias_rest IS NULL THEN 'SIN CONSUMO'
            WHEN v_dias_rest < 3 THEN 'CRITICO'
            WHEN v_dias_rest < 7 THEN 'BAJO'
            ELSE 'OK'
        END;

        -- Se guarda el renglón de este insumo en la tabla temporal.
        INSERT INTO tmp_consumo_insumos
        VALUES (v_id, v_nombre, v_unidad, v_stock,
                v_consumo, v_diario, v_dias_rest, v_estado);
    END LOOP;

    CLOSE cur_insumos;

    -- Resultado final: arriba los que se acaban antes (los más
    -- urgentes) y al final los SIN CONSUMO. "dias_restantes IS NULL"
    -- vale 1 para los NULL, así que los manda al final.
    SELECT *
      FROM tmp_consumo_insumos
     ORDER BY dias_restantes IS NULL, dias_restantes;

    DROP TEMPORARY TABLE IF EXISTS tmp_consumo_insumos;
END$$
DELIMITER ;

-- ============================================================
-- P7: PLATILLOS QUE NO SE VENDIERON EN UN RANGO
-- Lista los platillos que no se vendieron nada en el rango. Sirve
-- para ver qué conviene promocionar o quitar del menú.
-- Se hace con un LEFT JOIN contra los platillos que sí se vendieron
-- y nos quedamos con los que no encuentran pareja (IS NULL).
-- ============================================================
DROP PROCEDURE IF EXISTS sp_reporte_platillos_sin_venta;

DELIMITER $$
CREATE PROCEDURE sp_reporte_platillos_sin_venta(
    IN p_desde DATE,
    IN p_hasta DATE
)
BEGIN
    IF p_desde IS NULL OR p_hasta IS NULL OR p_desde > p_hasta THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Rango de fechas invalido.';
    END IF;

    SELECT p.id_platillo,
           p.nombre,
           p.precio,
           p.disponible
      FROM platillos p
      LEFT JOIN (

            -- Los platillos que sí se vendieron (DISTINCT para no repetirlos)
            SELECT DISTINCT d.id_platillo
              FROM detalle_ordenes d
              JOIN ordenes o ON o.id_orden = d.id_orden
             WHERE o.estado <> 'cancelado'
               AND o.fecha_hora >= p_desde
               AND o.fecha_hora <  p_hasta + INTERVAL 1 DAY
           ) vendidos ON vendidos.id_platillo = p.id_platillo
     -- Sin pareja en "vendidos" = el platillo nunca se vendió.
     WHERE vendidos.id_platillo IS NULL
     ORDER BY p.nombre;
END$$
DELIMITER ;

-- ============================================================
-- P8: CERRAR UN CORTE DE CAJA
-- Cierra un corte que sigue abierto. Suma SOLO los pagos que cobro el
-- cajero dueno del corte (pagos.id_empleado) desde que abrio la caja
-- hasta ahora, y calcula cuanto efectivo deberia haber:
--   efectivo_esperado = fondo_inicial + efectivo cobrado
--                       - devoluciones pagadas en efectivo
--   diferencia        = efectivo_contado - efectivo_esperado
-- Si la diferencia sale negativa, falta dinero.
-- (efectivo_esperado no baja de 0: lo exige el CHECK de la tabla.)
-- Va dentro de una transaccion para que no quede un corte a medias.
-- ============================================================
DROP PROCEDURE IF EXISTS sp_cerrar_corte_caja;

DELIMITER $$
CREATE PROCEDURE sp_cerrar_corte_caja(
    IN  p_id_corte_caja INT UNSIGNED,
    IN  p_efectivo_contado DECIMAL(10,2),
    IN  p_observaciones TEXT,
    OUT p_efectivo_esperado DECIMAL(10,2),
    OUT p_diferencia DECIMAL(10,2)
)
BEGIN
    DECLARE v_emp INT UNSIGNED;
    DECLARE v_apertura DATETIME;
    DECLARE v_cierre DATETIME;
    DECLARE v_fondo DECIMAL(10,2);
    DECLARE v_efectivo DECIMAL(10,2);
    DECLARE v_tarjeta DECIMAL(10,2);
    DECLARE v_transf DECIMAL(10,2);
    DECLARE v_dev_efectivo DECIMAL(10,2);
    DECLARE v_ahora DATETIME;

    -- Si algo falla en cualquier paso: se deshace todo (ROLLBACK) y se
    -- vuelve a lanzar el mismo error (RESIGNAL) para no esconderlo.
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF p_efectivo_contado IS NULL OR p_efectivo_contado < 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El efectivo contado es obligatorio y no puede ser negativo.';
    END IF;

    START TRANSACTION;

    -- FOR UPDATE bloquea el corte mientras se trabaja.
    SELECT id_empleado, fecha_apertura, fecha_cierre, fondo_inicial
      INTO v_emp, v_apertura, v_cierre, v_fondo
      FROM cortes_caja
     WHERE id_corte_caja = p_id_corte_caja
       FOR UPDATE;

    IF v_apertura IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El corte de caja no existe.';
    END IF;

    IF v_cierre IS NOT NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El corte de caja ya esta cerrado.';
    END IF;

    SET v_ahora = NOW();

    -- Un solo recorrido de pagos separando por metodo con CASE.
    SELECT COALESCE(SUM(CASE WHEN metodo_pago = 'efectivo'      THEN monto END), 0),
           COALESCE(SUM(CASE WHEN metodo_pago = 'tarjeta'       THEN monto END), 0),
           COALESCE(SUM(CASE WHEN metodo_pago = 'transferencia' THEN monto END), 0)
      INTO v_efectivo, v_tarjeta, v_transf
      FROM pagos
     WHERE id_empleado = v_emp
       AND fecha_hora >= v_apertura
       AND fecha_hora <= v_ahora;

    -- Los reembolsos en efectivo salen del cajon.
    SELECT COALESCE(SUM(monto), 0)
      INTO v_dev_efectivo
      FROM devoluciones
     WHERE id_empleado = v_emp
       AND metodo_reembolso = 'efectivo'
       AND fecha_hora >= v_apertura
       AND fecha_hora <= v_ahora;

    SET p_efectivo_esperado = GREATEST(v_fondo + v_efectivo - v_dev_efectivo, 0);
    SET p_diferencia = p_efectivo_contado - p_efectivo_esperado;

    UPDATE cortes_caja
       SET fecha_cierre = v_ahora,
           total_efectivo = v_efectivo,
           total_tarjeta = v_tarjeta,
           total_transferencia = v_transf,
           total_ventas = v_efectivo + v_tarjeta + v_transf,
           devoluciones_efectivo = v_dev_efectivo,
           efectivo_esperado = p_efectivo_esperado,
           efectivo_contado = p_efectivo_contado,
           diferencia = p_diferencia,
           observaciones = p_observaciones
     WHERE id_corte_caja = p_id_corte_caja;

    INSERT INTO auditoria (usuario, tabla, accion, detalles)
    VALUES (
        USER(),
        'cortes_caja',
        'CERRAR_CORTE_CAJA',
        CONCAT('Corte ID ', p_id_corte_caja,
               ' | Efectivo esperado: ', p_efectivo_esperado,
               ' | Contado: ', p_efectivo_contado,
               ' | Diferencia: ', p_diferencia,
               ' | Total cobrado: ', v_efectivo + v_tarjeta + v_transf,
               ' | Devoluciones en efectivo: ', v_dev_efectivo)
    );

    COMMIT;
END$$
DELIMITER ;

-- ============================================================
-- P9: REGISTRAR UN PAGO Y GENERAR LA VENTA (proceso transaccional)
-- Se registra un pago sobre una orden. Como una orden puede pagarse
-- en partes (pago mixto), el procedimiento se puede llamar varias
-- veces para la misma orden. Cuando la suma de los pagos iguala el
-- total, se crea automaticamente la venta con su folio V-AAAA-NNNN.
-- El pago guarda que cajero lo cobro (para el corte de caja).
--
-- Se hace en una transaccion porque pago y venta deben guardarse
-- juntos: si se guardara el pago pero fallara la venta, la orden
-- quedaria cobrada sin registro de venta.
-- ============================================================
DROP PROCEDURE IF EXISTS sp_registrar_pago;

DELIMITER $$
CREATE PROCEDURE sp_registrar_pago(
    IN  p_id_orden INT UNSIGNED,
    IN  p_metodo_pago VARCHAR(20),
    IN  p_monto DECIMAL(10,2),
    IN  p_id_empleado INT UNSIGNED,
    OUT p_saldo_pendiente DECIMAL(10,2),
    OUT p_folio_venta VARCHAR(20)
)
BEGIN
    DECLARE v_estado VARCHAR(20);
    DECLARE v_total DECIMAL(10,2);
    DECLARE v_folio_orden VARCHAR(20);
    DECLARE v_pagado DECIMAL(10,2);
    DECLARE v_saldo DECIMAL(10,2);
    DECLARE v_emp_ok INT DEFAULT 0;
    DECLARE v_venta INT DEFAULT 0;
    DECLARE v_sec INT;
    DECLARE v_msg VARCHAR(200);

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    SET p_saldo_pendiente = NULL;
    SET p_folio_venta = NULL;

    IF p_monto IS NULL OR p_monto <= 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El monto debe ser mayor que 0.';
    END IF;

    IF p_metodo_pago IS NULL
       OR p_metodo_pago NOT IN ('efectivo', 'tarjeta', 'transferencia') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Metodo de pago invalido (efectivo, tarjeta o transferencia).';
    END IF;

    START TRANSACTION;

    -- Se bloquea la orden para que dos cajeros no la cobren al mismo tiempo.
    -- (CORRECCION: ahora tambien se lee el folio, que se usa en la auditoria.)
    SELECT estado, total, folio
      INTO v_estado, v_total, v_folio_orden
      FROM ordenes
     WHERE id_orden = p_id_orden
       FOR UPDATE;

    IF v_estado IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'La orden no existe.';
    END IF;

    IF v_estado = 'cancelado' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'No se puede cobrar una orden cancelada.';
    END IF;

    SELECT COUNT(*) INTO v_emp_ok
      FROM empleados
     WHERE id_empleado = p_id_empleado
       AND activo = 1;

    IF v_emp_ok = 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El empleado no existe o esta inactivo.';
    END IF;

    SELECT COUNT(*) INTO v_venta
      FROM ventas
     WHERE id_orden = p_id_orden;

    IF v_venta > 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'La orden ya fue pagada y cerrada como venta.';
    END IF;

    SELECT COALESCE(SUM(monto), 0) INTO v_pagado
      FROM pagos
     WHERE id_orden = p_id_orden;

    SET v_saldo = v_total - v_pagado;

    IF p_monto > v_saldo THEN
        SET v_msg = CONCAT('El monto excede el saldo pendiente de la orden (',
                           v_saldo, ').');
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    INSERT INTO pagos (id_orden, metodo_pago, monto, id_empleado)
    VALUES (p_id_orden, p_metodo_pago, p_monto, p_id_empleado);

    SET v_saldo = v_saldo - p_monto;

    IF v_saldo = 0 THEN
        SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(folio, '-', -1) AS UNSIGNED)), 0) + 1
          INTO v_sec
          FROM ventas
         WHERE folio LIKE CONCAT('V-', YEAR(NOW()), '-%');

        SET p_folio_venta = CONCAT('V-', YEAR(NOW()), '-', LPAD(v_sec, 4, '0'));

        INSERT INTO ventas (folio, id_orden, id_empleado, total)
        VALUES (p_folio_venta, p_id_orden, p_id_empleado, v_total);

        INSERT INTO auditoria (usuario, tabla, accion, detalles)
        VALUES (
            USER(),
            'ventas',
            'CREAR_VENTA',
            CONCAT('Venta ', p_folio_venta,
                   ' | Orden ', v_folio_orden,
                   ' | Total: ', v_total)
        );
    END IF;

    SET p_saldo_pendiente = v_saldo;

    COMMIT;
END$$
DELIMITER ;

-- ============================================================
-- P10: ABRIR UN CORTE DE CAJA
-- Un cajero solo puede tener un corte abierto a la vez. Crea el corte
-- con la hora actual y el fondo inicial con el que arranca la caja.
-- ============================================================
DROP PROCEDURE IF EXISTS sp_abrir_corte_caja;

DELIMITER $$
CREATE PROCEDURE sp_abrir_corte_caja(
    IN  p_id_empleado INT UNSIGNED,
    IN  p_fondo_inicial DECIMAL(10,2),
    OUT p_id_corte_caja INT UNSIGNED
)
BEGIN
    DECLARE v_emp_ok INT DEFAULT 0;
    DECLARE v_abiertos INT DEFAULT 0;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    SET p_id_corte_caja = NULL;

    IF p_fondo_inicial IS NULL OR p_fondo_inicial < 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El fondo inicial es obligatorio y no puede ser negativo.';
    END IF;

    START TRANSACTION;

    SELECT COUNT(*) INTO v_emp_ok
      FROM empleados
     WHERE id_empleado = p_id_empleado
       AND activo = 1;

    IF v_emp_ok = 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El empleado no existe o esta inactivo.';
    END IF;

    SELECT COUNT(*) INTO v_abiertos
      FROM cortes_caja
     WHERE id_empleado = p_id_empleado
       AND fecha_cierre IS NULL
       FOR UPDATE;

    IF v_abiertos > 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Ya tienes un corte de caja abierto. Cierralo antes de abrir otro.';
    END IF;

    INSERT INTO cortes_caja (id_empleado, fecha_apertura, fondo_inicial)
    VALUES (p_id_empleado, NOW(), p_fondo_inicial);

    SET p_id_corte_caja = LAST_INSERT_ID();

    COMMIT;
END$$
DELIMITER ;

-- ============================================================
-- P11: CANCELAR UNA ORDEN
-- Reglas:
--   * Solo se cancelan ordenes que NO estan entregadas, NO estan cobradas
--     y NO tienen pagos (si ya se cobro, se hace una devolucion).
--   * El motivo es obligatorio y queda guardado con quien cancelo.
--   * p_solo_propias = 1 (perfil mesero): solo ordenes PENDIENTES que el
--     mismo empleado tomo. p_solo_propias = 0 (cajero/admin): cualquiera.
--   * Al cancelar, el trigger trg_ordenes_au_cancelar_stock_auditoria
--     devuelve el stock; aqui se libera la mesa si ya no tiene mas ordenes.
-- ============================================================
DROP PROCEDURE IF EXISTS sp_cancelar_orden;

DELIMITER $$
CREATE PROCEDURE sp_cancelar_orden(
    IN p_id_orden INT UNSIGNED,
    IN p_id_empleado INT UNSIGNED,
    IN p_motivo VARCHAR(200),
    IN p_solo_propias TINYINT
)
BEGIN
    DECLARE v_estado VARCHAR(20);
    DECLARE v_emp_orden INT UNSIGNED;
    DECLARE v_emp_ok INT DEFAULT 0;
    DECLARE v_ventas INT DEFAULT 0;
    DECLARE v_pagado DECIMAL(10,2);
    DECLARE v_motivo VARCHAR(200);

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    SET v_motivo = TRIM(COALESCE(p_motivo, ''));

    IF CHAR_LENGTH(v_motivo) < 3 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Escribe el motivo de la cancelacion (minimo 3 caracteres).';
    END IF;

    START TRANSACTION;

    SELECT estado, id_empleado
      INTO v_estado, v_emp_orden
      FROM ordenes
     WHERE id_orden = p_id_orden
       FOR UPDATE;

    IF v_estado IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'La orden no existe.';
    END IF;

    SELECT COUNT(*) INTO v_emp_ok
      FROM empleados
     WHERE id_empleado = p_id_empleado
       AND activo = 1;

    IF v_emp_ok = 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El empleado no existe o esta inactivo.';
    END IF;

    IF v_estado = 'cancelado' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'La orden ya esta cancelada.';
    END IF;

    IF v_estado = 'entregado' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'No se puede cancelar una orden entregada; registra una devolucion.';
    END IF;

    SELECT COUNT(*) INTO v_ventas
      FROM ventas
     WHERE id_orden = p_id_orden;

    SELECT COALESCE(SUM(monto), 0) INTO v_pagado
      FROM pagos
     WHERE id_orden = p_id_orden;

    IF v_ventas > 0 OR v_pagado > 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'La orden ya tiene pagos registrados; registra una devolucion.';
    END IF;

    IF p_solo_propias = 1 THEN
        IF v_estado <> 'pendiente' OR v_emp_orden IS NULL OR v_emp_orden <> p_id_empleado THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Solo puedes cancelar tus propias ordenes mientras estan pendientes.';
        END IF;
    END IF;

    UPDATE ordenes
       SET estado = 'cancelado',
           motivo_cancelacion = v_motivo,
           cancelado_por = p_id_empleado
     WHERE id_orden = p_id_orden;

    -- Libera la mesa si no queda otra orden activa en ella.
    UPDATE mesas AS m
      JOIN pedidos_locales AS pl ON pl.id_mesa = m.id_mesa
       SET m.estado = 'libre'
     WHERE pl.id_orden = p_id_orden
       AND NOT EXISTS (
            SELECT 1
              FROM pedidos_locales AS pl2
              JOIN ordenes AS o2 ON o2.id_orden = pl2.id_orden
             WHERE pl2.id_mesa = m.id_mesa
               AND o2.id_orden <> p_id_orden
               AND o2.estado IN ('pendiente', 'preparando', 'listo')
       );

    COMMIT;
END$$
DELIMITER ;

-- ============================================================
-- P12: REGISTRAR UNA DEVOLUCION
-- Reembolsa dinero de una orden que ya tiene pagos. La suma de las
-- devoluciones de una orden nunca puede pasar de lo cobrado. Genera el
-- folio D-AAAA-NNNN. El reembolso en efectivo baja el efectivo esperado
-- del corte del cajero que lo hizo.
-- ============================================================
DROP PROCEDURE IF EXISTS sp_registrar_devolucion;

DELIMITER $$
CREATE PROCEDURE sp_registrar_devolucion(
    IN  p_id_orden INT UNSIGNED,
    IN  p_monto DECIMAL(10,2),
    IN  p_metodo VARCHAR(20),
    IN  p_motivo VARCHAR(200),
    IN  p_id_empleado INT UNSIGNED,
    OUT p_folio VARCHAR(20),
    OUT p_restante DECIMAL(10,2)
)
BEGIN
    DECLARE v_estado VARCHAR(20);
    DECLARE v_pagado DECIMAL(10,2);
    DECLARE v_devuelto DECIMAL(10,2);
    DECLARE v_disponible DECIMAL(10,2);
    DECLARE v_emp_ok INT DEFAULT 0;
    DECLARE v_sec INT;
    DECLARE v_motivo VARCHAR(200);
    DECLARE v_msg VARCHAR(200);

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    SET p_folio = NULL;
    SET p_restante = NULL;
    SET v_motivo = TRIM(COALESCE(p_motivo, ''));

    IF p_monto IS NULL OR p_monto <= 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El monto a devolver debe ser mayor que 0.';
    END IF;

    IF p_metodo IS NULL
       OR p_metodo NOT IN ('efectivo', 'tarjeta', 'transferencia') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Metodo de reembolso invalido (efectivo, tarjeta o transferencia).';
    END IF;

    IF CHAR_LENGTH(v_motivo) < 3 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Escribe el motivo de la devolucion (minimo 3 caracteres).';
    END IF;

    START TRANSACTION;

    SELECT estado
      INTO v_estado
      FROM ordenes
     WHERE id_orden = p_id_orden
       FOR UPDATE;

    IF v_estado IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'La orden no existe.';
    END IF;

    SELECT COUNT(*) INTO v_emp_ok
      FROM empleados
     WHERE id_empleado = p_id_empleado
       AND activo = 1;

    IF v_emp_ok = 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El empleado no existe o esta inactivo.';
    END IF;

    SELECT COALESCE(SUM(monto), 0) INTO v_pagado
      FROM pagos
     WHERE id_orden = p_id_orden;

    IF v_pagado = 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'La orden no tiene pagos: no hay nada que devolver.';
    END IF;

    SELECT COALESCE(SUM(monto), 0) INTO v_devuelto
      FROM devoluciones
     WHERE id_orden = p_id_orden;

    SET v_disponible = v_pagado - v_devuelto;

    IF p_monto > v_disponible THEN
        SET v_msg = CONCAT('El monto excede lo que aun se puede devolver de esta orden (',
                           v_disponible, ').');
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(folio, '-', -1) AS UNSIGNED)), 0) + 1
      INTO v_sec
      FROM devoluciones
     WHERE folio LIKE CONCAT('D-', YEAR(NOW()), '-%');

    SET p_folio = CONCAT('D-', YEAR(NOW()), '-', LPAD(v_sec, 4, '0'));

    INSERT INTO devoluciones (folio, id_orden, id_empleado, monto, metodo_reembolso, motivo)
    VALUES (p_folio, p_id_orden, p_id_empleado, p_monto, p_metodo, v_motivo);

    SET p_restante = v_disponible - p_monto;

    COMMIT;
END$$
DELIMITER ;

-- ============================================================
-- P13: SIGUIENTE FOLIO DE ORDEN (O-AAAA-NNNN)
-- Lo usan el mesero y el portal del cliente, que no pueden leer todas las
-- ordenes. Si dos personas piden el folio al mismo tiempo y se repite,
-- el UNIQUE de ordenes.folio lo rechaza y la app reintenta.
-- ============================================================
DROP PROCEDURE IF EXISTS sp_siguiente_folio_orden;

DELIMITER $$
CREATE PROCEDURE sp_siguiente_folio_orden(
    OUT p_folio VARCHAR(20)
)
BEGIN
    DECLARE v_sec INT;

    SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(folio, '-', -1) AS UNSIGNED)), 0) + 1
      INTO v_sec
      FROM ordenes
     WHERE folio LIKE CONCAT('O-', YEAR(NOW()), '-%');

    SET p_folio = CONCAT('O-', YEAR(NOW()), '-', LPAD(v_sec, 4, '0'));
END$$
DELIMITER ;

-- ============================================================
-- P14: INVERSION EN INGREDIENTES (reporte para el auditor)
-- Lo que se compro a proveedores (solo compras RECIBIDAS) en el rango,
-- agrupado por insumo: cantidad, costo promedio e inversion.
-- ============================================================
DROP PROCEDURE IF EXISTS sp_reporte_inversion_ingredientes;

DELIMITER $$
CREATE PROCEDURE sp_reporte_inversion_ingredientes(
    IN p_desde DATE,
    IN p_hasta DATE
)
BEGIN
    IF p_desde IS NULL OR p_hasta IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Las fechas son obligatorias.';
    END IF;

    IF p_desde > p_hasta THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'La fecha inicial no puede ser mayor que la final.';
    END IF;

    SELECT
        i.id_inventario,
        i.nombre AS insumo,
        i.unidad_medida,
        SUM(dc.cantidad) AS cantidad_comprada,
        ROUND(SUM(dc.subtotal) / NULLIF(SUM(dc.cantidad), 0), 2) AS costo_promedio,
        SUM(dc.subtotal) AS inversion,
        COUNT(DISTINCT c.id_compra) AS num_compras
    FROM compras c
    INNER JOIN detalle_compras dc ON dc.id_compra = c.id_compra
    INNER JOIN inventario i ON i.id_inventario = dc.id_inventario
    WHERE c.estado = 'recibida'
      AND COALESCE(c.fecha_recepcion, c.fecha_compra) >= p_desde
      AND COALESCE(c.fecha_recepcion, c.fecha_compra) < DATE_ADD(p_hasta, INTERVAL 1 DAY)
    GROUP BY i.id_inventario, i.nombre, i.unidad_medida
    ORDER BY inversion DESC;
END$$
DELIMITER ;

-- ============================================================
-- P15: PAGO DE EMPLEADOS (reporte para el auditor)
-- Lo pagado de nomina en el rango (por fecha de pago), por empleado.
-- ============================================================
DROP PROCEDURE IF EXISTS sp_reporte_pago_empleados;

DELIMITER $$
CREATE PROCEDURE sp_reporte_pago_empleados(
    IN p_desde DATE,
    IN p_hasta DATE
)
BEGIN
    IF p_desde IS NULL OR p_hasta IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Las fechas son obligatorias.';
    END IF;

    IF p_desde > p_hasta THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'La fecha inicial no puede ser mayor que la final.';
    END IF;

    SELECT
        e.id_empleado,
        e.nombre,
        e.puesto,
        e.salario AS salario_mensual,
        COUNT(pn.id_pago_nomina) AS num_pagos,
        SUM(pn.monto) AS total_pagado,
        MAX(pn.fecha_pago) AS ultimo_pago
    FROM pagos_nomina pn
    INNER JOIN empleados e ON e.id_empleado = pn.id_empleado
    WHERE pn.fecha_pago BETWEEN p_desde AND p_hasta
    GROUP BY e.id_empleado, e.nombre, e.puesto, e.salario
    ORDER BY total_pagado DESC;
END$$
DELIMITER ;

-- ============================================================
-- P16: GASTOS GENERALES POR CATEGORIA (reporte para el auditor)
-- Usa GROUP BY + HAVING (solo categorias con gasto) y calcula el
-- porcentaje de cada categoria sobre el total del rango.
-- ============================================================
DROP PROCEDURE IF EXISTS sp_reporte_gastos_generales;

DELIMITER $$
CREATE PROCEDURE sp_reporte_gastos_generales(
    IN p_desde DATE,
    IN p_hasta DATE
)
BEGIN
    DECLARE v_total DECIMAL(12,2);

    IF p_desde IS NULL OR p_hasta IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Las fechas son obligatorias.';
    END IF;

    IF p_desde > p_hasta THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'La fecha inicial no puede ser mayor que la final.';
    END IF;

    SELECT COALESCE(SUM(monto), 0) INTO v_total
      FROM gastos
     WHERE fecha BETWEEN p_desde AND p_hasta;

    SELECT
        categoria,
        COUNT(*) AS num_gastos,
        SUM(monto) AS total,
        CASE WHEN v_total > 0
             THEN ROUND(SUM(monto) / v_total * 100, 2)
             ELSE 0
        END AS porcentaje
    FROM gastos
    WHERE fecha BETWEEN p_desde AND p_hasta
    GROUP BY categoria
    HAVING SUM(monto) > 0
    ORDER BY total DESC;
END$$
DELIMITER ;

-- ============================================================
-- P17: ESTADO DE RESULTADOS / GANANCIA NETA (reporte para el auditor)
--   ingresos netos  = ventas cobradas - devoluciones
--   egresos         = inversion en ingredientes (compras recibidas)
--                     + pago de empleados + gastos generales
--   ganancia neta   = ingresos netos - egresos
-- Devuelve una sola fila con cada concepto y el margen en porcentaje.
-- ============================================================
DROP PROCEDURE IF EXISTS sp_reporte_ganancia_neta;

DELIMITER $$
CREATE PROCEDURE sp_reporte_ganancia_neta(
    IN p_desde DATE,
    IN p_hasta DATE
)
BEGIN
    DECLARE v_ventas DECIMAL(12,2);
    DECLARE v_dev DECIMAL(12,2);
    DECLARE v_ingresos DECIMAL(12,2);
    DECLARE v_inversion DECIMAL(12,2);
    DECLARE v_nomina DECIMAL(12,2);
    DECLARE v_gastos DECIMAL(12,2);
    DECLARE v_egresos DECIMAL(12,2);
    DECLARE v_ganancia DECIMAL(12,2);

    IF p_desde IS NULL OR p_hasta IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Las fechas son obligatorias.';
    END IF;

    IF p_desde > p_hasta THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'La fecha inicial no puede ser mayor que la final.';
    END IF;

    SELECT COALESCE(SUM(total), 0) INTO v_ventas
      FROM ventas
     WHERE fecha_hora >= p_desde
       AND fecha_hora < DATE_ADD(p_hasta, INTERVAL 1 DAY);

    SELECT COALESCE(SUM(monto), 0) INTO v_dev
      FROM devoluciones
     WHERE fecha_hora >= p_desde
       AND fecha_hora < DATE_ADD(p_hasta, INTERVAL 1 DAY);

    SELECT COALESCE(SUM(total), 0) INTO v_inversion
      FROM compras
     WHERE estado = 'recibida'
       AND COALESCE(fecha_recepcion, fecha_compra) >= p_desde
       AND COALESCE(fecha_recepcion, fecha_compra) < DATE_ADD(p_hasta, INTERVAL 1 DAY);

    SELECT COALESCE(SUM(monto), 0) INTO v_nomina
      FROM pagos_nomina
     WHERE fecha_pago BETWEEN p_desde AND p_hasta;

    SELECT COALESCE(SUM(monto), 0) INTO v_gastos
      FROM gastos
     WHERE fecha BETWEEN p_desde AND p_hasta;

    SET v_ingresos = v_ventas - v_dev;
    SET v_egresos = v_inversion + v_nomina + v_gastos;
    SET v_ganancia = v_ingresos - v_egresos;

    SELECT
        v_ventas    AS ventas_brutas,
        v_dev       AS devoluciones,
        v_ingresos  AS ingresos_netos,
        v_inversion AS inversion_ingredientes,
        v_nomina    AS pago_empleados,
        v_gastos    AS gastos_generales,
        v_egresos   AS egresos_totales,
        v_ganancia  AS ganancia_neta,
        CASE WHEN v_ingresos > 0
             THEN ROUND(v_ganancia / v_ingresos * 100, 2)
             ELSE NULL
        END AS margen_pct;
END$$
DELIMITER ;

-- ============================================================
-- PRUEBAS RAPIDAS (con los datos de 02_seed.sql y 02b_seed_demo_volumen.sql)
-- ============================================================
-- CALL sp_reporte_resumen_dashboard(@vh, @ih, @vm, @im, @oa, @sb, @tm);
-- SELECT @vh AS ventas_hoy, @ih AS ingreso_hoy, @vm AS ventas_mes,
-- @im AS ingreso_mes, @oa AS ordenes_activas,
-- @sb AS insumos_stock_bajo, @tm AS ticket_mes;
--
-- CALL sp_reporte_ventas_periodo('2026-11-16', '2026-11-21');
-- CALL sp_reporte_top_platillos('2026-11-16', '2026-11-21', 5);
-- CALL sp_reporte_stock_bajo();                                     -- debe salir el cilantro
-- CALL sp_reporte_ventas_empleado('2026-11-16', '2026-11-21');
-- CALL sp_reporte_consumo_insumos('2026-11-16', '2026-11-21');
-- CALL sp_reporte_platillos_sin_venta('2026-11-16', '2026-11-21');  -- agua de jamaica
--
-- CALL sp_reporte_ventas_periodo('2026-11-21', '2026-11-16');       -- error: fechas al reves
-- CALL sp_reporte_top_platillos('2026-11-16', '2026-11-21', 0);     -- error: limite invalido
--
-- Reportes financieros (auditor):
-- CALL sp_reporte_inversion_ingredientes('2026-11-01', '2026-11-30');
-- CALL sp_reporte_pago_empleados('2026-11-01', '2026-11-30');       -- quincena 1-15 nov
-- CALL sp_reporte_gastos_generales('2026-11-01', '2026-11-30');
-- CALL sp_reporte_ganancia_neta('2026-11-01', '2026-11-30');
--
-- Cobrar la orden 11 (total 294) en pago mixto:
-- CALL sp_registrar_pago(11, 'efectivo', 100.00, 6, @saldo, @folio);
-- SELECT @saldo, @folio;                                            -- 194.00, NULL
-- CALL sp_registrar_pago(11, 'tarjeta', 194.00, 6, @saldo, @folio);
-- SELECT @saldo, @folio;                                            -- 0.00, 'V-2026-NNNN'
-- CALL sp_registrar_pago(11, 'efectivo', 10.00, 6, @saldo, @folio); -- error: ya pagada
-- CALL sp_registrar_pago(9, 'efectivo', 10.00, 6, @saldo, @folio);  -- error: cancelada
--
-- Corte de caja:
-- CALL sp_abrir_corte_caja(6, 500.00, @corte);  SELECT @corte;
-- CALL sp_cerrar_corte_caja(@corte, 500.00, 'Corte de prueba', @esperado, @dif);
-- SELECT @esperado, @dif;
--
-- Cancelar y devolver:
-- CALL sp_cancelar_orden(13, 5, 'Cliente se arrepintio', 1);        -- mesero: su orden pendiente
-- CALL sp_cancelar_orden(7, 2, 'Prueba', 0);                        -- error: ya cobrada
-- CALL sp_registrar_devolucion(7, 44.00, 'efectivo', 'Refrescos calientes', 2, @folio, @rest);
-- SELECT @folio, @rest;
