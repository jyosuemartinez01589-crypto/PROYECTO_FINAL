<?php
// config/database.php
function conectarSegunRol(string $rol): PDO
{
    $credenciales = [
        'admin'    => ['app_admin',          'Adm1n_Taqueria_2026!'],
        'mesero'   => ['app_mesero',         'Mes3r0_Taqueria_2026!'],
        'cajero'   => ['app_cajero',         'Caj4_Taqueria_2026!'],
        'cocinero' => ['app_cocinero',       'C0c1n4_Taqueria_2026!'],
        'auditor'  => ['app_auditor',        'Aud1t_Taqueria_2026!'],
        'cliente'  => ['app_portal_cliente', 'Cl13nt3_Taqueria_2026!'],
    ];

    if (!isset($credenciales[$rol])) {
        throw new RuntimeException("Rol no reconocido: $rol");
    }

    [$usuario, $password] = $credenciales[$rol];

    $dsn = 'mysql:host=localhost;dbname=taqueria;charset=utf8mb4';
    return new PDO($dsn, $usuario, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
}
