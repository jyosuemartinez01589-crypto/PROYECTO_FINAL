<?php
// modules/usuarios.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/validacion.php';

requerirLogin('modules/auth/login.php');

if (rolActual() !== 'admin') {
    setFlash('warning', 'Solo el administrador puede registrar usuarios.');
    redirect('index.php?mod=dashboard');
}

$pdo = conectarSegunRol('admin');
$mensaje = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username   = trim((string) ($_POST['username'] ?? ''));
    $password   = (string) ($_POST['password'] ?? '');
    $idEmpleado = (int) ($_POST['id_empleado'] ?? 0);
    $idRol      = (int) ($_POST['id_rol'] ?? 0);

    $errorPassword = validarPassword($password);

    if (!csrfValido($_POST['csrf'] ?? null)) {
        $error = 'La sesión del formulario expiró. Intenta de nuevo.';
    } elseif ($username === '' || $idEmpleado <= 0 || $idRol <= 0) {
        $error = 'Completa todos los campos.';
    } elseif (!validarUsername($username)) {
        $error = 'El usuario debe tener de 3 a 50 caracteres: letras, números, punto, guion o guion bajo.';
    } elseif ($errorPassword !== null) {
        $error = $errorPassword;
    } else {
        try {
            // Aquí PHP genera el hash único automáticamente para este usuario
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare(
                'INSERT INTO usuarios (username, password_hash, id_empleado, id_rol, activo)
                 VALUES (:username, :hash, :id_empleado, :id_rol, 1)'
            );
            $stmt->execute([
                ':username'    => $username,
                ':hash'        => $passwordHash,
                ':id_empleado' => $idEmpleado,
                ':id_rol'      => $idRol,
            ]);

            $mensaje = "Usuario '$username' creado correctamente.";
        } catch (PDOException $e) {
            $error = 'No se pudo crear el usuario (verifica que el empleado o username no estén repetidos).';
        }
    }
}

// Empleados activos que aún no tienen cuenta en `usuarios`
$empleadosDisponibles = $pdo->query(
    'SELECT e.id_empleado, e.nombre, e.puesto
       FROM empleados e
       LEFT JOIN usuarios u ON u.id_empleado = e.id_empleado
      WHERE e.activo = 1 AND u.id_usuario IS NULL
      ORDER BY e.nombre'
)->fetchAll();

$roles = $pdo->query(
    'SELECT id_rol, nombre FROM roles WHERE activo = 1 ORDER BY nivel_acceso DESC'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Taquería — Nuevo Usuario</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-800 p-8">
    <div class="max-w-lg mx-auto bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-xl font-bold text-slate-900">Crear usuario del sistema</h1>
            <a href="index.php?mod=dashboard" class="text-sm text-amber-600 hover:underline">Volver</a>
        </div>

        <?php if ($mensaje): ?>
            <div class="mb-4 rounded-lg bg-emerald-50 border border-emerald-200 p-3 text-sm text-emerald-700"><?= e($mensaje) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="mb-4 rounded-lg bg-rose-50 border border-rose-200 p-3 text-sm text-rose-700"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" class="space-y-4">
            <?= csrfCampo() ?>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Empleado</label>
                <select name="id_empleado" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">Selecciona un empleado...</option>
                    <?php foreach ($empleadosDisponibles as $emp): ?>
                        <option value="<?= (int) $emp['id_empleado'] ?>">
                            <?= e($emp['nombre']) ?> (<?= e($emp['puesto']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Rol</label>
                <select name="id_rol" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">Selecciona un rol...</option>
                    <?php foreach ($roles as $rol): ?>
                        <option value="<?= (int) $rol['id_rol'] ?>"><?= e($rol['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Nombre de usuario (login)</label>
                <input type="text" name="username" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Contraseña</label>
                <input type="password" name="password" required minlength="8" maxlength="72" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>

            <button type="submit" class="w-full rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-sm font-medium py-2.5">
                Guardar usuario
            </button>
        </form>
    </div>
</body>
</html>