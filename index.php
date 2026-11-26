<?php
// modules/auth/login_gris.php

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
    <link rel="stylesheet" href="../../assets/css/login-gris.css">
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
                <h2>Taquería</h2>
                <p>Sistema operativo para gestión de órdenes, personal y clientes.</p>
            </div>
        </aside>

        <main class="login-panel">
            <div class="login-container">
                <div class="login-header">
                    <h1>Iniciar sesión</h1>
                    <p>Sistema operativo de Taquería</p>
                </div>

                <?php if ($flash): ?>
                    <div class="alerta <?= $flash['tipo'] === 'success' ? 'alerta-exito' : 'alerta-aviso' ?>">
                        <?= e($flash['mensaje']) ?>
                    </div>
                <?php endif; ?>

                <?php if ($error !== null): ?>
                    <div class="alerta alerta-error">
                        <?= e($error) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" class="login-form" autocomplete="on">
                    <?= csrfCampo() ?>

                    <div class="campo-grupo">
                        <label for="username">Usuario o correo</label>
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
                        <p class="campo-ayuda">Personal: tu usuario. Clientes: tu correo.</p>
                    </div>

                    <div class="campo-grupo">
                        <label for="password">Contraseña</label>
                        <input
                            id="password"
                            name="password"
                            type="password"
                            required
                            autocomplete="current-password"
                        >
                    </div>

                    <button type="submit" class="btn-entrar">
                        Entrar
                    </button>
                </form>

                <p class="login-footer">
                    ¿Eres cliente y no tienes cuenta?
                    <a href="register.php">Regístrate</a>
                </p>
            </div>
        </main>
    </div>
</body>
</html>