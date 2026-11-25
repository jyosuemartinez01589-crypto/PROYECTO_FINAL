<?php
// config/database.php

function conectarSegunRol(string $rol): PDO
{
    static $conexiones = [];

    $rolNormalizado = strtolower(trim($rol));

    $credenciales = [
        'admin'    => ['app_admin',          'Adm1n_Taqueria_2026!'],
        'mesero'   => ['app_mesero',         'Mes3r0_Taqueria_2026!'],
        'cajero'   => ['app_cajero',         'Caj4_Taqueria_2026!'],
        'cocinero' => ['app_cocinero',       'C0c1n4_Taqueria_2026!'],
        'auditor'  => ['app_auditor',        'Aud1t_Taqueria_2026!'],
        'cliente'  => ['app_portal_cliente', 'Cl13nt3_Taqueria_2026!'],
    ];

    if (!isset($credenciales[$rolNormalizado])) {
        throw new RuntimeException("Rol no reconocido: $rol");
    }

    if (isset($conexiones[$rolNormalizado]) && $conexiones[$rolNormalizado] instanceof PDO) {
        return $conexiones[$rolNormalizado];
    }

    [$usuario, $password] = $credenciales[$rolNormalizado];

    $dsn = 'mysql:host=127.0.0.1;dbname=taqueria;charset=utf8mb4';
    $conexiones[$rolNormalizado] = new PDO($dsn, $usuario, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    return $conexiones[$rolNormalizado];
}

function getLoginDB(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $usuario  = 'app_login';
    $password = 'L0g1n_Taqueria_2026!';
    $dsn      = 'mysql:host=127.0.0.1;dbname=taqueria;charset=utf8mb4';

    $pdo = new PDO($dsn, $usuario, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    return $pdo;
}

function getDB(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    // Conexión inicial funcional en Laragon (ajusta usuario/contraseña si tu root tiene clave)
    $usuario  = 'root';
    $password = '';
    $dsn      = 'mysql:host=127.0.0.1;dbname=taqueria;charset=utf8mb4';

    $pdo = new PDO($dsn, $usuario, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    return $pdo;
}