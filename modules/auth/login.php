<?php
// modules/auth/login.php

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/csrf.php';

iniciarSesionSegura();

if (estaLogueado()) {
    redirect('../../index.php');
}

$error = null;
$identificadorIngresado = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identificadorIngresado = (string) ($_POST['username'] ?? '');
    $passwordIngresado      = (string) ($_POST['password'] ?? '');

    if (!csrfValido($_POST['csrf'] ?? null)) {
        $error = 'La sesión del formulario expiró. Intenta de nuevo.';
    } else {
        try {
            $resultado = intentarLogin($identificadorIngresado, $passwordIngresado);

            if ($resultado['ok']) {
                setFlash('success', 'Bienvenido, ' . usuarioActual() . '.');
                redirect('../../index.php');
            }

            $error = $resultado['error'];
        } catch (Throwable $e) {
            error_log('[taqueria] login: ' . $e->getMessage());
            $error = 'No se pudo iniciar sesión por un problema del sistema. Intenta más tarde.';
        }
    }
}

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Taquería — Iniciar sesión</title>
    <link rel="stylesheet" href="../../assets/css/login.css">
</head>
<body class="login-page">
    <div class="login-layout">
        <aside class="login-visual" aria-label="Imagen de bienvenida">
            <div class="image-container">
                <img
                    src="../../assets/images/login-image.jpg"
                    alt="Taquería"
                    class="login-img"
                    onerror="this.closest('.image-container').style.display='none';"
                >
            </div>
            <div class="login-visual-texto">
                <span class="login-eyebrow">Panel interno</span>
                <h2>Taquería</h2>
                <p>Sistema operativo para gestión de órdenes, personal y clientes.</p>
                <ul class="login-pills" aria-label="Módulos del sistema">
                    <li>Órdenes</li>
                    <li>Personal</li>
                    <li>Clientes</li>
                </ul>
            </div>
        </aside>

        <main class="login-panel">
            <div class="login-container">
                <div class="login-header">
                    <div class="login-marca" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/>
                            <path d="M7 2v20"/>
                            <path d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"/>
                        </svg>
                    </div>
                    <h1>Iniciar sesión</h1>
                    <p>Sistema operativo de Taquería</p>
                </div>

                <?php if ($flash): ?>
                    <div class="alerta <?= $flash['tipo'] === 'success' ? 'alerta-exito' : 'alerta-aviso' ?>" role="status">
                        <?= e($flash['mensaje']) ?>
                    </div>
                <?php endif; ?>

                <?php if ($error !== null): ?>
                    <div class="alerta alerta-error" role="alert">
                        <?= e($error) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" class="login-form" autocomplete="on">
                    <?= csrfCampo() ?>

                    <div class="campo-grupo">
                        <label for="username">Usuario o correo</label>
                        <div class="input-wrap">
                            <svg class="input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/>
                                <circle cx="12" cy="7" r="4"/>
                            </svg>
                            <input
                                id="username"
                                name="username"
                                type="text"
                                required
                                autofocus
                                maxlength="120"
                                autocomplete="username"
                                value="<?= e($identificadorIngresado) ?>"
                            >
                        </div>
                        <p class="campo-ayuda">Personal: tu usuario. Clientes: tu correo.</p>
                    </div>

                    <div class="campo-grupo">
                        <label for="password">Contraseña</label>
                        <div class="input-wrap input-wrap-pass">
                            <svg class="input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect width="18" height="11" x="3" y="11" rx="2" ry="2"/>
                                <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                            </svg>
                            <input
                                id="password"
                                name="password"
                                type="password"
                                required
                                autocomplete="current-password"
                            >
                            <button
                                type="button"
                                class="toggle-pass"
                                id="togglePass"
                                aria-label="Mostrar contraseña"
                                aria-pressed="false"
                            >
                                <svg class="ojo-abierto" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/>
                                    <circle cx="12" cy="12" r="3"/>
                                </svg>
                                <svg class="ojo-cerrado" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M9.9 4.24A9.1 9.1 0 0 1 12 4c6.5 0 10 8 10 8a13.2 13.2 0 0 1-1.67 2.68"/>
                                    <path d="M6.61 6.61A13.5 13.5 0 0 0 2 12s3.5 8 10 8a9.7 9.7 0 0 0 5.39-1.61"/>
                                    <line x1="2" x2="22" y1="2" y2="22"/>
                                    <path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/>
                                </svg>
                            </button>
                        </div>
                        <p class="campo-aviso" id="capsAviso" hidden>Bloq Mayús está activado.</p>
                    </div>

                    <button type="submit" class="btn-entrar" id="btnEntrar">
                        <span class="btn-texto">Entrar</span>
                        <svg class="btn-flecha" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M5 12h14"/>
                            <path d="m12 5 7 7-7 7"/>
                        </svg>
                        <span class="btn-spinner" aria-hidden="true"></span>
                    </button>
                </form>

                <p class="login-footer">
                    ¿Eres cliente y no tienes cuenta?
                    <a href="register.php">Regístrate</a>
                </p>
            </div>
        </main>
    </div>

    <script>
    (function () {
        var form   = document.querySelector('.login-form');
        var pass   = document.getElementById('password');
        var toggle = document.getElementById('togglePass');
        var caps   = document.getElementById('capsAviso');
        var btn    = document.getElementById('btnEntrar');

        if (!form || !pass || !toggle || !btn) { return; }

        // Mostrar / ocultar contraseña
        toggle.addEventListener('click', function () {
            var visible = pass.type === 'text';
            pass.type = visible ? 'password' : 'text';
            toggle.classList.toggle('visible', !visible);
            toggle.setAttribute('aria-pressed', String(!visible));
            toggle.setAttribute('aria-label', visible ? 'Mostrar contraseña' : 'Ocultar contraseña');
            pass.focus();
        });

        // Aviso de Bloq Mayús
        function revisarCaps(e) {
            if (caps && typeof e.getModifierState === 'function') {
                caps.hidden = !e.getModifierState('CapsLock');
            }
        }
        pass.addEventListener('keydown', revisarCaps);
        pass.addEventListener('keyup', revisarCaps);
        pass.addEventListener('blur', function () { if (caps) { caps.hidden = true; } });

        // Estado de carga al enviar (evita doble clic)
        form.addEventListener('submit', function () {
            btn.classList.add('cargando');
            btn.setAttribute('aria-busy', 'true');
            btn.disabled = true;
        });

        // Si el navegador restaura la página con "Atrás", reactivar el botón
        window.addEventListener('pageshow', function (e) {
            if (e.persisted) {
                btn.disabled = false;
                btn.classList.remove('cargando');
                btn.removeAttribute('aria-busy');
            }
        });
    })();
    </script>
</body>
</html>