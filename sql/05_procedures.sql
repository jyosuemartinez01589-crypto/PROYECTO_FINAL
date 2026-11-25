-- ==========================================
-- TAQUERIA - 05_procedures.sql
-- 
-- Procedimientos  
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
-- Cierra un corte que sigue abierto. Suma los pagos desde que abrió
-- la caja hasta ahora, calcula cuánto efectivo debería haber y lo
-- compara contra lo que la cajera contó:
--   efectivo_esperado = fondo_inicial + efectivo cobrado
--   diferencia        = efectivo_contado - efectivo_esperado
-- Si la diferencia sale negativa, falta dinero.
-- Va dentro de una transacción para que no quede un corte a medias
-- si algo falla.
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
    DECLARE v_apertura DATETIME;
    DECLARE v_cierre DATETIME;
    DECLARE v_fondo DECIMAL(10,2);
    DECLARE v_efectivo DECIMAL(10,2);
    DECLARE v_tarjeta DECIMAL(10,2);
    DECLARE v_transf DECIMAL(10,2);
    DECLARE v_ahora DATETIME;

    -- Si algo falla en cualquier paso: se deshace todo (ROLLBACK) y se
    -- vuelve a lanzar el mismo error (RESIGNAL) para no esconderlo.
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    -- Se valida lo contado antes de abrir la transacción: no tiene
    -- caso bloquear nada si el dato de entrada ya es inválido.
    IF p_efectivo_contado IS NULL OR p_efectivo_contado < 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El efectivo contado es obligatorio y no puede ser negativo.';
    END IF;

    START TRANSACTION;

    -- Se lee el corte con FOR UPDATE, que lo bloquea mienttras se trabaja
    -- para que nadie más lo cierre al mismo tiempo.
    SELECT fecha_apertura, fecha_cierre, fondo_inicial
      INTO v_apertura, v_cierre, v_fondo
      FROM cortes_caja
     WHERE id_corte_caja = p_id_corte_caja
       FOR UPDATE;

    -- Si no existe ese id, el SELECT no trae fila y las variables
    -- quedan en NULL; así se detecta un corte inexistente.
    IF v_apertura IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El corte de caja no existe.';
    END IF;

    -- Un corte con fecha_cierre ya fue cerrado; cerrarlo otra vez
    -- sobrescribiría los totales históricos.
    IF v_cierre IS NOT NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El corte de caja ya esta cerrado.';
    END IF;

    -- La hora de cierre se guarda en una variable para usar
    -- exactamente el mismo instante al sumar pagos y al actualizar.
    SET v_ahora = NOW();

    -- Un solo recorrido de la tabla pagos que separa los montos por
    -- método con CASE. Es más eficiente que tres consultas distintas.
    -- Se suman todos los pagos del rango de tiempo del corte.
    SELECT COALESCE(SUM(CASE WHEN metodo_pago = 'efectivo'      THEN monto END), 0),
           COALESCE(SUM(CASE WHEN metodo_pago = 'tarjeta'       THEN monto END), 0),
           COALESCE(SUM(CASE WHEN metodo_pago = 'transferencia' THEN monto END), 0)
      INTO v_efectivo, v_tarjeta, v_transf
      FROM pagos
     WHERE fecha_hora >= v_apertura
       AND fecha_hora <= v_ahora;

    -- Solo el efectivo cuenta para el cajón; tarjeta y transferencia no

    SET p_efectivo_esperado = v_fondo + v_efectivo;
    SET p_diferencia = p_efectivo_contado - p_efectivo_esperado;

    -- Se registra todo en el corte y se le pone fecha_cierre, que es
    -- lo que lo marca como cerrado.
    UPDATE cortes_caja
       SET fecha_cierre = v_ahora,
           total_efectivo = v_efectivo,
           total_tarjeta = v_tarjeta,
           total_transferencia = v_transf,
           total_ventas = v_efectivo + v_tarjeta + v_transf,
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
               ' | Total ventas: ', v_efectivo + v_tarjeta + v_transf)
    );

    COMMIT;
END$$
DELIMITER ;

-- ============================================================
-- P9: REGISTRAR UN PAGO Y GENERAR LA VENTA (proceso transaccional)
-- Se registra un pago sobre una orden. Como una orden puede pagarse
-- en partes (pago mixto), el procedimiento se puede llamar varias
-- veces para la misma orden. Cuando la suma de los pagos iguala el
-- total, se crea automáticamente la venta con su folio V-AAAA-NNNN.
--
-- Se hace en una transacción porque pago y venta deben guardarse
-- juntos: si se guardara el pago pero fallara la venta, la orden
-- quedaría cobrada sin registro de venta.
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
    DECLARE v_pagado DECIMAL(10,2);
    DECLARE v_saldo DECIMAL(10,2);
    DECLARE v_emp_ok INT DEFAULT 0;
    DECLARE v_venta INT DEFAULT 0;
    DECLARE v_sec INT;
    
    DECLARE v_msg     VARCHAR(200);

    -- Si algo falla a mitad del proceso se revierte todo y se
    -- relanza el error original (mismo mecanismo que en P8).
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    -- Los OUT empiezan en NULL: si el procedimiento falla, quien lo
    -- llamó no recibe valores viejos ni engañosos.
    SET p_saldo_pendiente = NULL;
    SET p_folio_venta = NULL;

    -- Validaciones de los parámetros, antes de tocar la base: son baratas
    -- y evitan abrir una transacción para un dato que ya es inválido.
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

    -- Se bloquea la orden para que dos cajeros no la cobren al mismo
    -- tiempo (si no, podrían pagarla de más).
    SELECT estado, total
      INTO v_estado, v_total
      FROM ordenes
     WHERE id_orden = p_id_orden
       FOR UPDATE;

    IF v_estado IS NULL THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'La orden no existe.';
    END IF;

    -- Una orden cancelada no genera ingreso, no debe cobrarse.
    IF v_estado = 'cancelado' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'No se puede cobrar una orden cancelada.';
    END IF;

    -- La venta guarda quién cobró (no acepta NULL), así que el empleado
    -- tiene que existir y estar activo
    SELECT COUNT(*) INTO v_emp_ok
      FROM empleados
     WHERE id_empleado = p_id_empleado
       AND activo = 1;

    IF v_emp_ok = 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El empleado no existe o esta inactivo.';
    END IF;

    -- ventas.id_orden es UNIQUE (una venta por orden). Se revisa antes
    -- para dar un mensaje claro en vez del error de duplicado de MySQL.
    SELECT COUNT(*) INTO v_venta
      FROM ventas
     WHERE id_orden = p_id_orden;

    IF v_venta > 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'La orden ya fue pagada y cerrada como venta.';
    END IF;

    -- El saldo no se guarda en ninguna columna: se calcula como el
    -- total de la orden menos la suma de sus pagos anteriores. Así
    -- nunca queda desactualizado.
    SELECT COALESCE(SUM(monto), 0) INTO v_pagado
      FROM pagos
     WHERE id_orden = p_id_orden;

    SET v_saldo = v_total - v_pagado;

    -- No se permite pagar más de lo que falta.
    IF p_monto > v_saldo THEN
        SET v_msg = CONCAT('El monto excede el saldo pendiente de la orden (',
                           v_saldo, ').');
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_msg;
    END IF;

    -- Con todo validado, se registra el pago. La fecha_hora se llena
    -- sola con el DEFAULT de la tabla.
    INSERT INTO pagos (id_orden, metodo_pago, monto)
    VALUES (p_id_orden, p_metodo_pago, p_monto);

    SET v_saldo = v_saldo - p_monto;

    -- Si el saldo llegó a 0, la orden quedó liquidada y se crea la venta.
    IF v_saldo = 0 THEN
        -- Folio consecutivo del año: se toma el número más alto que ya
        -- existe (lo que va después del último guion), se le suma 1 y se
        -- rellena con ceros (9 -> 0009).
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

    -- Se devuelve el saldo que queda: 0 si se liquidó, o lo que falta.
    SET p_saldo_pendiente = v_saldo;

    -- Pago y venta (si la hubo) se confirman juntos.
    COMMIT;
END$$
DELIMITER ;

-- ============================================================
-- PRUEBAS RÁPIDAS (con los datos de 02_seed.sql)
-- ============================================================
-- CALL sp_reporte_resumen_dashboard(@vh, @ih, @vm, @im, @oa, @sb, @tm);
-- SELECT @vh AS ventas_hoy, @ih AS ingreso_hoy, @vm AS ventas_mes,
-- @im AS ingreso_mes, @oa AS ordenes_activas,
-- @sb AS insumos_stock_bajo, @tm AS ticket_mes;

-- CALL sp_reporte_ventas_periodo('2026-11-16', '2026-11-21');
--CALL sp_reporte_top_platillos('2026-11-16', '2026-11-21', 5);
-- CALL sp_reporte_stock_bajo();                                     -- debe salir el cilantro
-- CALL sp_reporte_ventas_empleado('2026-11-16', '2026-11-21');
-- CALL sp_reporte_consumo_insumos('2026-11-16', '2026-11-21');
-- CALL sp_reporte_platillos_sin_venta('2026-11-16', '2026-11-21');  -- agua de jamaica
--
-- CALL sp_reporte_ventas_periodo('2026-11-21', '2026-11-16');       -- error: fechas al revés
-- CALL sp_reporte_top_platillos('2026-11-16', '2026-11-21', 0);     -- error: límite inválido
--
-- Cobrar la orden 11 (total 294) en pago mixto:
-- CALL sp_registrar_pago(11, 'efectivo', 100.00, 6, @saldo, @folio);
-- SELECT @saldo, @folio;                                            -- 194.00, NULL
-- CALL sp_registrar_pago(11, 'tarjeta', 194.00, 6, @saldo, @folio);
-- SELECT @saldo, @folio;                                            -- 0.00, 'V-2026-0009'
-- CALL sp_registrar_pago(11, 'efectivo', 10.00, 6, @saldo, @folio); -- error: ya pagada
--CALL sp_registrar_pago(9, 'efectivo', 10.00, 6, @saldo, @folio);  -- error: cancelada
--
--Cerrar el corte abierto (id 4):
--CALL sp_cerrar_corte_caja(4, 500.00, 'Corte de prueba', @esperado, @dif);
--SELECT @esperado, @dif;

