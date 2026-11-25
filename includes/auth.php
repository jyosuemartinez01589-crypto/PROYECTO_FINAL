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