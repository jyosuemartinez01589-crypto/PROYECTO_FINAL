-- ============================================================
-- TAQUERIA - Datos de prueba (seed)
-- Archivo: 02_seed.sql
-- Requiere: 01_schema.sql ya ejecutado.
-- Ejecutar ANTES de crear los triggers (04): si ya existen, los INSERT
-- descontarian stock y llenarian la auditoria.
-- Opcional: 02b_seed_demo_volumen.sql agrega ~350 ordenes de demostracion
-- para que los reportes y la ganancia neta tengan datos (correr despues).
-- Guardar en UTF-8.
-- ============================================================

USE taqueria;

SET NAMES utf8mb4;

-- ------------------------------------------------------------
-- 1.1 PROVEEDORES (5)
-- ------------------------------------------------------------
INSERT INTO proveedores (nombre, telefono, direccion) VALUES
('Tortillería La Esperanza', '4491120001', 'Calle Zaragoza 215, Centro, Aguascalientes'),
('Carnes Selectas del Bajío', '4491120002', 'Blvd. Zacatecas 840, Aguascalientes'),
('Distribuidora Verduras Frescas', '4491120003', 'Mercado Terán, Local 32, Aguascalientes'),
('Bebidas y Refrescos del Centro', '4491120004', 'Av. Convención 1520, Aguascalientes'),
('Abarrotes La Central', '4491120005', 'Calle Nieto 310, Centro, Aguascalientes');

-- ------------------------------------------------------------
-- 1.2 INVENTARIO (16 insumos)
-- ids: 1 Tortilla maíz, 2 Tortilla harina, 3 Res, 4 Pastor,
--      5 Carnitas, 6 Chorizo, 7 Queso, 8 Cebolla, 9 Cilantro,
--      10 Piña, 11 Limón, 12 Salsa roja, 13 Salsa verde,
--      14 Refresco, 15 Horchata, 16 Jamaica
-- El cilantro queda por debajo de su stock_minimo a propósito,
-- para probar consultas de "stock bajo".
-- ------------------------------------------------------------
INSERT INTO inventario (nombre, stock, stock_minimo, unidad_medida) VALUES
('Tortilla de maíz', 35.00, 10.00, 'kg'),
('Tortilla de harina', 15.00, 5.00, 'kg'),
('Carne de res', 25.00, 8.00, 'kg'),
('Carne al pastor', 30.00, 10.00, 'kg'),
('Carnitas de cerdo', 20.00, 8.00, 'kg'),
('Chorizo', 10.00, 3.00, 'kg'),
('Queso Oaxaca', 8.00, 3.00, 'kg'),
('Cebolla', 12.00, 4.00, 'kg'),
('Cilantro', 0.80, 1.00, 'kg'),
('Piña', 6.00, 2.00, 'kg'),
('Limón', 8.00, 3.00, 'kg'),
('Salsa roja', 6.00, 2.00, 'lt'),
('Salsa verde', 6.00, 2.00, 'lt'),
('Refresco de cola', 80.00, 24.00, 'pza'),
('Agua de horchata', 20.00, 8.00, 'lt'),
('Agua de jamaica', 20.00, 8.00, 'lt');

-- ------------------------------------------------------------
-- 1.3 PLATILLOS (11)
-- ids: 1 Taco pastor, 2 Taco bistec, 3 Taco carnitas,
--      4 Taco chorizo, 5 Gringa, 6 Quesadilla, 7 Volcán,
--      8 Burrito, 9 Refresco, 10 Horchata, 11 Jamaica
-- El agua de jamaica está marcada como no disponible (0).
-- ------------------------------------------------------------
INSERT INTO platillos (nombre, precio, disponible) VALUES
('Taco de pastor', 18.00, 1),
('Taco de bistec', 22.00, 1),
('Taco de carnitas', 20.00, 1),
('Taco de chorizo', 20.00, 1),
('Gringa de pastor', 55.00, 1),
('Quesadilla de queso', 40.00, 1),
('Volcán de bistec', 45.00, 1),
('Burrito de bistec', 70.00, 1),
('Refresco de cola', 22.00, 1),
('Agua de horchata', 25.00, 1),
('Agua de jamaica', 25.00, 0);

-- ------------------------------------------------------------
-- 1.4 RECETAS: (id_platillo, id_inventario, cantidad por platillo)
-- Las cantidades están en la unidad del insumo (kg, lt o pza).
-- ------------------------------------------------------------
INSERT INTO recetas (id_platillo, id_inventario, cantidad) VALUES
-- Taco de pastor
(1, 1, 0.040), (1, 4, 0.060), (1, 8, 0.010), (1, 9, 0.005), (1, 10, 0.010), (1, 12, 0.015),
-- Taco de bistec
(2, 1, 0.040), (2, 3, 0.060), (2, 8, 0.010), (2, 9, 0.005), (2, 13, 0.015),
-- Taco de carnitas
(3, 1, 0.040), (3, 5, 0.060), (3, 8, 0.010), (3, 9, 0.005), (3, 12, 0.015),
-- Taco de chorizo
(4, 1, 0.040), (4, 6, 0.050), (4, 8, 0.010), (4, 13, 0.015),
-- Gringa de pastor
(5, 2, 0.060), (5, 4, 0.100), (5, 7, 0.060), (5, 10, 0.015),
-- Quesadilla de queso
(6, 1, 0.080), (6, 7, 0.100),
-- Volcán de bistec
(7, 1, 0.040), (7, 3, 0.080), (7, 7, 0.050),
-- Burrito de bistec
(8, 2, 0.100), (8, 3, 0.120), (8, 7, 0.040),
-- Bebidas
(9, 14, 1.000),
(10, 15, 0.300),
(11, 16, 0.300);

-- ------------------------------------------------------------
-- 1.5 MESAS (8)
-- Las mesas 2 y 5 están ocupadas porque tienen órdenes activas
-- (O-2026-0012 y O-2026-0013).
-- ------------------------------------------------------------
INSERT INTO mesas (numero, estado) VALUES
(1, 'libre'),
(2, 'ocupada'),
(3, 'libre'),
(4, 'libre'),
(5, 'ocupada'),
(6, 'libre'),
(7, 'libre'),
(8, 'libre');

-- ------------------------------------------------------------
-- 2.1 EMPLEADOS (9)
-- ids: 1 Gerente, 2 Cajera (mañana), 3 Taquero, 4 Mesera,
--      5 Mesero, 6 Cajera (tarde), 7 y 8 Repartidores,
--      9 Cocinera (inactiva, activo = 0)
-- ------------------------------------------------------------
INSERT INTO empleados (nombre, telefono, puesto, hora_entrada, hora_salida, salario, activo) VALUES
('Carlos Ramírez Soto', '4491130001', 'Gerente', '09:00:00', '18:00:00', 12000.00, 1),
('Lucía Hernández Prado', '4491130002', 'Cajera', '10:00:00', '18:00:00', 7500.00, 1),
('Miguel Ángel Torres', '4491130003', 'Taquero', '12:00:00', '22:00:00', 7000.00, 1),
('Sofía Martínez León', '4491130004', 'Mesera', '12:00:00', '20:00:00', 6200.00, 1),
('Jorge Villalobos Cruz', '4491130005', 'Mesero', '14:00:00', '22:00:00', 6200.00, 1),
('Daniela Ortega Pérez', '4491130006', 'Cajera', '15:00:00', '23:00:00', 7500.00, 1),
('Ricardo Gómez Ibarra', '4491130007', 'Repartidor', '13:00:00', '22:00:00', 6000.00, 1),
('Fernando Salas Mora', '4491130008', 'Repartidor', '13:00:00', '22:00:00', 6000.00, 1),
('Paola Reyes Aguilar', '4491130009', 'Cocinera', '10:00:00', '18:00:00', 6500.00, 0);

-- ------------------------------------------------------------
-- 2.2 CLIENTES (8)
-- ------------------------------------------------------------
INSERT INTO clientes (nombre, telefono, fecha_registro) VALUES
('Andrea Guzmán Ruiz', '4491230001', '2026-08-05'),
('Luis Fernando Padilla', '4491230002', '2026-08-12'),
('María José Contreras', '4491230003', '2026-08-20'),
('Héctor Medina Lara', '4491230004', '2026-09-01'),
('Valeria Navarro Díaz', '4491230005', '2026-09-10'),
('Emilio Sandoval Rea', '4491230006', '2026-09-18'),
('Karla Rivas Núñez', '4491230007', '2026-10-02'),
('Iván Delgado Franco', '4491230008', '2026-10-15');

-- ------------------------------------------------------------
-- 2.3 REPARTIDORES (3)
-- Los dos primeros son empleados (id_empleado 7 y 8).
-- El tercero es externo: id_empleado y placas en NULL.
-- Fernando está 'ocupado' porque lleva el pedido O-2026-0011.
-- ------------------------------------------------------------
INSERT INTO repartidores (id_empleado, nombre, telefono, vehiculo, placas, disponibilidad) VALUES
(7, 'Ricardo Gómez Ibarra', '4491130007', 'Moto Italika 150', 'AGS-123-A', 'libre'),
(8, 'Fernando Salas Mora', '4491130008', 'Moto Honda 125', 'AGS-456-B', 'ocupado'),
(NULL, 'Óscar Beltrán Vega', '4491140001', 'Bicicleta', NULL, 'libre');

-- ------------------------------------------------------------
-- 3.1 ORDENES (13)
-- Locales: toma un mesero (id_empleado), cliente opcional.
-- En línea: id_empleado NULL y cliente obligatorio.
-- total = suma de subtotales de detalle_ordenes
--         (+ costo_envio en las órdenes en línea).
-- Estados: 8 entregadas/canceladas y 3 activas
--          (listo, preparando, pendiente).
-- ------------------------------------------------------------
INSERT INTO ordenes (folio, id_cliente, id_empleado, tipo_orden, estado, fecha_hora, total) VALUES
('O-2026-0001', NULL, 4, 'local', 'entregado', '2026-11-16 14:10:00', 76.00),
('O-2026-0002', 2, 5, 'local', 'entregado', '2026-11-16 15:30:00', 178.00),
('O-2026-0003', NULL, 4, 'local', 'entregado', '2026-11-17 13:45:00', 154.00),
('O-2026-0004', 1, NULL, 'linea', 'entregado', '2026-11-17 20:15:00', 257.00),
('O-2026-0005', NULL, 5, 'local', 'entregado', '2026-11-18 14:20:00', 135.00),
('O-2026-0006', 3, NULL, 'linea', 'entregado', '2026-11-18 21:00:00', 296.00),
('O-2026-0007', 5, 4, 'local', 'entregado', '2026-11-19 15:05:00', 200.00),
('O-2026-0008', NULL, 5, 'local', 'cancelado', '2026-11-19 19:40:00', 80.00),
('O-2026-0009', 4, NULL, 'linea', 'cancelado', '2026-11-20 20:30:00', 97.00),
('O-2026-0010', NULL, 5, 'local', 'entregado', '2026-11-20 14:30:00', 166.00),
('O-2026-0011', 6, NULL, 'linea', 'listo', '2026-11-21 14:00:00', 294.00),
('O-2026-0012', NULL, 4, 'local', 'preparando', '2026-11-21 14:15:00', 165.00),
('O-2026-0013', NULL, 5, 'local', 'pendiente', '2026-11-21 14:25:00', 140.00);

UPDATE ordenes
   SET motivo_cancelacion = 'El cliente se retiró antes de ser atendido', cancelado_por = 5
 WHERE folio = 'O-2026-0008';

UPDATE ordenes
   SET motivo_cancelacion = 'El cliente canceló por el tiempo de espera', cancelado_por = 2
 WHERE folio = 'O-2026-0009';

-- ------------------------------------------------------------
-- 3.2 DETALLE_ORDENES
-- precio_unitario se copia del platillo al momento de la venta.
-- subtotal = cantidad * precio_unitario (lo exige el CHECK).
-- ------------------------------------------------------------
INSERT INTO detalle_ordenes (id_orden, id_platillo, cantidad, precio_unitario, subtotal, observaciones) VALUES
-- O-2026-0001
(1, 1, 3, 18.00, 54.00, NULL),
(1, 9, 1, 22.00, 22.00, NULL),
-- O-2026-0002
(2, 2, 4, 22.00, 88.00, 'Sin cebolla'),
(2, 6, 1, 40.00, 40.00, NULL),
(2, 10, 2, 25.00, 50.00, NULL),
-- O-2026-0003
(3, 5, 2, 55.00, 110.00, NULL),
(3, 9, 2, 22.00, 44.00, NULL),
-- O-2026-0004
(4, 1, 6, 18.00, 108.00, 'Con piña'),
(4, 3, 4, 20.00, 80.00, NULL),
(4, 9, 2, 22.00, 44.00, NULL),
-- O-2026-0005
(5, 8, 1, 70.00, 70.00, NULL),
(5, 4, 2, 20.00, 40.00, NULL),
(5, 10, 1, 25.00, 25.00, NULL),
-- O-2026-0006
(6, 5, 2, 55.00, 110.00, NULL),
(6, 7, 2, 45.00, 90.00, 'Salsa verde aparte'),
(6, 9, 3, 22.00, 66.00, NULL),
-- O-2026-0007
(7, 1, 5, 18.00, 90.00, NULL),
(7, 2, 3, 22.00, 66.00, NULL),
(7, 9, 2, 22.00, 44.00, NULL),
-- O-2026-0008 (cancelada)
(8, 6, 2, 40.00, 80.00, NULL),
-- O-2026-0009 (cancelada)
(9, 1, 4, 18.00, 72.00, NULL),
-- O-2026-0010
(10, 3, 4, 20.00, 80.00, NULL),
(10, 1, 2, 18.00, 36.00, NULL),
(10, 10, 2, 25.00, 50.00, NULL),
-- O-2026-0011 (activa, en línea)
(11, 8, 2, 70.00, 140.00, 'Sin queso'),
(11, 4, 4, 20.00, 80.00, NULL),
(11, 9, 2, 22.00, 44.00, NULL),
-- O-2026-0012 (activa, local)
(12, 2, 3, 22.00, 66.00, NULL),
(12, 5, 1, 55.00, 55.00, NULL),
(12, 9, 2, 22.00, 44.00, NULL),
-- O-2026-0013 (activa, local)
(13, 7, 2, 45.00, 90.00, NULL),
(13, 10, 2, 25.00, 50.00, NULL);

-- ------------------------------------------------------------
-- 3.3 PEDIDOS_LOCALES: una fila por cada orden tipo 'local'
-- ------------------------------------------------------------
INSERT INTO pedidos_locales (id_orden, id_mesa) VALUES
(1, 1),
(2, 3),
(3, 2),
(5, 4),
(7, 6),
(8, 7),
(10, 1),
(12, 2),
(13, 5);

-- ------------------------------------------------------------
-- 3.4 PEDIDOS_EN_LINEA: una fila por cada orden tipo 'linea'
-- La orden 9 (cancelada) no tiene repartidor asignado (NULL).
-- ------------------------------------------------------------
INSERT INTO pedidos_en_linea (id_orden, id_repartidor, costo_envio, direccion_envio, metodo_pago) VALUES
(4, 1, 25.00, 'Calle Madero 145, Col. Centro, Aguascalientes', 'transferencia'),
(6, 2, 30.00, 'Av. Las Américas 320, Col. Las Américas, Aguascalientes', 'tarjeta'),
(9, NULL, 25.00, 'Calle Allende 78, Col. Obraje, Aguascalientes', 'efectivo'),
(11, 2, 30.00, 'Blvd. Siglo XXI 2100, Col. Vista del Sol, Aguascalientes', 'efectivo');

-- ------------------------------------------------------------
-- 3.5 PAGOS
-- Solo las órdenes entregadas tienen pago.
-- La orden 2 es un pago mixto (efectivo + tarjeta).
-- ------------------------------------------------------------
INSERT INTO pagos (id_orden, metodo_pago, monto, fecha_hora, id_empleado) VALUES
(1, 'efectivo', 76.00, '2026-11-16 14:35:00', 2),
(2, 'efectivo', 100.00, '2026-11-16 16:05:00', 2),
(2, 'tarjeta', 78.00, '2026-11-16 16:05:00', 2),
(3, 'tarjeta', 154.00, '2026-11-17 14:20:00', 2),
(4, 'transferencia', 257.00, '2026-11-17 20:20:00', 6),
(5, 'efectivo', 135.00, '2026-11-18 14:50:00', 2),
(6, 'tarjeta', 296.00, '2026-11-18 21:05:00', 6),
(7, 'efectivo', 200.00, '2026-11-19 15:40:00', 2),
(10, 'efectivo', 166.00, '2026-11-20 15:00:00', 2);

-- ------------------------------------------------------------
-- 3.6 VENTAS: una por cada orden entregada (1:1)
-- id_empleado = cajera que cobró (2 turno matutino, 6 vespertino).
-- ------------------------------------------------------------
INSERT INTO ventas (folio, id_orden, id_empleado, fecha_hora, total) VALUES
('V-2026-0001', 1, 2, '2026-11-16 14:36:00', 76.00),
('V-2026-0002', 2, 2, '2026-11-16 16:06:00', 178.00),
('V-2026-0003', 3, 2, '2026-11-17 14:21:00', 154.00),
('V-2026-0004', 4, 6, '2026-11-17 20:21:00', 257.00),
('V-2026-0005', 5, 2, '2026-11-18 14:51:00', 135.00),
('V-2026-0006', 6, 6, '2026-11-18 21:06:00', 296.00),
('V-2026-0007', 7, 2, '2026-11-19 15:41:00', 200.00),
('V-2026-0008', 10, 2, '2026-11-20 15:01:00', 166.00);
-- ------------------------------------------------------------
-- 4.1 COMPRAS (5)
-- Estados: 3 recibidas, 1 pendiente y 1 cancelada.
-- Se insertan ya como 'recibida'; el stock del inventario
-- ya incluye esas compras.
-- ------------------------------------------------------------
INSERT INTO compras (folio, id_proveedor, id_empleado, estado, fecha_compra, fecha_recepcion, total) VALUES
('C-2026-0001', 1, 1, 'recibida', '2026-11-10 09:00:00', '2026-11-10 11:30:00', 1450.00),
('C-2026-0002', 2, 1, 'recibida', '2026-11-12 09:30:00', '2026-11-12 13:00:00', 13150.00),
('C-2026-0003', 3, 1, 'recibida', '2026-11-15 08:30:00', '2026-11-15 10:00:00', 810.00),
('C-2026-0004', 4, 1, 'pendiente', '2026-11-20 10:00:00', NULL, 1440.00),
('C-2026-0005', 3, 1, 'cancelada', '2026-11-19 09:00:00', NULL, 300.00);

-- ------------------------------------------------------------
-- 4.2 DETALLE_COMPRAS
-- subtotal = cantidad * precio_unitario (lo exige el CHECK).
-- ------------------------------------------------------------
INSERT INTO detalle_compras (id_compra, id_inventario, cantidad, precio_unitario, subtotal) VALUES
(1, 1, 40.00, 22.00, 880.00),
(1, 2, 15.00, 38.00, 570.00),
(2, 3, 25.00, 190.00, 4750.00),
(2, 4, 30.00, 140.00, 4200.00),
(2, 5, 20.00, 150.00, 3000.00),
(2, 6, 10.00, 120.00, 1200.00),
(3, 8, 12.00, 20.00, 240.00),
(3, 9, 3.00, 60.00, 180.00),
(3, 10, 6.00, 25.00, 150.00),
(3, 11, 8.00, 30.00, 240.00),
(4, 14, 120.00, 12.00, 1440.00),
(5, 9, 5.00, 60.00, 300.00);

-- ============================================================
-- 5. GASTOS GENERALES (renta, servicios, mantenimiento...)
-- Los registra el administrador (id_empleado 1); los ve el auditor.
-- ============================================================
INSERT INTO gastos (concepto, categoria, monto, fecha, id_empleado, observaciones) VALUES
('Renta del local - octubre', 'renta', 8500.00, '2026-10-01', 1, 'Pago mensual al arrendador'),
('Recibo de luz (CFE) - octubre', 'servicios', 1190.00, '2026-10-05', 1, NULL),
('Renta del local - noviembre', 'renta', 8500.00, '2026-11-01', 1, 'Pago mensual al arrendador'),
('Recibo de luz (CFE) - noviembre', 'servicios', 1280.50, '2026-11-05', 1, NULL),
('Agua potable', 'servicios', 420.00, '2026-11-05', 1, NULL),
('Gas LP para la cocina (2 tanques)', 'servicios', 1650.00, '2026-11-08', 1, NULL),
('Internet y teléfono', 'servicios', 549.00, '2026-11-10', 1, NULL),
('Mantenimiento de plancha y campana', 'mantenimiento', 950.00, '2026-11-12', 1, 'Técnico externo'),
('Impresión de volantes y lonas', 'publicidad', 600.00, '2026-11-14', 1, NULL),
('Productos de limpieza', 'otros', 380.00, '2026-11-18', 1, NULL);

-- ============================================================
-- 6. PAGOS DE NOMINA (quincenas; monto = salario mensual / 2)
-- La quincena del 16 al 30 de noviembre todavia no se paga.
-- ============================================================
INSERT INTO pagos_nomina (id_empleado, periodo_inicio, periodo_fin, monto, fecha_pago, registrado_por, observaciones) VALUES
(1, '2026-10-16', '2026-10-31', 6000.00, '2026-10-31', 1, 'Quincena'),
(2, '2026-10-16', '2026-10-31', 3750.00, '2026-10-31', 1, 'Quincena'),
(3, '2026-10-16', '2026-10-31', 3500.00, '2026-10-31', 1, 'Quincena'),
(4, '2026-10-16', '2026-10-31', 3100.00, '2026-10-31', 1, 'Quincena'),
(5, '2026-10-16', '2026-10-31', 3100.00, '2026-10-31', 1, 'Quincena'),
(6, '2026-10-16', '2026-10-31', 3750.00, '2026-10-31', 1, 'Quincena'),
(7, '2026-10-16', '2026-10-31', 3000.00, '2026-10-31', 1, 'Quincena'),
(8, '2026-10-16', '2026-10-31', 3000.00, '2026-10-31', 1, 'Quincena'),
(1, '2026-11-01', '2026-11-15', 6000.00, '2026-11-15', 1, 'Quincena'),
(2, '2026-11-01', '2026-11-15', 3750.00, '2026-11-15', 1, 'Quincena'),
(3, '2026-11-01', '2026-11-15', 3500.00, '2026-11-15', 1, 'Quincena'),
(4, '2026-11-01', '2026-11-15', 3100.00, '2026-11-15', 1, 'Quincena'),
(5, '2026-11-01', '2026-11-15', 3100.00, '2026-11-15', 1, 'Quincena'),
(6, '2026-11-01', '2026-11-15', 3750.00, '2026-11-15', 1, 'Quincena'),
(7, '2026-11-01', '2026-11-15', 3000.00, '2026-11-15', 1, 'Quincena'),
(8, '2026-11-01', '2026-11-15', 3000.00, '2026-11-15', 1, 'Quincena');

-- ============================================================
-- 7. DEVOLUCIONES (reembolsos de lo ya cobrado)
-- La suma de devoluciones de una orden nunca pasa de lo cobrado.
-- ============================================================
INSERT INTO devoluciones (folio, id_orden, id_empleado, monto, metodo_reembolso, motivo, fecha_hora) VALUES
('D-2026-0001', 2, 2, 22.00, 'efectivo', 'El taco de bistec llegó frío', '2026-11-16 16:20:00'),
('D-2026-0002', 6, 6, 66.00, 'tarjeta', 'Faltaron 3 refrescos en la entrega', '2026-11-18 21:40:00');
