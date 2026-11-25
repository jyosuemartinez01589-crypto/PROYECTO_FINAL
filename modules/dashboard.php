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

$rolDashboard = rolActual();
$archivoDashboard = __DIR__ . '/dashboards/' . $rolDashboard . '.php';

if (
    !in_array($rolDashboard, array_merge(ROLES_STAFF, ['cliente']), true)
    || !is_file($archivoDashboard)
) {
    cerrarSesion();
    iniciarSesionSegura();
    setFlash('warning', 'Tu rol no tiene un dashboard configurado. Contacta al administrador.');
    redirect('modules/auth/login.php');
}

require $archivoDashboard;
