$mysql = (Get-ChildItem "C:\laragon\bin\mysql" -Recurse -Filter mysql.exe | Select-Object -First 1).FullName
$raiz = Split-Path -Parent $PSScriptRoot
$destino = Join-Path $raiz "sql\10_usuarios_seed.sql"
$consulta = @'
SELECT CONCAT('INSERT INTO taqueria.usuarios (username, password_hash, id_empleado, id_rol, activo) VALUES (', QUOTE(u.username), ', ', QUOTE(u.password_hash), ', (SELECT id_empleado FROM taqueria.empleados WHERE nombre = ', QUOTE(e.nombre), ' LIMIT 1), (SELECT id_rol FROM taqueria.roles WHERE nombre = ', QUOTE(r.nombre), ' LIMIT 1), ', u.activo, ') ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), activo = VALUES(activo);') FROM taqueria.usuarios u JOIN taqueria.empleados e ON e.id_empleado = u.id_empleado JOIN taqueria.roles r ON r.id_rol = u.id_rol ORDER BY u.id_usuario;
'@
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$lineas = & $mysql -u root --default-character-set=utf8mb4 --raw -N -B -e $consulta
[System.IO.File]::WriteAllLines($destino, $lineas, (New-Object System.Text.UTF8Encoding($false)))
Write-Host ("Usuarios exportados: " + @($lineas).Count)