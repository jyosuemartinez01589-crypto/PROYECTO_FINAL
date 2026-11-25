<?php
// utilities/01_generate_password.php
// Genera el hash (bcrypt) de una contraseña para pegarlo en un INSERT manual.
//
// Uso (PowerShell):
//   php utilities\01_generate_password.php "MiClave123"
//   php utilities\01_generate_password.php          (la pide por teclado)

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo desde la línea de comandos.');
}

require_once __DIR__ . '/../includes/validacion.php';

$password = $argv[1] ?? '';

if ($password === '') {
    $password = trim((string) readline('Contraseña: '));
}

$error = validarPassword($password);
if ($error !== null) {
    fwrite(STDERR, "Contraseña no válida: $error\n");
    exit(1);
}

echo password_hash($password, PASSWORD_DEFAULT), PHP_EOL;
