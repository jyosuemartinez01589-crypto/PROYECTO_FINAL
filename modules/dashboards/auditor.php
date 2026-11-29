<?php
// modules/dashboards/auditor.php — Panel de auditoría (perfil: auditor, solo lectura)

$resumen = [
    'ventas_hoy' => 0, 'ingreso_hoy' => 0, 'ventas_mes' => 0, 'ingreso_mes' => 0,
    'ordenes_activas' => 0, 'insumos_stock_bajo' => 0, 'ticket_mes' => 0,
];
$auditoria = $fallidos = $stockBajo = [];
$fin = null;

$verFinanzas  = puede('finanzas.ver');
$verAuditoria = puede('auditoria.ver');

$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');

if ($pdo instanceof PDO) {
    $resumen = array_merge($resumen, seguro(fn() => resumenDashboard($pdo), [], 'resumen operativo'));

    if ($verFinanzas) {
        $fin = seguro(
            fn() => llamarSP($pdo, 'CALL sp_reporte_ganancia_neta(:d, :h)', [':d' => date('Y-m-01'), ':h' => date('Y-m-d')])[0] ?? null,
            null,
            'resumen financiero del mes'
        );
    }

    if ($verAuditoria) {
        $auditoria = seguro(fn() => $pdo->query(
            'SELECT fecha_hora, usuario, tabla, accion
               FROM auditoria ORDER BY id_auditoria DESC LIMIT 15'
        )->fetchAll(), [], 'bitácora de auditoría');

        $fallidos = seguro(fn() => $pdo->query(
            'SELECT identificador, ip, fecha_hora
               FROM login_intentos WHERE exito = 0
              ORDER BY id_intento DESC LIMIT 10'
        )->fetchAll(), [], 'intentos de acceso fallidos');
    }

    $stockBajo = seguro(fn() => llamarSP($pdo, 'CALL sp_reporte_stock_bajo()'), [], 'stock bajo');
}

layoutInicio('Panel de auditoría', 'Acceso de solo lectura: puedes consultar, no modificar');
?>
<div class="mb-8 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <?php
    ui_tarjeta('Ingreso hoy', formatoMoneda($resumen['ingreso_hoy']), (int) $resumen['ventas_hoy'] . ' ventas', 'text-stone-900', '💵');
    ui_tarjeta('Ingreso del mes', formatoMoneda($resumen['ingreso_mes']), (int) $resumen['ventas_mes'] . ' ventas', 'text-emerald-700', '📅');
    ui_tarjeta('Ticket promedio (mes)', formatoMoneda($resumen['ticket_mes']), '', 'text-stone-900', '🧾');
    ui_tarjeta('Stock bajo', (string) (int) $resumen['insumos_stock_bajo'], 'Insumos bajo su mínimo', (int) $resumen['insumos_stock_bajo'] > 0 ? 'text-rose-600' : 'text-stone-900', '🥬');
    ?>
</div>

<?php if ($verFinanzas): ?>
    <div class="mb-8">
        <div class="mb-3 flex items-center justify-between">
            <h2 class="text-sm font-bold uppercase tracking-wider text-stone-500">Resumen financiero del mes</h2>
            <?php if (puedeAcceder('finanzas')): ?>
                <a href="index.php?mod=finanzas" class="text-xs font-semibold text-brand-700 hover:underline">Ver finanzas completas →</a>
            <?php endif; ?>
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <?php
            $gn = $fin !== null ? (float) $fin['ganancia_neta'] : 0.0;
            ui_tarjeta('Inversión en ingredientes', formatoMoneda($fin['inversion_ingredientes'] ?? 0), 'Compras recibidas', 'text-stone-900', '🥬');
            ui_tarjeta('Pago de empleados', formatoMoneda($fin['pago_empleados'] ?? 0), 'Nómina pagada', 'text-stone-900', '👥');
            ui_tarjeta('Gastos generales', formatoMoneda($fin['gastos_generales'] ?? 0), 'Renta, servicios, etc.', 'text-stone-900', '💸');
            ui_tarjeta('Ganancia neta', formatoMoneda($gn), 'Ingresos netos − egresos', $gn >= 0 ? 'text-emerald-700' : 'text-rose-600', $gn >= 0 ? '📈' : '📉');
            ?>
        </div>
    </div>
<?php endif; ?>

<div class="mb-8 grid grid-cols-1 gap-3 sm:grid-cols-3">
    <?php
    ui_acceso('finanzas', '💰', 'Finanzas', 'Inversión, nómina, gastos y ganancia neta');
    ui_acceso('ventas', '📈', 'Ventas', 'Historial de ventas cobradas');
    ui_acceso('auditoria', '🔎', 'Auditoría', 'Bitácora completa');
    ?>
</div>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
    <?php if ($verAuditoria): ?>
        <?php ui_seccion('Bitácora reciente', '', '<a href="index.php?mod=auditoria" class="text-xs font-semibold text-brand-700 hover:underline">Ver completa →</a>'); ?>
            <?php if ($auditoria === []): ?>
                <?php ui_vacio('Sin movimientos registrados.', '📋'); ?>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="tbl">
                        <thead><tr><th>Fecha</th><th>Usuario</th><th>Tabla</th><th>Acción</th></tr></thead>
                        <tbody>
                        <?php foreach ($auditoria as $a): ?>
                            <tr>
                                <td class="whitespace-nowrap text-xs"><?= e($a['fecha_hora']) ?></td>
                                <td class="max-w-[10rem] truncate"><?= e($a['usuario']) ?></td>
                                <td><?= e($a['tabla']) ?></td>
                                <td><?= e($a['accion']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php ui_seccion_fin(); ?>

        <?php ui_seccion('Accesos fallidos recientes'); ?>
            <?php if ($fallidos === []): ?>
                <?php ui_vacio('Sin intentos fallidos registrados.', '🔐'); ?>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="tbl">
                        <thead><tr><th>Fecha</th><th>Usuario / correo</th><th>IP</th></tr></thead>
                        <tbody>
                        <?php foreach ($fallidos as $f): ?>
                            <tr>
                                <td class="whitespace-nowrap text-xs"><?= e($f['fecha_hora']) ?></td>
                                <td class="max-w-[10rem] truncate"><?= e($f['identificador']) ?></td>
                                <td><?= e($f['ip']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php ui_seccion_fin(); ?>
    <?php endif; ?>

    <div class="lg:col-span-2">
        <?php ui_seccion('Insumos por debajo del mínimo'); ?>
            <?php if ($stockBajo === []): ?>
                <?php ui_vacio('Todo el inventario está por encima de su mínimo.', '✅'); ?>
            <?php else: ?>
                <table class="tbl">
                    <thead><tr><th>Insumo</th><th class="text-right">Stock</th><th class="text-right">Mínimo</th><th class="text-right">Faltante</th></tr></thead>
                    <tbody>
                    <?php foreach ($stockBajo as $s): ?>
                        <tr>
                            <td><?= e($s['insumo']) ?></td>
                            <td class="text-right font-semibold text-rose-600"><?= e((string) $s['stock']) ?> <?= e($s['unidad_medida']) ?></td>
                            <td class="text-right"><?= e((string) $s['stock_minimo']) ?></td>
                            <td class="text-right"><?= e((string) $s['faltante']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        <?php ui_seccion_fin(); ?>
    </div>
</div>
<?php layoutFin(); ?>
