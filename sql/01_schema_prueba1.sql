-- 01_schema_prueba1.sql
-- Consultas avanzadas para probar la creación y funcionamiento de la base de datos taqueria

USE taqueria;

-- 1. Consulta para obtener los detalles de una orden junto con el cliente y el empleado
SELECT 
    o.folio AS folio,
    o.id_cliente,
    c.nombre AS nombre_cliente,
    o.id_empleado,
    e.nombre AS nombre_empleado,
    o.tipo_orden,
    o.estado,
    o.total,
    o.fecha_hora,
    od.id_detalle_orden,
    od.id_platillo,
    p.nombre AS nombre_platillo,
    od.cantidad,
    od.precio_unitario,
    od.subtotal,
    od.observaciones
FROM 
    ordenes o
LEFT JOIN 
    clientes c ON o.id_cliente = c.id_cliente
LEFT JOIN 
    empleados e ON o.id_empleado = e.id_empleado
LEFT JOIN 
    detalle_ordenes od ON o.id_orden = od.id_orden
LEFT JOIN 
    platillos p ON od.id_platillo = p.id_platillo;

-- 2. Consulta para obtener el total de ventas por mes
SELECT 
    DATE_FORMAT(v.fecha_hora, '%Y-%m') AS mes,
    SUM(v.total) AS total_ventas
FROM 
    ventas v
GROUP BY 
    mes
ORDER BY 
    mes;

-- 3. Consulta para obtener el total de ventas realizadas por cada empleado
SELECT 
    e.nombre AS nombre_empleado,
    SUM(v.total) AS total_ventas
FROM 
    ventas v
JOIN 
    empleados e ON v.id_empleado = e.id_empleado
GROUP BY 
    nombre_empleado
ORDER BY 
    total_ventas DESC;

-- 4. Consulta para obtener las órdenes con el estado 'cancelado' junto con los detalles de los platillos
SELECT 
    o.folio AS folio,
    o.id_orden,
    o.tipo_orden,
    o.estado,
    o.total,
    o.fecha_hora,
    od.id_detalle_orden,
    od.id_platillo,
    p.nombre AS nombre_platillo,
    od.cantidad,
    od.precio_unitario,
    od.subtotal,
    od.observaciones
FROM 
    ordenes o
JOIN 
    detalle_ordenes od ON o.id_orden = od.id_orden
JOIN 
    platillos p ON od.id_platillo = p.id_platillo
WHERE 
    o.estado = 'cancelado';

-- 5. Consulta para obtener los productos que tienen el stock más bajo del inventario
SELECT 
    i.nombre AS nombre_insumo,
    i.stock AS stock_actual,
    i.stock_minimo AS stock_minimo,
    i.unidad_medida AS unidad_medida
FROM 
    inventario i
WHERE 
    i.stock < i.stock_minimo
ORDER BY 
    i.stock;

-- 6. Consulta para obtener las ventas por método de pago y el total por cada método
SELECT 
    p.metodo_pago,
    SUM(p.monto) AS total_pagado
FROM 
    pagos p
GROUP BY 
    p.metodo_pago
ORDER BY 
    total_pagado DESC;

-- 7. Consulta para obtener las órdenes locales junto con la mesa asignada
SELECT 
    o.folio AS folio,
    o.id_orden,
    o.id_cliente,
    o.id_empleado,
    o.tipo_orden,
    o.estado,
    o.total,
    o.fecha_hora,
    pl.id_mesa,
    m.numero AS numero_mesa
FROM 
    ordenes o
JOIN 
    pedidos_locales pl ON o.id_orden = pl.id_orden
JOIN 
    mesas m ON pl.id_mesa = m.id_mesa;

-- 8. Consulta para obtener las órdenes en línea junto con el repartidor asignado
SELECT 
    o.folio AS folio,
    o.id_orden,
    o.id_cliente,
    o.id_empleado,
    o.tipo_orden,
    o.estado,
    o.total,
    o.fecha_hora,
    pe.id_repartidor,
    r.nombre AS nombre_repartidor,
    pe.costo_envio,
    pe.direccion_envio
FROM 
    ordenes o
JOIN 
    pedidos_en_linea pe ON o.id_orden = pe.id_orden
LEFT JOIN 
    repartidores r ON pe.id_repartidor = r.id_repartidor;

-- 9. Consulta para obtener las compras pendientes junto con el proveedor
SELECT 
    c.folio AS folio,
    c.id_compra,
    c.id_proveedor,
    p.nombre AS nombre_proveedor,
    c.id_empleado,
    c.estado,
    c.fecha_compra,
    c.total,
    c.fecha_recepcion
FROM 
    compras c
JOIN 
    proveedores p ON c.id_proveedor = p.id_proveedor
WHERE 
    c.estado = 'pendiente';

-- 10. Consulta para obtener las compras recibidas junto con el inventario actualizado
SELECT
    c.folio AS folio,
    c.id_compra,
    c.id_proveedor,
    p.nombre AS nombre_proveedor,
    c.id_empleado,
    c.estado,
    c.fecha_compra,
    c.total,
    c.fecha_recepcion,
    dc.id_inventario,
    i.nombre AS nombre_insumo,
    dc.cantidad,
    dc.precio_unitario,
    dc.subtotal
FROM
    compras c
JOIN
    proveedores p ON c.id_proveedor = p.id_proveedor
JOIN
    detalle_compras dc ON c.id_compra = dc.id_compra
JOIN
    inventario i ON dc.id_inventario = i.id_inventario
WHERE
    c.estado = 'recibida';
-- 11. Consulta para obtener los roles y sus usuarios asociados
SELECT 
    r.id_rol,
    r.nombre AS nombre_rol,
    r.descripcion,
    r.nivel_acceso,
    r.activo,
    u.username,
    u.id_empleado,
    e.nombre AS nombre_empleado,
    u.id_rol,
    u.activo,
    u.fecha_creacion
FROM 
    roles r
JOIN 
    usuarios u ON r.id_rol = u.id_rol
JOIN 
    empleados e ON u.id_empleado = e.id_empleado;

-- 12. Consulta para obtener la auditoría de las últimas 24 horas
SELECT
    a.id_auditoria,
    a.fecha_hora,
    a.usuario,
    a.tabla,
    a.accion,
    a.detalles
FROM
    auditoria a
WHERE
    a.fecha_hora >= TIMESTAMPADD(HOUR, -24, NOW())
ORDER BY
    a.fecha_hora DESC;
-- 13. Consulta para obtener el inventario total y el stock mínimo de todos los productos
SELECT 
    i.nombre AS nombre_insumo,
    i.stock AS stock_actual,
    i.stock_minimo AS stock_minimo,
    i.unidad_medida AS unidad_medida,
    (i.stock_minimo - i.stock) AS stock_deficit
FROM 
    inventario i
ORDER BY 
    stock_deficit DESC;

-- 14. Consulta para obtener las órdenes en línea con el costo total de envío y la dirección de envío
SELECT 
    o.folio AS folio,
    o.id_orden,
    o.id_cliente,
    o.id_empleado,
    o.tipo_orden,
    o.estado,
    o.total,
    o.fecha_hora,
    pe.costo_envio,
    pe.direccion_envio
FROM 
    ordenes o
JOIN 
    pedidos_en_linea pe ON o.id_orden = pe.id_orden;

-- 15. Consulta para obtener los detalles de compras junto con el precio unitario histórico
SELECT 
    dc.id_detalle_compra,
    dc.id_compra,
    dc.id_inventario,
    i.nombre AS nombre_insumo,
    dc.cantidad,
    dc.precio_unitario,
    dc.subtotal
FROM 
    detalle_compras dc
JOIN 
    inventario i ON dc.id_inventario = i.id_inventario;

-- 16. Consulta para obtener las órdenes locales con el nombre del cliente y el empleado
SELECT 
    o.folio AS folio,
    o.id_orden,
    o.id_cliente,
    c.nombre AS nombre_cliente,
    o.id_empleado,
    e.nombre AS nombre_empleado,
    o.tipo_orden,
    o.estado,
    o.total,
    o.fecha_hora
FROM 
    ordenes o
LEFT JOIN 
    clientes c ON o.id_cliente = c.id_cliente
LEFT JOIN 
    empleados e ON o.id_empleado = e.id_empleado
WHERE 
    o.tipo_orden = 'local';

-- 17. Consulta para obtener las órdenes en línea con el nombre del cliente y el repartidor
-- Órdenes en línea con su cliente y repartidor
SELECT
    o.folio AS folio,
    o.id_orden,
    o.id_cliente,
    c.nombre AS nombre_cliente,
    o.id_empleado,
    e.nombre AS nombre_empleado,
    pl.id_repartidor,
    r.nombre AS nombre_repartidor,
    o.tipo_orden,
    o.estado,
    o.total,
    o.fecha_hora
FROM
    ordenes o
LEFT JOIN
    clientes c ON o.id_cliente = c.id_cliente
LEFT JOIN
    empleados e ON o.id_empleado = e.id_empleado
LEFT JOIN
    pedidos_en_linea pl ON o.id_orden = pl.id_orden
LEFT JOIN
    empleados r ON pl.id_repartidor = r.id_empleado
WHERE
    o.tipo_orden = 'linea';