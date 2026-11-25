<?php
// includes/session.php
// Inicio de sesión endurecido: cookie HttpOnly + SameSite, modo estricto
// y cierre automático por inactividad.

const SESION_INACTIVIDAD_SEG = 1800; // 30 minutos

function iniciarSesionSegura(): void
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }

    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();

    if (
        isset($_SESSION['ultimo_acceso'])
        && (time() - (int) $_SESSION['ultimo_acceso']) > SESION_INACTIVIDAD_SEG
    ) {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    $_SESSION['ultimo_acceso'] = time();
}
