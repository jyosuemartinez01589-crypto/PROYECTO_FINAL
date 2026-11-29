<?php
// utilities/02_crear_usuarios_iniciales.php
// Crea una cuenta (con contraseña temporal aleatoria y hash bcrypt) para
// cada empleado activo que todavía no tenga usuario. El rol se deduce del
// puesto (el rol da el perfil de conexión: roles.perfil_bd). Requiere haber ejecutado sql/08_roles_seed.sql.
//
// Uso (PowerShell):
//   php utilities\02_crear_usuarios_iniciales.php --dry-run   (solo muestra)
//   php utilities\02_crear_usuarios_iniciales.php             (crea las cuentas)
//
// Las contraseñas temporales se imprimen UNA sola vez: anótalas y pide a
// cada persona que la cambie.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo desde la línea de comandos.');
}

require_once __DIR__ . '/../config/database.php';

$simulacro = in_array('--dry-run', $argv, true);

// puesto (minúsculas) => rol
$puestoARol = [
    'gerente'   => 'admin',
    'cajera'    => 'cajero',
    'cajero'    => 'cajero',
    'mesera'    => 'mesero',
    'mesero'    => 'mesero',
    'taquero'   => 'cocinero',
    'cocinero'  => 'cocinero',
    'cocinera'  => 'cocinero',
    'auditor'   => 'auditor',
    'auditora'  => 'auditor',
    'contador'  => 'auditor',
];

function sinAcentos(string $texto): string
{
    return strtr(mb_strtolower($texto), [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
    ]);
}

function passwordTemporal(int $largo = 12): string
{
    $letras  = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ';
    $digitos = '23456789';
    $todo    = $letras . $digitos;

    do {
        $pass = '';
        for ($i = 0; $i < $largo; $i++) {
            $pass .= $todo[random_int(0, strlen($todo) - 1)];
        }
    } while (!preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass));

    return $pass;
}

$pdo = conectarSegunRol('admin');

$roles = [];
foreach ($pdo->query('SELECT id_rol, nombre FROM roles WHERE activo = 1')->fetchAll() as $r) {
    $roles[strtolower($r['nombre'])] = (int) $r['id_rol'];
}

if ($roles === []) {
    fwrite(STDERR, "No hay roles. Ejecuta primero sql/08_roles_seed.sql\n");
    exit(1);
}

$empleados = $pdo->query(
    'SELECT e.id_empleado, e.nombre, e.puesto
       FROM empleados e
       LEFT JOIN usuarios u ON u.id_empleado = e.id_empleado
      WHERE e.activo = 1 AND u.id_usuario IS NULL
      ORDER BY e.id_empleado'
)->fetchAll();

if ($empleados === []) {
    echo "No hay empleados activos sin cuenta.\n";
    exit(0);
}

$insert = $pdo->prepare(
    'INSERT INTO usuarios (username, password_hash, id_empleado, id_rol, activo)
     VALUES (:u, :h, :e, :r, 1)'
);
$existe = $pdo->prepare('SELECT COUNT(*) FROM usuarios WHERE username = :u');

printf("%-26s %-10s %-22s %s\n", 'Empleado', 'Rol', 'Usuario', 'Contraseña temporal');
echo str_repeat('-', 80), PHP_EOL;

foreach ($empleados as $emp) {
    $rol = $puestoARol[mb_strtolower(trim((string) $emp['puesto']))] ?? null;

    if ($rol === null || !isset($roles[$rol])) {
        printf("%-26s %-10s (sin rol para el puesto \"%s\": se omite)\n", $emp['nombre'], '-', $emp['puesto']);
        continue;
    }

    $partes = preg_split('/\s+/', sinAcentos(trim($emp['nombre'])));
    $base   = trim(preg_replace('/[^a-z0-9.]/', '', $partes[0] . '.' . ($partes[1] ?? '')), '.');
    $base   = mb_substr($base, 0, 40);
    if (strlen($base) < 3) {
        $base = 'usuario' . (int) $emp['id_empleado'];
    }
    $username = $base;
    $n = 1;
    while (true) {
        $existe->execute([':u' => $username]);
        if ((int) $existe->fetchColumn() === 0) {
            break;
        }
        $username = $base . (++$n);
    }

    $pass = passwordTemporal();

    if (!$simulacro) {
        $insert->execute([
            ':u' => $username,
            ':h' => password_hash($pass, PASSWORD_DEFAULT),
            ':e' => (int) $emp['id_empleado'],
            ':r' => $roles[$rol],
        ]);
    }

    printf("%-26s %-10s %-22s %s\n", $emp['nombre'], $rol, $username, $simulacro ? '(simulacro)' : $pass);
}

echo PHP_EOL, $simulacro
    ? "Simulacro: no se creó nada. Quita --dry-run para crear las cuentas.\n"
    : "Listo. Guarda estas contraseñas ahora: no se vuelven a mostrar.\n";
