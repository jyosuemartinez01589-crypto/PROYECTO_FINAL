<?php
// modules/empleados.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';

requerirLogin('modules/auth/login.php');

if (!puede('usuarios.gestionar')) {
    setFlash('warning', 'No tienes permiso para gestionar empleados.');
    redirect('index.php?mod=dashboard');
}

$pdo = conectarSegunRol('admin');
$mensaje = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre      = trim((string) ($_POST['nombre'] ?? ''));
    $telefono    = trim((string) ($_POST['telefono'] ?? ''));
    $puesto      = trim((string) ($_POST['puesto'] ?? ''));
    $horaEntrada = trim((string) ($_POST['hora_entrada'] ?? ''));
    $horaSalida  = trim((string) ($_POST['hora_salida'] ?? ''));
    $salarioRaw  = trim((string) ($_POST['salario'] ?? ''));
    $activo      = isset($_POST['activo']) ? 1 : 0;

    $salario = null;
    if ($salarioRaw !== '') {
        if (!is_numeric($salarioRaw) || (float) $salarioRaw < 0) {
            $error = 'El salario debe ser un número mayor o igual a 0.';
        } else {
            $salario = number_format((float) $salarioRaw, 2, '.', '');
        }
    }

    if (!csrfValido($_POST['csrf'] ?? null)) {
        $error = 'La sesión del formulario expiró. Intenta de nuevo.';
    } elseif ($error === null && ($nombre === '' || $puesto === '')) {
        $error = 'Completa al menos el nombre y el puesto.';
    } elseif ($error === null) {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO empleados (nombre, telefono, puesto, hora_entrada, hora_salida, salario, activo)
                 VALUES (:nombre, :telefono, :puesto, :hora_entrada, :hora_salida, :salario, :activo)'
            );
            $stmt->execute([
                ':nombre'       => $nombre,
                ':telefono'     => $telefono !== '' ? $telefono : null,
                ':puesto'       => $puesto,
                ':hora_entrada' => $horaEntrada !== '' ? $horaEntrada : null,
                ':hora_salida'  => $horaSalida !== '' ? $horaSalida : null,
                ':salario'      => $salario,
                ':activo'       => $activo,
            ]);

            $mensaje = "Empleado '$nombre' registrado correctamente.";
        } catch (PDOException $e) {
            error_log('[taqueria] empleados insert: ' . $e->getMessage());
            $error = 'No se pudo guardar el empleado. Revisa los datos ingresados.';
        }
    }
}

$empleados = $pdo->query(
    'SELECT id_empleado, nombre, telefono, puesto, hora_entrada, hora_salida, salario, activo
       FROM empleados
      ORDER BY id_empleado DESC'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Taquería — Empleados</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-800 p-8">
    <div class="max-w-4xl mx-auto space-y-6">
        <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-xl font-bold text-slate-900">Registrar empleado</h1>
                <a href="index.php?mod=dashboard" class="text-sm text-amber-600 hover:underline">Volver al dashboard</a>
            </div>

            <?php if ($mensaje): ?>
                <div class="mb-4 rounded-lg bg-emerald-50 border border-emerald-200 p-3 text-sm text-emerald-700"><?= e($mensaje) ?></div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="mb-4 rounded-lg bg-rose-50 border border-rose-200 p-3 text-sm text-rose-700"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <?= csrfCampo() ?>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Nombre completo *</label>
                    <input type="text" name="nombre" maxlength="120" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Puesto *</label>
                    <input type="text" name="puesto" maxlength="80" placeholder="Ej. Mesero, Cajero, Cocinero" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Teléfono</label>
                    <input type="text" name="telefono" maxlength="20" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Salario</label>
                    <input type="number" step="0.01" min="0" name="salario" placeholder="0.00" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Hora de entrada</label>
                    <input type="time" name="hora_entrada" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Hora de salida</label>
                    <input type="time" name="hora_salida" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                </div>

                <div class="md:col-span-2 flex items-center gap-2">
                    <input id="activo" type="checkbox" name="activo" value="1" checked class="rounded border-slate-300">
                    <label for="activo" class="text-sm text-slate-700">Empleado activo</label>
                </div>

                <div class="md:col-span-2">
                    <button type="submit" class="w-full rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-sm font-medium py-2.5">
                        Guardar empleado
                    </button>
                </div>
            </form>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm overflow-x-auto">
            <h2 class="text-lg font-semibold text-slate-900 mb-3">Empleados registrados</h2>
            <table class="w-full text-sm text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-600">
                        <th class="py-2 pr-3">Nombre</th>
                        <th class="py-2 pr-3">Puesto</th>
                        <th class="py-2 pr-3">Teléfono</th>
                        <th class="py-2 pr-3">Horario</th>
                        <th class="py-2 pr-3">Salario</th>
                        <th class="py-2">Estado</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($empleados as $emp): ?>
                        <tr class="border-b border-slate-100">
                            <td class="py-2 pr-3 font-medium text-slate-900"><?= e($emp['nombre']) ?></td>
                            <td class="py-2 pr-3"><?= e((string) ($emp['puesto'] ?? '')) ?></td>
                            <td class="py-2 pr-3"><?= e((string) ($emp['telefono'] ?? '—')) ?></td>
                            <td class="py-2 pr-3">
                                <?= e((string) ($emp['hora_entrada'] ?? '—')) ?> - <?= e((string) ($emp['hora_salida'] ?? '—')) ?>
                            </td>
                            <td class="py-2 pr-3"><?= $emp['salario'] !== null ? '$' . e((string) $emp['salario']) : '—' ?></td>
                            <td class="py-2"><?= (int) $emp['activo'] === 1 ? 'Activo' : 'Inactivo' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>