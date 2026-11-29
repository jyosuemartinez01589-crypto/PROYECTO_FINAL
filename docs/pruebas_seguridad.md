# Pruebas manuales (hazlas en Laragon)

Antes: carga los SQL en el orden del README y crea las cuentas con `utilities/02_crear_usuarios_iniciales.php`.

## 1. Base de datos

* Los 9 scripts corren sin error y en orden.
* `CALL sp_reporte_ganancia_neta('2026-11-01','2026-11-30');` devuelve una fila.
* Prueba `QA-P01` (un pago que liquida la orden crea la venta) y el bloque `QA-V2` de `sql/pruebas_SQL.sql`.
* `SHOW TRIGGERS;` lista los 6 triggers de negocio y los de auditoría.

## 2. Transacciones (Parte 6 del manual)

* Mesero: pide más porciones de las que hay (el trigger lanza «stock insuficiente»). Verifica que **no** quedó orden, detalle ni mesa ocupada.
* Cancela un pedido pendiente: el stock vuelve a subir y la mesa se libera.
* Compras: registra una compra (queda `pendiente`, el stock no cambia); recíbela y el stock sube; si la recibes dos veces (con una pestaña vieja) debe avisar que ya no está pendiente.
* Roles: guarda un rol con actividades; si algo falla a la mitad, el rol conserva las anteriores.

## 3. Seguridad de la app

* **Sin sesión**: abrir `index.php?mod=cobros` redirige al login.
* **Permisos por actividad**: entra como mesero y escribe `index.php?mod=finanzas` a mano: debe rechazarlo y volver al inicio.
* **Roles dinámicos**: crea un rol con perfil `cajero` y solo la actividad `ventas.ver`; crea un usuario con ese rol; comprueba que solo ve «Ventas». Quítale la actividad desde `Roles` y espera hasta 60 s (caché de sesión) o vuelve a entrar.
* **Perfil vs. actividad**: en `Roles`, un rol de perfil `mesero` no deja marcar «Cobros» (no es compatible).
* **CSRF**: reenvía un formulario sin el campo `csrf` (herramientas de desarrollo del navegador): debe decir que la sesión del formulario expiró.
* **Inyección SQL**: en el motivo de una cancelación escribe `x'; DROP TABLE ordenes; --`. Debe guardarse como texto (todas las consultas son preparadas).
* **Total del navegador**: edita el JSON del carrito desde las herramientas de desarrollo con un precio falso. El servidor recalcula con la base y el total no cambia.
* **Mínimo privilegio**: entra a MySQL como `app_cocinero` y prueba `UPDATE ordenes SET total = 0;` (debe negarlo) y `SELECT password_hash FROM usuarios;` (debe negarlo).
* **Bloqueo de login**: 5 contraseñas incorrectas seguidas bloquean 15 minutos.

## 4. Flujos por rol

* Mesero: nuevo pedido → aparece en cocina con «Pedido por: <nombre>» → cocina lo marca listo → mesero lo marca entregado.
* Cajero: abrir corte → cobrar → devolución en efectivo → cerrar corte (el esperado ya descuenta la devolución).
* Cliente: pedir en línea (botones + / −, total con envío, forma de pago) → aparece en «Mis pedidos» y en cocina como «Cliente en línea» → el cajero lo cobra al entregar.
* Auditor: «Finanzas» con inversión, nómina, gastos y ganancia neta; no puede modificar nada.
