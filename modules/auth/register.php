<?php
// modules/auth/register.php
// Registro de CLIENTES del portal en línea (tabla clientes).
// El personal (tabla usuarios) lo da de alta el administrador desde
// index.php?mod=usuarios, porque cada cuenta necesita empleado y rol.

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/csrf.php';
require_once __DIR__ . '/../../includes/validacion.php';

iniciarSesionSegura();

if (estaLogueado()) {
    redirect('../../index.php');
}

$errores = [];
$valores = ['nombre' => '', 'email' => '', 'telefono' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $valores['nombre']   = trim((string) ($_POST['nombre'] ?? ''));
    $valores['email']    = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
    $valores['telefono'] = preg_replace('/[\s\-()]/', '', (string) ($_POST['telefono'] ?? ''));
    $password            = (string) ($_POST['password'] ?? '');
    $password2           = (string) ($_POST['password2'] ?? '');

    if (!csrfValido($_POST['csrf'] ?? null)) {
        $errores[] = 'La sesión del formulario expiró. Intenta de nuevo.';
    }

    $largoNombre = mb_strlen($valores['nombre']);
    if ($largoNombre < 2 || $largoNombre > 120) {
        $errores[] = 'Escribe tu nombre (entre 2 y 120 caracteres).';
    }

    if (
        $valores['email'] === ''
        || mb_strlen($valores['email']) > 120
        || !filter_var($valores['email'], FILTER_VALIDATE_EMAIL)
        || !preg_match('/@.+\..+/', $valores['email'])
    ) {
        $errores[] = 'Escribe un correo válido.';
    }

    if ($valores['telefono'] !== '' && !validarTelefono($valores['telefono'])) {
        $errores[] = 'El teléfono debe tener entre 10 y 15 dígitos.';
    }

    $errorPassword = validarPassword($password);
    if ($errorPassword !== null) {
        $errores[] = $errorPassword;
    } elseif ($password !== $password2) {
        $errores[] = 'Las contraseñas no coinciden.';
    }

    if ($errores === []) {
        try {
            $pdo = conectarSegunRol('cliente'); // app_portal_cliente: solo INSERT en clientes

            $stmt = $pdo->prepare(
                'INSERT INTO clientes (nombre, telefono, email, password_hash)
                 VALUES (:nombre, :telefono, :email, :hash)'
            );
            $stmt->execute([
                ':nombre'   => $valores['nombre'],
                ':telefono' => $valores['telefono'] !== '' ? $valores['telefono'] : null,
                ':email'    => $valores['email'],
                ':hash'     => password_hash($password, PASSWORD_DEFAULT),
            ]);

            unset($_SESSION['csrf']);
            setFlash('success', 'Cuenta creada. Ya puedes iniciar sesión con tu correo.');
            redirect('login.php');
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                $errores[] = 'Ya existe una cuenta con ese correo o teléfono.';
            } else {
                error_log('[taqueria] registro: ' . $e->getMessage());
                $errores[] = 'No se pudo crear la cuenta. Intenta más tarde.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Taquería — Crear cuenta</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center px-4 py-8">
    <div class="w-full max-w-md bg-white rounded-2xl border border-slate-200 p-8 shadow-sm">
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-slate-900">Crear cuenta</h1>
            <p class="text-sm text-slate-500 mt-1">Portal de clientes de la Taquería</p>
        </div>

        <?php if ($errores !== []): ?>
            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-sm text-rose-700">
                <ul class="list-disc pl-5 space-y-1">
                    <?php foreach ($errores as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="" class="space-y-4" autocomplete="on">
            <?= csrfCampo() ?>

            <div>
                <label for="nombre" class="block text-sm font-medium text-slate-700 mb-1">Nombre</label>
                <input id="nombre" name="nombre" type="text" required maxlength="120" autocomplete="name"
                       value="<?= e($valores['nombre']) ?>"
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm focus:border-amber-600 focus:outline-none">
            </div>

            <div>
                <label for="email" class="block text-sm font-medium text-slate-700 mb-1">Correo</label>
                <input id="email" name="email" type="email" required maxlength="120" autocomplete="email"
                       value="<?= e($valores['email']) ?>"
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm focus:border-amber-600 focus:outline-none">
            </div>

            <div>
                <label for="telefono" class="block text-sm font-medium text-slate-700 mb-1">
                    Teléfono <span class="text-slate-400 font-normal">(opcional)</span>
                </label>
                <input id="telefono" name="telefono" type="tel" maxlength="20" autocomplete="tel"
                       value="<?= e($valores['telefono']) ?>"
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm focus:border-amber-600 focus:outline-none">
            </div>

            <div>
                <label for="password" class="block text-sm font-medium text-slate-700 mb-1">Contraseña</label>
                <input id="password" name="password" type="password" required minlength="8" maxlength="72"
                       autocomplete="new-password"
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm focus:border-amber-600 focus:outline-none">
                <p class="text-xs text-slate-400 mt-1">Mínimo 8 caracteres, con al menos una letra y un número.</p>
            </div>

            <div>
                <label for="password2" class="block text-sm font-medium text-slate-700 mb-1">Repite la contraseña</label>
                <input id="password2" name="password2" type="password" required minlength="8" maxlength="72"
                       autocomplete="new-password"
                       class="w-full rounded-lg border border-slate-300 px-3.5 py-2 text-sm focus:border-amber-600 focus:outline-none">
            </div>

            <button type="submit"
                    class="w-full rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-sm font-medium py-2.5 transition-colors">
                Crear cuenta
            </button>
        </form>

        <p class="text-sm text-slate-500 mt-6 text-center">
            ¿Ya tienes cuenta?
            <a href="login.php" class="text-amber-700 font-medium hover:underline">Inicia sesión</a>
        </p>
    </div>
</body>
</html>
