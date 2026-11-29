# Reportes (procedimientos almacenados)

Todos se ejecutan con `CALL` desde PHP (`llamarSP()` en `includes/helpers.php`) o desde la consola de MySQL. Fechas en formato `AAAA-MM-DD`.

* Resumen del panel: `CALL sp_reporte_resumen_dashboard(@vh,@ih,@vm,@im,@oa,@sb,@tm);` (siete parámetros OUT).
* Ventas del periodo: `CALL sp_reporte_ventas_periodo('2026-11-01','2026-11-30');`
* Platillos más vendidos: `CALL sp_reporte_top_platillos('2026-11-01','2026-11-30',5);`
* Insumos bajo su mínimo: `CALL sp_reporte_stock_bajo();`
* Ventas por empleado: `CALL sp_reporte_ventas_empleado('2026-11-01','2026-11-30');`
* Consumo de insumos: `CALL sp_reporte_consumo_insumos('2026-11-01','2026-11-30');`
* Platillos sin venta: `CALL sp_reporte_platillos_sin_venta('2026-11-01','2026-11-30');`

## Finanzas (auditor y admin, módulo `finanzas`)

* **Inversión en ingredientes** (compras *recibidas*, por insumo): `CALL sp_reporte_inversion_ingredientes(:desde,:hasta);`
* **Pago de empleados** (nómina pagada, por empleado): `CALL sp_reporte_pago_empleados(:desde,:hasta);`
* **Gastos generales** por categoría, con `GROUP BY` + `HAVING`: `CALL sp_reporte_gastos_generales(:desde,:hasta);`
* **Ganancia neta**: `CALL sp_reporte_ganancia_neta(:desde,:hasta);`
  * ingresos netos = ventas − devoluciones
  * egresos = inversión en ingredientes + pago de empleados + gastos generales
  * ganancia neta = ingresos netos − egresos (devuelve también el margen en %)

Prueba rápida con los seeds `02` + `02b`: `CALL sp_reporte_ganancia_neta('2026-11-01','2026-11-30');` debe dar una ganancia neta cercana a $14,365.

## Operaciones de caja (con transacción dentro del procedimiento)

* `sp_registrar_pago`, `sp_abrir_corte_caja`, `sp_cerrar_corte_caja`, `sp_registrar_devolucion`, `sp_cancelar_orden`, `sp_siguiente_folio_orden`.
* Las operaciones que PHP arma por pasos (nuevo pedido, nueva compra, editar un rol) usan `beginTransaction()` / `commit()` / `rollBack()` en `includes/pedidos_lib.php`, `modules/compras.php` y `modules/roles.php`.
