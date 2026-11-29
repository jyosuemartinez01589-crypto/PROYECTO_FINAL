# PROYECTO_FINAL — Taquería

Base de datos **MySQL 8** (`taqueria`) y aplicación **PHP sin framework** (PDO, Tailwind por CDN) para una taquería: pedidos del local y en línea, cocina, caja, compras, nómina, gastos, auditoría y respaldos. Proyecto de la materia Taller de Bases de Datos (Ing. TICs).

## Instalación (Laragon + PowerShell)

Ejecuta los scripts SQL **en este orden** (como root). Los seeds van **antes** de los triggers: si no, descontarían stock y llenarían la auditoría.

```powershell
$mysql = "C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe"
foreach ($f in "01_schema","02_seed","02b_seed_demo_volumen","03_user_roles","04_triggers","05_procedures","07_triggers_auditoria","08_roles_seed","09_login_dashboards_backup") {
    cmd /c "`"$mysql`" -u root < sql\$f.sql"
}
```

* `02b_seed_demo_volumen.sql` es **opcional**: agrega ~390 pedidos de noviembre con sus pagos y ventas para que los reportes tengan datos. Quítalo de la lista si prefieres la base casi vacía.
* Para empezar de cero, vuelve a correr `01_schema.sql` (borra y recrea la base `taqueria`).

Después crea las cuentas del personal (contraseñas temporales con hash bcrypt, se muestran **una sola vez**):

```powershell
php utilities\02_crear_usuarios_iniciales.php --dry-run   # solo muestra
php utilities\02_crear_usuarios_iniciales.php             # crea las cuentas
```

* No hay contraseñas fijas de prueba: las genera esa utilidad. El rol se deduce del puesto (Gerente → admin, Cajera → cajero, Mesera → mesero, Taquero/Cocinera → cocinero, Auditor → auditor).
* Para el **auditor**: crea un empleado con puesto «Auditor» desde el panel del admin y vuelve a correr la utilidad (o asígnale usuario en `index.php?mod=usuarios`).
* Los **clientes** se registran solos en `modules/auth/register.php` e inician sesión con su correo.

## Roles, perfiles y actividades

* Un **rol** (`roles`) tiene un **perfil** (`roles.perfil_bd`: admin, auditor, cajero, mesero o cocinero). El perfil decide con qué cuenta de MySQL (`app_<perfil>`) se conecta la persona y qué panel abre.
* Las **actividades** (`actividades` + `rol_actividades`) son lo que puede hacer cada rol. El administrador da de alta roles y marca sus actividades en `index.php?mod=roles`; todo queda guardado en la base de datos.
* Solo se pueden asignar actividades compatibles con el perfil del rol (la cuenta de MySQL del perfil no podría hacer otra cosa). El rol `admin` siempre tiene todas.
* Cada módulo exige una actividad (`includes/permisos.php`); el menú solo muestra lo permitido.

## Funciones por rol

* **Admin**: alta de roles y asignación de actividades; usuarios y empleados; gastos generales; pago de empleados (nómina); compras a proveedores (al recibirlas suma el inventario); auditoría; respaldos; panel con ganancia neta del mes.
* **Auditor** (solo lectura): inversión en ingredientes, pago de empleados, gastos generales y ganancia neta (`Finanzas`); ventas; bitácora de auditoría.
* **Cajero**: corte de caja (abrir con fondo, cerrar contando el efectivo); cobros del local y de las entregas en línea; cancelar pedidos; devoluciones.
* **Mesero**: dar de alta pedidos del local (botones + / −); cancelar sus pedidos pendientes; marcar entregado; mesas.
* **Cocinero**: tablero de cocina con «Pedido por: <quién> · Mesa N» (o «Cliente en línea»); avanza el estado pendiente → preparando → listo.
* **Cliente**: pedir en línea con un clic para sumar o restar cada platillo, apartado «Disponibles ahora», monto total (platillos + envío de $25), tres opciones de pago (efectivo, tarjeta o transferencia al entregar) y «Mis pedidos» con el avance de cada uno.

## Seguridad

* Contraseñas con `password_hash()` / `password_verify()` (bcrypt); bloqueo tras 5 intentos fallidos en 15 minutos (`login_intentos`); token CSRF en todos los formularios; cookie de sesión HttpOnly + SameSite y cierre a los 30 minutos de inactividad.
* Todas las consultas son preparadas (PDO, `ATTR_EMULATE_PREPARES = false`) y toda salida va escapada con `e()`.
* El servidor recalcula precios, disponibilidad y totales de cada pedido; nunca confía en el total que manda el navegador.
* Mínimo privilegio por cuenta de MySQL: ver `docs/usuarios_bd.md`.

## Base de datos

* Triggers de negocio: cliente obligatorio en pedidos en línea, empleado en los del local, validación y descuento de stock, devolución de stock al cancelar, la compra recibida suma el inventario. Más triggers de auditoría en `07_triggers_auditoria.sql` (uno por operación en cada tabla importante).
* Procedimientos almacenados: pagos, cortes de caja, cancelaciones, devoluciones, folios y los reportes (ver `docs/reportes.md`).
* Transacciones en PHP (`beginTransaction` / `commit` / `rollBack`): nuevo pedido, nueva compra y edición de roles.
* Diagrama entidad-relación: `docs/diagrama_er.md` (Mermaid, generado desde el esquema).

## Respaldos

1. Copia las credenciales: `Copy-Item config\mysql-backup.cnf.example config\mysql-backup.cnf`
2. Desde la web (admin): `index.php?mod=backups` → crear / descargar.
3. Diario y automático: `powershell -ExecutionPolicy Bypass -File utilities\04_programar_backup.ps1 -Hora "02:00"`
4. Manual: `php utilities\03_backup_cli.php full` (también `schema` o `data`).

Los archivos quedan en `Backups/` (`.sql.gz`, verificados, retención de 30 días, log en `Backups/logs/`).

**Restaurar** (descomprime el `.sql.gz` con 7-Zip y luego):

```powershell
cmd /c "`"$mysql`" -u root taqueria < Backups\taqueria_full_AAAA-MM-DD_HH-MM-SS.sql"
```

Los triggers usan `DEFINER trigger_runner`: ejecuta antes `03_user_roles.sql` si restauras en un servidor nuevo.

## Pruebas

Guía paso a paso en `docs/pruebas_seguridad.md` y consultas de prueba en `sql/pruebas_SQL.sql` (bloque `QA-V2` para las funciones nuevas).

## Pendiente conocido

* Las contraseñas de MySQL están en `config/database.php` y en `sql/03` / `sql/09` (igual que el ejemplo de la materia): en producción muévelas a variables de entorno.
* No hay CRUD de catálogos (platillos, inventario, proveedores, clientes, mesas), perfil/cambio de contraseña ni script de restauración automático.
