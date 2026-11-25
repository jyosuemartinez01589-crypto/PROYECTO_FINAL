<?php
// modules/auth/login.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/auth.php';

if (estaLogueado()) {
    redirect('../../index.php');
}

$error = null;
$usernameInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Ingresa tu usuario y contraseña.';
        $usernameInput = $username;
    } elseif (validarCredenciales($username, $password)) {
        setFlash('success', 'Bienvenido, ' . ($_SESSION['nombre'] ?: $_SESSION['username']) . '.');
        redirect('../../index.php');
    } else {
        $error = 'Credenciales incorrectas.';
        $usernameInput = $username;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar sesión — Taquería</title>
    <link rel="stylesheet" href="../../assets/css/styles.css">
</head>
<body>
    <main class="login-container">
        <h1>Iniciar sesión</h1>

        <?php $flash = getFlash(); ?>
        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['tipo']) ?>">
                <?= e($flash['mensaje']) ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== null): ?>
            <div class="alert alert-error">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="form-group">
                <label for="username">Usuario</label>
                <input
                    id="username"
                    name="username"
                    type="text"
                    required
                    autofocus
                    value="<?= e($usernameInput) ?>"
                >
            </div>

            <div class="form-group">
                <label for="password">Contraseña</label>
                <input
                    id="password"
                    name="password"
                    type="password"
                    required
                >
            </div>

            <button type="submit">Iniciar sesión</button>
        </form>
    </main>
</body>
</html>