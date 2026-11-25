<?php
// modules/dashboards/auditor.php — Panel de auditoría (rol: auditor, solo lectura)

$resumen = [
    'ventas_hoy' => 0, 'ingreso_hoy' => 0, 'ventas_mes' => 0, 'ingreso_mes' => 0,
    'ordenes_activas' => 0, 'insumos_stock_bajo' => 0, 'ticket_mes' => 0,
];
$auditoria = $fallidos = $stockBajo = [];

$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');

if ($pdo instanceof PDO) {
    $resumen = array_merge($resumen, seguro(fn() => resumenDashboard($pdo), [], 'resumen operativo'));

    $auditoria = seguro(fn() => $pdo->query(
        'SELECT fecha_hora, usuario, tabla, accion
           FROM auditoria ORDER BY id_auditoria DESC LIMIT 15'
    )->fetchAll(), [], 'bitácora de auditoría');

    $fallidos = seguro(fn() => $pdo->query(
        'SELECT identificador, ip, fecha_hora
           FROM login_intentos WHERE exito = 0
          ORDER BY id_intento DESC LIMIT 10'
    )->fetchAll(), [], 'intentos de acceso fallidos');

    $stockBajo = seguro(fn() => llamarSP($pdo, 'CALL sp_reporte_stock_bajo()'), [], 'stock bajo');
}

layoutInicio('Dashboard de auditoría', 'Acceso de solo lectura: no puedes modificar información');
?>
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
    <?php
    ui_tarjeta('Ingreso hoy', formatoMoneda($resumen['ingreso_hoy']), (int) $resumen['ventas_hoy'] . ' ventas');
    ui_tarjeta('Ingreso del mes', formatoMoneda($resumen['ingreso_mes']), (int) $resumen['ventas_mes'] . ' ventas', 'text-emerald-700');
    ui_tarjeta('Ticket promedio (mes)', formatoMoneda($resumen['ticket_mes']));
    ui_tarjeta('Stock bajo', (string) (int) $resumen['insumos_stock_bajo'], 'Insumos bajo su mínimo', (int) $resumen['insumos_stock_bajo'] > 0 ? 'text-rose-600' : 'text-slate-900');
    ?>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-semibold text-slate-900">Bitácora reciente</h2>
            <a href="index.php?mod=auditoria" class="text-sm text-amber-700 hover:underline">Ver completa</a>
        </div>
        <?php if ($auditoria === []): ?>
            <p class="text-sm text-slate-500">Sin movimientos registrados.</p>
        <?php else: ?>
            <table class="w-full text-sm">
                <thead><tr class="text-left text-slate-500 border-b"><th class="py-1.5">Fecha</th><th>Usuario</th><th>Tabla</th><th>Acción</th></tr></thead>
                <tbody>
                <?php foreach ($auditoria as $a): ?>
                    <tr class="border-b border-slate-100">
                        <td class="py-1.5 whitespace-nowrap text-xs"><?= e($a['fecha_hora']) ?></td>
                        <td class="truncate max-w-[10rem]"><?= e($a['usuario']) ?></td>
                        <td><?= e($a['tabla']) ?></td>
                        <td><?= e($a['accion']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <h2 class="font-semibold text-slate-900 mb-3">Accesos fallidos recientes</h2>
        <?php if ($fallidos === []): ?>
            <p class="text-sm text-slate-500">Sin intentos fallidos registrados.</p>
        <?php else: ?>
            <table class="w-full text-sm">
                <thead><tr class="text-left text-slate-500 border-b"><th class="py-1.5">Fecha</th><th>Usuario / correo</th><th>IP</th></tr></thead>
                <tbody>
                <?php foreach ($fallidos as $f): ?>
                    <tr class="border-b border-slate-100">
                        <td class="py-1.5 whitespace-nowrap text-xs"><?= e($f['fecha_hora']) ?></td>
                        <td class="truncate max-w-[10rem]"><?= e($f['identificador']) ?></td>
                        <td><?= e($f['ip']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm lg:col-span-2">
        <h2 class="font-semibold text-slate-900 mb-3">Insumos por debajo del mínimo</h2>
        <?php if ($stockBajo === []): ?>
            <p class="text-sm text-slate-500">Todo el inventario está por encima de su mínimo.</p>
        <?php else: ?>
            <table class="w-full text-sm">
                <thead><tr class="text-left text-slate-500 border-b"><th class="py-1.5">Insumo</th><th class="text-right">Stock</th><th class="text-right">Mínimo</th><th class="text-right">Faltante</th></tr></thead>
                <tbody>
                <?php foreach ($stockBajo as $s): ?>
                    <tr class="border-b border-slate-100">
                        <td class="py-1.5"><?= e($s['insumo']) ?></td>
                        <td class="text-right text-rose-600"><?= e((string) $s['stock']) ?> <?= e($s['unidad_medida']) ?></td>
                        <td class="text-right"><?= e((string) $s['stock_minimo']) ?></td>
                        <td class="text-right"><?= e((string) $s['faltante']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>
<?php layoutFin();
