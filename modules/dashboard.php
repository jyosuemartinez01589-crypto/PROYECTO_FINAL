<?php
// modules/dashboard.php
// Enrutador: carga el panel que corresponde al rol de la sesión
// (modules/dashboards/<rol>.php). El rol sale de roles.nombre en la BD.

iniciarSesionSegura();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/layout.php';

requerirLogin('modules/auth/login.php');

// Obtén el rol actual del usuario
$rolDashboard = rolActual();

// Define la lista de roles que tienen un dashboard
$rolesConDashboard = array_merge(ROLES_STAFF, ['cliente']);

// Verifica si el rol del usuario tiene un dashboard configurado
if (!in_array($rolDashboard, $rolesConDashboard, true)) {
    cerrarSesion();
    iniciarSesionSegura();
    setFlash('warning', 'Tu rol no tiene un dashboard configurado. Contacta al administrador.');
    redirect('modules/auth/login.php');
}

// Ruta al archivo del dashboard correspondiente
$archivoDashboard = __DIR__ . '/dashboards/' . $rolDashboard . '.php';

// Verifica si el archivo del dashboard existe
if (!is_file($archivoDashboard)) {
    cerrarSesion();
    iniciarSesionSegura();
    setFlash('warning', 'El dashboard para tu rol no existe. Contacta al administrador.');
    redirect('modules/auth/login.php');
}

// Carga el archivo del dashboard
require $archivoDashboard;