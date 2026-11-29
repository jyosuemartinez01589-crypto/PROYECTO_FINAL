# Diagrama entidad-relación (generado desde `sql/01_schema.sql`)

Se ve directo en GitHub, o pega el bloque en <https://mermaid.live>. Las relaciones salen de las claves foráneas reales del esquema.

```mermaid
erDiagram
    proveedores ||--o{ compras : "id_proveedor"
    inventario ||--o{ recetas : "id_inventario"
    inventario ||--o{ detalle_compras : "id_inventario"
    platillos ||--o{ recetas : "id_platillo"
    platillos ||--o{ detalle_ordenes : "id_platillo"
    mesas ||--o{ pedidos_locales : "id_mesa"
    empleados ||--o{ repartidores : "id_empleado"
    empleados ||--o{ ordenes : "id_empleado"
    empleados ||--o{ ordenes : "cancelado_por"
    empleados ||--o{ pagos : "id_empleado"
    empleados ||--o{ ventas : "id_empleado"
    empleados ||--o{ cortes_caja : "id_empleado"
    empleados ||--o{ compras : "id_empleado"
    empleados ||--o{ usuarios : "id_empleado"
    empleados ||--o{ gastos : "id_empleado"
    empleados ||--o{ pagos_nomina : "id_empleado"
    empleados ||--o{ pagos_nomina : "registrado_por"
    empleados ||--o{ devoluciones : "id_empleado"
    clientes ||--o{ ordenes : "id_cliente"
    repartidores ||--o{ pedidos_en_linea : "id_repartidor"
    ordenes ||--o{ detalle_ordenes : "id_orden"
    ordenes ||--o{ pedidos_locales : "id_orden"
    ordenes ||--o{ pedidos_en_linea : "id_orden"
    ordenes ||--o{ pagos : "id_orden"
    ordenes ||--o{ ventas : "id_orden"
    ordenes ||--o{ devoluciones : "id_orden"
    compras ||--o{ detalle_compras : "id_compra"
    roles ||--o{ usuarios : "id_rol"
    roles ||--o{ rol_actividades : "id_rol"
    actividades ||--o{ rol_actividades : "id_actividad"
    proveedores {
        int id_proveedor PK
        varchar nombre
        varchar telefono
        varchar direccion
    }
    inventario {
        int id_inventario PK
        varchar nombre
        decimal stock
        decimal stock_minimo
        enum unidad_medida
    }
    platillos {
        int id_platillo PK
        varchar nombre
        decimal precio
        tinyint disponible
    }
    recetas {
        int id_receta PK
        int id_platillo
        int id_inventario
        decimal cantidad
    }
    mesas {
        int id_mesa PK
        int numero
        enum estado
    }
    empleados {
        int id_empleado PK
        varchar nombre
        varchar telefono
        varchar puesto
        time hora_entrada
        time hora_salida
        decimal salario
        tinyint activo
    }
    clientes {
        int id_cliente PK
        varchar nombre
        varchar telefono
        varchar email
        varchar password_hash
        date fecha_registro
    }
    repartidores {
        int id_repartidor PK
        int id_empleado
        varchar nombre
        varchar telefono
        varchar vehiculo
        varchar placas
        enum disponibilidad
    }
    ordenes {
        int id_orden PK
        varchar folio
        int id_cliente
        int id_empleado
        enum tipo_orden
        enum estado
        datetime fecha_hora
        decimal total
        varchar motivo_cancelacion
        int cancelado_por
    }
    detalle_ordenes {
        int id_detalle_orden PK
        int id_orden
        int id_platillo
        int cantidad
        decimal precio_unitario
        decimal subtotal
        text observaciones
    }
    pedidos_locales {
        int id_pedido_local PK
        int id_orden
        int id_mesa
    }
    pedidos_en_linea {
        int id_pedido_en_linea PK
        int id_orden
        int id_repartidor
        decimal costo_envio
        varchar direccion_envio
        enum metodo_pago
    }
    pagos {
        int id_pago PK
        int id_orden
        enum metodo_pago
        decimal monto
        datetime fecha_hora
        int id_empleado
    }
    ventas {
        int id_venta PK
        varchar folio
        int id_orden
        int id_empleado
        datetime fecha_hora
        decimal total
    }
    cortes_caja {
        int id_corte_caja PK
        int id_empleado
        datetime fecha_apertura
        datetime fecha_cierre
        decimal fondo_inicial
        decimal total_efectivo
        decimal total_tarjeta
        decimal total_transferencia
        decimal total_ventas
        decimal devoluciones_efectivo
        decimal efectivo_esperado
        decimal efectivo_contado
        decimal diferencia
        text observaciones
    }
    compras {
        int id_compra PK
        varchar folio
        int id_proveedor
        int id_empleado
        enum estado
        datetime fecha_compra
        datetime fecha_recepcion
        decimal total
    }
    detalle_compras {
        int id_detalle_compra PK
        int id_compra
        int id_inventario
        decimal cantidad
        decimal precio_unitario
        decimal subtotal
    }
    roles {
        int id_rol PK
        varchar nombre
        varchar descripcion
        tinyint nivel_acceso
        enum perfil_bd
        tinyint activo
    }
    usuarios {
        int id_usuario PK
        varchar username
        varchar password_hash
        int id_empleado
        int id_rol
        tinyint activo
        datetime fecha_creacion
    }
    auditoria {
        bigint id_auditoria PK
        datetime fecha_hora
        varchar usuario
        varchar tabla
        varchar accion
        text detalles
    }
    actividades {
        int id_actividad PK
        varchar codigo
        varchar nombre
        varchar descripcion
        set perfiles
    }
    rol_actividades {
        int id_rol
        int id_actividad
    }
    gastos {
        int id_gasto PK
        varchar concepto
        enum categoria
        decimal monto
        date fecha
        int id_empleado
        varchar observaciones
    }
    pagos_nomina {
        int id_pago_nomina PK
        int id_empleado
        date periodo_inicio
        date periodo_fin
        decimal monto
        date fecha_pago
        int registrado_por
        varchar observaciones
    }
    devoluciones {
        int id_devolucion PK
        varchar folio
        int id_orden
        int id_empleado
        decimal monto
        enum metodo_reembolso
        varchar motivo
        datetime fecha_hora
    }
```

Tablas: 25 · Relaciones (FK): 30

Tablas de la versión 2 (roles por actividad, finanzas, devoluciones): `actividades`, `rol_actividades`, `gastos`, `pagos_nomina`, `devoluciones`.

`login_intentos` se crea en `sql/09_login_dashboards_backup.sql` (bloqueo por intentos fallidos) y no está en este diagrama.
