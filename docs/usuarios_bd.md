# Cuentas de MySQL y privilegios (principio de mínimo privilegio)

La app nunca se conecta como `root`. Cada **perfil** usa su propia cuenta (`config/database.php`, función `conectarSegunRol()`), creada en `sql/03_user_roles.sql`:

* `app_login`: solo lee `usuarios`, `roles` y las columnas de login de `clientes`; registra `login_intentos`. Es la única cuenta que ve `password_hash`.
* `app_admin`: todos los privilegios sobre la base `taqueria` (perfil `admin`).
* `app_auditor`: `SELECT` sobre toda la base + `EXECUTE` de los reportes (ganancia neta, inversión, nómina, gastos).
* `app_cajero`: lee órdenes/detalle/mesas/pagos/ventas/devoluciones; inserta `pagos`, `ventas`, `cortes_caja`; ejecuta `sp_registrar_pago`, `sp_abrir_corte_caja`, `sp_cerrar_corte_caja`, `sp_registrar_devolucion`, `sp_cancelar_orden`.
* `app_mesero`: crea órdenes y detalle del local, cambia el estado de las mesas, lee el catálogo con porciones; ejecuta `sp_siguiente_folio_orden` y `sp_cancelar_orden`.
* `app_cocinero`: lee órdenes y detalle; **solo** puede actualizar la columna `ordenes.estado`; lee nombre/puesto de quien tomó el pedido (privilegio por columna).
* `app_portal_cliente`: lee la vista `v_catalogo_online`; inserta `ordenes`, `detalle_ordenes`, `pedidos_en_linea`; ejecuta `sp_cliente_mis_pedidos` (solo ve sus pedidos). No puede leer `ordenes` ni insertar pagos.
* `trigger_runner`: es el `DEFINER` de los triggers (descuenta/devuelve stock y escribe `auditoria`); el resto de cuentas no necesita tocar `inventario`.
* `app_backup`: solo lo necesario para `mysqldump`.

## Roles de la app vs. cuentas de MySQL

* Un **rol** (tabla `roles`) tiene un **perfil** (`roles.perfil_bd`): es la cuenta de MySQL con la que se conectan sus usuarios y el panel que abren.
* Las **actividades** (tablas `actividades` y `rol_actividades`) deciden qué módulos ve y qué botones usa cada rol. El admin las edita en `index.php?mod=roles`.
* Doble barrera: aunque se asigne una actividad por error, la cuenta MySQL del perfil no podrá hacer lo que no tenga concedido. Por eso cada actividad declara con qué perfiles es compatible (`actividades.perfiles`) y la pantalla de roles solo deja marcar las compatibles.
* El rol llamado `admin` siempre tiene todas las actividades y no se puede modificar ni desactivar.
