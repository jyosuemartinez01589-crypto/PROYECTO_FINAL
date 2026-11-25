<?php
// includes/auth.php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';

function estaLogueado(): bool
{
    return !empty($_SESSION['usuario_id']) && !empty($_SESSION['rol']);
}

function usuarioActual(): string
{
    return (string) ($_SESSION['username'] ?? '');
}

function rolActual(): string
{
    return (string) ($_SESSION['rol'] ?? '');
}

function requerirLogin(string $loginUrl = 'modules/auth/login.php'): void
{
    if (!estaLogueado()) {
        redirect($loginUrl);
    }
}

function intentarLogin(string $username, string $password): array
{
    $usernameLimpio = trim($username);

    if ($usernameLimpio === '' || $password === '') {
        return [
            'ok'    => false,
            'error' => 'Ingresa tu usuario y contraseña.',
        ];
    }

    $pdo = getLoginDB();

    $sql = 'SELECT u.id_usuario,
                   u.username,
                   u.password_hash,
                   u.id_empleado,
                   u.activo AS usuario_activo,
                   r.nombre AS rol,
                   r.nivel_acceso,
                   r.activo AS rol_activo
              FROM usuarios u
              JOIN roles r ON r.id_rol = u.id_rol
             WHERE u.username = :username
             LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':username' => $usernameLimpio]);
    $usuario = $stmt->fetch();

    if (!$usuario || !password_verify($password, (string) $usuario['password_hash'])) {
        return [
            'ok'    => false,
            'error' => 'Usuario o contraseña incorrectos.',
        ];
    }

    if ((int) $usuario['usuario_activo'] !== 1 || (int) $usuario['rol_activo'] !== 1) {
        return [
            'ok'    => false,
            'error' => 'Tu cuenta o rol se encuentra inactivo.',
        ];
    }

    session_regenerate_id(true);

    $_SESSION['usuario_id']   = (int) $usuario['id_usuario'];
    $_SESSION['username']     = (string) $usuario['username'];
    $_SESSION['id_empleado']  = (int) $usuario['id_empleado'];
    $_SESSION['rol']          = strtolower(trim((string) $usuario['rol']));
    $_SESSION['nivel_acceso'] = (int) $usuario['nivel_acceso'];

    return [
        'ok'    => true,
        'error' => null,
    ];
}

function cerrarSesion(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }

    session_destroy();
}