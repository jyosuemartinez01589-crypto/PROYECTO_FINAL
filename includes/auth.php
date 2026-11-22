<?php
// config/auth.php
require_once __DIR__ . '/database.php';

/**
 * Verifica usuario y contraseña del personal.
 * Devuelve ['id_usuario' => ..., 'rol' => 'cajero'] o null si falla.
 */
function autenticarPersonal(string $username, string $password): ?array
{
    $pdo = conectarSegunRol('login');

    $stmt = $pdo->prepare(
        'SELECT u.id_usuario, u.password_hash, r.nombre AS rol
         FROM usuarios u
         JOIN roles r ON r.id_rol = u.id_rol
         WHERE u.username = ? AND u.activo = 1 AND r.activo = 1'
    );
    $stmt->execute([$username]);
    $u = $stmt->fetch();

    if (!$u || !password_verify($password, $u['password_hash'])) {
        return null;
    }

    // 'Cajero' -> 'cajero', coincide con las llaves de conectarSegunRol()
    return [
        'id_usuario' => (int) $u['id_usuario'],
        'rol'        => strtolower($u['rol']),
    ];
}

