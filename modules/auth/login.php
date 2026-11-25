<?php
// modules/auth/login.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';

if (estaLogueado()) {
    redirect('../../index.php');
}

$error = null;
$usernameIngresado = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usernameIngresado = (string) ($_POST['username'] ?? '');
    $passwordIngresado = (string) ($_POST['password'] ?? '');

    $resultado = intentarLogin($usernameIngresado, $passwordIngresado);

    if ($resultado['ok']) {
        setFlash('success', 'Bienvenido, ' . usuarioActual() . '.');
        redirect('../../index.php');
    }

    $error = $resultado['error'];
}

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Taquería — Iniciar sesión</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center px-4">
    <div class="w-full max-w-md bg-white rounded-2xl border border-slate-200 p-8 shadow-sm">
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-slate-900">Iniciar sesión</h1>
            <p class="text-sm text-slate-500 mt-1">Sistema operativo de Taquería</p>
        </div>

        <?php if ($flash): ?>
            <div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3.5 text-sm text-amber-800">
                <?= e($flash['mensaje']) ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== null): ?>
            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-sm text-rose-700">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="" class="space-y-4">
            <div>
                <label for="username" class="block text-sm font-medium text-slate-700 mb-1">
                    Usuario
                </label>
                <input
                    id="username"
                    name="username"
                    type="text"
                    required
                    autofocus
                    value="<?= e($usernameIngresado) ?>"
                    class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-amber-600 focus:outline-none"
                >
            </div>

            <div>
                <label for="password" class="block text-sm font-medium text-slate-700 mb-1">
                    Contraseña
                </label>
                <input
                    id="password"
                    name="password"
                    type="password"
                    required
                    class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-amber-600 focus:outline-none"
                >
            </div>

            <button
                type="submit"
                class="w-full rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-sm font-medium py-2.5 transition-colors"
            >
                Entrar
            </button>
        </form>
    </div>
</body>
</html>