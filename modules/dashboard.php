<?php
// modules/dashboard.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

requerirLogin('modules/auth/login.php');

$resumen = [
    'ventas_hoy'         => 0,
    'ingreso_hoy'        => 0.00,
    'ventas_mes'         => 0,
    'ingreso_mes'        => 0.00,
    'ordenes_activas'    => 0,
    'insumos_stock_bajo' => 0,
    'ticket_mes'         => 0.00,
];
$errorDb = null;

try {
    $pdo = conectarSegunRol(rolActual() ?: 'admin');

    if (usuarioActual() !== '') {
        $stmtApp = $pdo->prepare('SET @usuario_app = :u');
        $stmtApp->execute([':u' => usuarioActual()]);
    }

    $pdo->exec(
        'CALL sp_reporte_resumen_dashboard(@vh, @ih, @vm, @im, @oa, @sb, @tm)'
    );
    $fila = $pdo->query(
        'SELECT @vh AS ventas_hoy, @ih AS ingreso_hoy, @vm AS ventas_mes,
                @im AS ingreso_mes, @oa AS ordenes_activas,
                @sb AS insumos_stock_bajo, @tm AS ticket_mes'
    )->fetch(PDO::FETCH_ASSOC);

    if ($fila) {
        $resumen = array_merge($resumen, $fila);
    }
} catch (Throwable $e) {
    $errorDb = 'No se pudo cargar el resumen del dashboard: ' . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Taquería — Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-800">
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
            <div>
                <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Dashboard</h1>
                <p class="text-sm text-slate-500 mt-1">
                    Resumen operativo en tiempo real — Usuario: <span class="font-medium text-slate-700"><?= e(usuarioActual() ?: 'Invitado') ?></span>
                </p>
            </div>
            <div class="flex gap-2">
                <a href="index.php?mod=ventas" class="inline-flex items-center justify-center rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-sm font-medium px-4 py-2.5 shadow-sm transition-colors">
                    Ver Ventas
                </a>
                <a href="modules/auth/logout.php" class="inline-flex items-center justify-center rounded-lg bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 text-sm font-medium px-4 py-2.5 transition-colors">
                    Cerrar sesión
                </a>
            </div>
        </div>

        <?php $flash = getFlash(); ?>
        <?php if ($flash): ?>
            <div class="mb-6 rounded-xl border p-4 text-sm bg-amber-50 border-amber-200 text-amber-800">
                <?= e($flash['mensaje']) ?>
            </div>
        <?php endif; ?>

        <?php if ($errorDb !== null): ?>
            <div class="mb-6 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700">
                <?= e($errorDb) ?>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Ingreso Hoy</p>
                <p class="text-2xl font-bold text-slate-900 mt-2"><?= formatoMoneda($resumen['ingreso_hoy']) ?></p>
                <p class="text-xs text-slate-500 mt-1"><?= (int) $resumen['ventas_hoy'] ?> ventas cerradas hoy</p>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Ingreso del Mes</p>
                <p class="text-2xl font-bold text-emerald-700 mt-2"><?= formatoMoneda($resumen['ingreso_mes']) ?></p>
                <p class="text-xs text-slate-500 mt-1"><?= (int) $resumen['ventas_mes'] ?> ventas en el mes</p>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Órdenes Activas</p>
                <p class="text-2xl font-bold text-amber-600 mt-2"><?= (int) $resumen['ordenes_activas'] ?></p>
                <p class="text-xs text-slate-500 mt-1">Pendientes, preparando o listas</p>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Ticket Promedio (Mes)</p>
                <p class="text-2xl font-bold text-slate-900 mt-2"><?= formatoMoneda($resumen['ticket_mes']) ?></p>
                <p class="text-xs text-slate-500 mt-1">Stock bajo: <span class="font-semibold text-rose-600"><?= (int) $resumen['insumos_stock_bajo'] ?></span> insumos</p>
            </div>
        </div>
    </main>
</body>
</html>