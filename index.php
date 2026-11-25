<?php
// index.php – Entrada del proyecto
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
];

$modulo = $_GET['mod'] ?? $_GET['page'] ?? 'dashboard';
require $modulos[$modulo] ?? $modulos['dashboard'];