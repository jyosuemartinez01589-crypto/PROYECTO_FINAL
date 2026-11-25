<?php
// includes/auth.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/helpers.php';

function estaLogueado(): bool
{
    return !empty($_SESSION['usuario_id']) && !empty($_SESSION['rol']);
}

function rolActual(): string
{
    return (string) ($_SESSION['rol'] ?? '');
}

function usuarioActual(): string
{
    return (string) ($_SESSION['username'] ?? '');
}

function tieneRol(array $rolesPermitidos): bool
{
    if (!estaLogueado()) {
        return false;
    }
    return in_array(rolActual(), $rolesPermitidos, true);
}

function requerirLogin(string $loginUrl = 'modules/auth/login.php'): void
{
    if (!estaLogueado()) {
        redirect($loginUrl);
    }
}

function requerirRol(array $rolesPermitidos, string $fallbackUrl = 'index.php'): void
{
    requerirLogin();
    if (!tieneRol($rolesPermitidos)) {
        setFlash('error', 'No tienes permisos para acceder a este módulo.');
        redirect($fallbackUrl);
    }
}

function iniciarSesionUsuario(array $usuario): void
{
    session_regenerate_id(true);
    $_SESSION['usuario_id']  = $usuario['id_usuario'] ?? $usuario['id_cliente'] ?? null;
    $_SESSION['username']    = $usuario['username'] ?? $usuario['email'] ?? '';
    $_SESSION['nombre']      = $usuario['nombre'] ?? '';
    $_SESSION['rol']         = strtolower((string) ($usuario['rol'] ?? ''));
    $_SESSION['id_empleado'] = $usuario['id_empleado'] ?? null;
    $_SESSION['usuario']     = $_SESSION['username'];
}

function cerrarSesion(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

function validarCredenciales(string $username, string $password): bool
{
    $username = trim($username);
    if ($username === '' || $password === '') {
        return false;
    }

    try {
        $dsn = 'mysql:host=localhost;dbname=taqueria;charset=utf8mb4';
        $pdoLogin = new PDO($dsn, 'app_login', 'L0g1n_Taqueria_2026!', [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        $sql = "
            SELECT
                u.id_usuario,
                u.username,
                u.password_hash,
                u.id_empleado,
                u.activo AS usuario_activo,
                e.nombre,
                e.activo AS empleado_activo,
                LOWER(r.nombre) AS rol,
                r.activo AS rol_activo
            FROM usuarios u
            INNER JOIN empleados e ON e.id_empleado = u.id_empleado
            INNER JOIN roles r ON r.id_rol = u.id_rol
            WHERE u.username = :username
            LIMIT 1
        ";
        $stmt = $pdoLogin->prepare($sql);
        $stmt->execute([':username' => $username]);
        $usuario = $stmt->fetch();

        if (
            !$usuario ||
            (int) $usuario['usuario_activo'] !== 1 ||
            (int) $usuario['empleado_activo'] !== 1 ||
            (int) $usuario['rol_activo'] !== 1 ||
            !password_verify($password, (string) $usuario['password_hash'])
        ) {
            return false;
        }

        iniciarSesionUsuario($usuario);
        return true;
    } catch (Throwable $e) {
        return false;
    }
}