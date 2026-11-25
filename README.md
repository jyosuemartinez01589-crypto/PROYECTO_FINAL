# PROYECTO_FINAL — Taquería

El objetivo es la planeación, creación y análisis para crear una base de datos funcional.

## Instalación (Laragon + PowerShell)

Ejecuta los scripts SQL **en este orden** (como root):

```powershell
$mysql = "C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe"
foreach ($f in "01_schema","02_seed","03_user_roles","04_triggers","05_procedures","07_triggers_auditoria","08_roles_seed","09_login_dashboards_backup") {
    cmd /c "`"$mysql`" -u root < sql\$f.sql"
}
```

Después crea las cuentas del personal (genera contraseñas temporales con hash bcrypt):

```powershell
php utilities\02_crear_usuarios_iniciales.php --dry-run   # solo muestra
php utilities\02_crear_usuarios_iniciales.php             # crea las cuentas
```

## Login y registro

- **Personal** (`usuarios`): inicia sesión con su *usuario*. Las cuentas las crea el administrador
  desde `index.php?mod=usuarios` (cada cuenta necesita empleado y rol).
- **Clientes** (`clientes`): se registran solos en `modules/auth/register.php` e inician sesión con su *correo*.
- Contraseñas siempre con `password_hash()` / `password_verify()` (bcrypt). Nunca se guardan en texto plano.
- Bloqueo tras 5 intentos fallidos en 15 minutos (tabla `login_intentos`), token CSRF en formularios,
  cookie de sesión HttpOnly + SameSite y cierre por 30 min de inactividad.

## Dashboards por rol

`modules/dashboard.php` carga `modules/dashboards/<rol>.php` según `roles.nombre`.
Cada panel usa la conexión MySQL de su rol (`app_admin`, `app_cajero`, …), así que
solo ve lo que sus permisos permiten.

| Rol | Nivel | Panel |
|---|---|---|
| admin | 10 | Ventas, stock, usuarios por rol, accesos fallidos, estado de respaldos, auditoría |
| auditor | 7 | Solo lectura: bitácora, accesos fallidos, reportes |
| cajero | 5 | Cobros pendientes, mis ventas, pagos por método, corte de caja |
| mesero | 3 | Mesas (libre/ocupada) y mis órdenes activas |
| cocinero | 2 | Cola de cocina: pendiente → preparando → lista |
| cliente | — | Mis últimas órdenes y menú disponible |

## Respaldos

1. Copia las credenciales: `Copy-Item config\mysql-backup.cnf.example config\mysql-backup.cnf`
2. Desde la web (admin): `index.php?mod=backups` → crear / descargar.
3. Diario y automático:
   `powershell -ExecutionPolicy Bypass -File utilities\04_programar_backup.ps1 -Hora "02:00"`
4. Manual: `php utilities\03_backup_cli.php full` (también `schema` o `data`).

Los archivos quedan en `Backups/` (`.sql.gz`, verificados, con retención de 30 días y log en `Backups/logs/`).

**Restaurar** (descomprime el `.sql.gz` con 7-Zip y luego):

```powershell
cmd /c "`"$mysql`" -u root taqueria < Backups\taqueria_full_AAAA-MM-DD_HH-MM-SS.sql"
```

(Los triggers usan `DEFINER trigger_runner`: ejecuta antes `03_user_roles.sql` si restauras en un servidor nuevo.)

## Pendiente

- `modules/ventas.php` sigue vacío (por eso no aparece en el menú).
- Las contraseñas de MySQL están en `config/database.php` y `sql/03` / `sql/09`: en producción muévelas a variables de entorno.
