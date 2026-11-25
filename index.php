<?php
// index.php – Punto de entrada principal

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

if (!estaLogueado()) {
    redirect('modules/auth/login.php');
}

$modulos = [
    'dashboard' => __DIR__ . '/modules/dashboard.php',
    'ventas'    => __DIR__ . '/modules/ventas.php',
    // Cuando crees más módulos, agrégalos aquí:
    // 'auditoria' => __DIR__ . '/modules/auditoria.php',
    // 'ordenes'   => __DIR__ . '/modules/ordenes.php',
    // 'cocina'    => __DIR__ . '/modules/cocina.php',
];

$moduloSolicitado = strtolower(trim((string) ($_GET['mod'] ?? $_GET['page'] ?? 'dashboard')));

if (!array_key_exists($moduloSolicitado, $modulos)) {
    setFlash('warning', 'El módulo solicitado no existe; se cargó el Dashboard.');
    $moduloSolicitado = 'dashboard';
}

require $modulos[$moduloSolicitado];