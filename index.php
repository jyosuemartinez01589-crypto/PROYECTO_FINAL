<?php
// index.php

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
    'usuarios'  => __DIR__ . '/modules/usuarios.php',
];

$parametroModulo = $_GET['mod'] ?? $_GET['page'] ?? 'dashboard';
$moduloSolicitado = strtolower(trim((string) $parametroModulo));

if (!array_key_exists($moduloSolicitado, $modulos)) {
    setFlash('warning', 'El módulo solicitado no existe; se cargó el Dashboard.');
    $moduloSolicitado = 'dashboard';
}

require $modulos[$moduloSolicitado];