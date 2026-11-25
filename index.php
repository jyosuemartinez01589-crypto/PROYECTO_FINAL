<?php
// index.php

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

iniciarSesionSegura();

if (!estaLogueado()) {
    redirect('modules/auth/login.php');
}

$modulos = [
    'dashboard' => __DIR__ . '/modules/dashboard.php',
    'ventas'    => __DIR__ . '/modules/ventas.php',
    'usuarios'  => __DIR__ . '/modules/usuarios.php',
    'auditoria' => __DIR__ . '/modules/auditoria.php',
    'backups'   => __DIR__ . '/modules/backups.php',
];

$parametroModulo = $_GET['mod'] ?? $_GET['page'] ?? 'dashboard';
$moduloSolicitado = strtolower(trim((string) $parametroModulo));

if (!array_key_exists($moduloSolicitado, $modulos)) {
    setFlash('warning', 'El módulo solicitado no existe; se cargó el Dashboard.');
    $moduloSolicitado = 'dashboard';
} elseif (!puedeAcceder($moduloSolicitado)) {
    setFlash('warning', 'No tienes permiso para abrir ese módulo; se cargó tu Dashboard.');
    $moduloSolicitado = 'dashboard';
}

$_GET['mod'] = $moduloSolicitado; // para resaltar el menú correcto

require $modulos[$moduloSolicitado];
