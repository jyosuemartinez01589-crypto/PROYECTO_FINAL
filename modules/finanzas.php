<?php
// modules/finanzas.php — Finanzas (auditor y admin, solo lectura)
// Inversión en ingredientes, pago de empleados, gastos generales y ganancia
// neta del periodo. Todo sale de procedimientos almacenados (CALL).

require_once __DIR__ . '/../includes/layout.php';

requerirActividad('finanzas.ver');

[$desde, $hasta] = ui_rango_fechas();

$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');

$res = [
    'ventas_brutas' => 0, 'devoluciones' => 0, 'ingresos_netos' => 0, 'inversion_ingredientes' => 0,
    'pago_empleados' => 0, 'gastos_generales' => 0, 'egresos_totales' => 0, 'ganancia_neta' => 0, 'margen_pct' => null,
];
$inversion = $nomina = $gastosCat = $gastosDet = [];

if ($pdo instanceof PDO) {
    $params = [':d' => $desde, ':h' => $hasta];

    $res = array_merge($res, seguro(
        fn() => llamarSP($pdo, 'CALL sp_reporte_ganancia_neta(:d, :h)', $params)[0] ?? [],
        [],
        'ganancia neta'
    ));
    $inversion  = seguro(fn() => llamarSP($pdo, 'CALL sp_reporte_inversion_ingredientes(:d, :h)', $params), [], 'inversión en ingredientes');
    $nomina     = seguro(fn() => llamarSP($pdo, 'CALL sp_reporte_pago_empleados(:d, :h)', $params), [], 'pago de empleados');
    $gastosCat  = seguro(fn() => llamarSP($pdo, 'CALL sp_reporte_gastos_generales(:d, :h)', $params), [], 'gastos generales');

    $gastosDet = seguro(function () use ($pdo, $desde, $hasta) {
        $st = $pdo->prepare(
            'SELECT g.fecha, g.concepto, g.categoria, g.monto, g.observaciones, e.nombre AS registro
               FROM gastos g
               LEFT JOIN empleados e ON e.id_empleado = g.id_empleado
              WHERE g.fecha BETWEEN :d AND :h
              ORDER BY g.fecha DESC, g.id_gasto DESC
              LIMIT 100'
        );
        $st->execute([':d' => $desde, ':h' => $hasta]);

        return $st->fetchAll();
    }, [], 'detalle de gastos');
}

$ganancia = (float) $res['ganancia_neta'];
$margen = $res['margen_pct'];

/** Barra de porcentaje (CSS puro). */
function fin_barra(float $pct, string $color = 'bg-brand-500'): string
{
    $pct = max(0.0, min(100.0, $pct));

    return '<div class="h-2 w-full rounded-full bg-stone-100"><div class="h-2 rounded-full ' . $color
        . '" style="width: ' . number_format($pct, 2, '.', '') . '%"></div></div>';
}

$totInv = array_sum(array_map(static fn($r) => (float) $r['inversion'], $inversion));
$totNom = array_sum(array_map(static fn($r) => (float) $r['total_pagado'], $nomina));

layoutInicio(
    'Finanzas',
    'Del ' . date('d/m/Y', strtotime($desde)) . ' al ' . date('d/m/Y', strtotime($hasta)),
    ui_filtro_fechas('finanzas', $desde, $hasta)
);
?>
<div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <?php
    ui_tarjeta('Inversión en ingredientes', formatoMoneda($res['inversion_ingredientes']), 'Compras recibidas', 'text-stone-900', '🥬');
    ui_tarjeta('Pago de empleados', formatoMoneda($res['pago_empleados']), 'Nómina pagada', 'text-stone-900', '👥');
    ui_tarjeta('Gastos generales', formatoMoneda($res['gastos_generales']), 'Renta, servicios, etc.', 'text-stone-900', '💸');
    ui_tarjeta(
        'Ganancia neta',
        formatoMoneda($ganancia),
        $margen !== null ? 'Margen ' . number_format((float) $margen, 2) . ' % sobre ingresos netos' : 'Sin ingresos en el periodo',
        $ganancia >= 0 ? 'text-emerald-700' : 'text-rose-600',
        $ganancia >= 0 ? '📈' : '📉'
    );
    ?>
</div>

<div class="mb-8 grid gap-4 sm:grid-cols-3">
    <?php
    ui_tarjeta('Ventas brutas', formatoMoneda($res['ventas_brutas']), 'Pedidos cobrados', 'text-stone-900', '🧾');
    ui_tarjeta('Devoluciones', formatoMoneda($res['devoluciones']), 'Reembolsos al cliente', (float) $res['devoluciones'] > 0 ? 'text-rose-600' : 'text-stone-900', '↩️');
    ui_tarjeta('Ingresos netos', formatoMoneda($res['ingresos_netos']), 'Ventas − devoluciones', 'text-emerald-700', '💰');
    ?>
</div>

<p class="mb-6 rounded-2xl border border-stone-200 bg-white p-4 text-sm text-stone-600">
    <strong>Ganancia neta</strong> = ventas − devoluciones − (inversión en ingredientes + pago de empleados + gastos generales).
    En el periodo: <?= e(formatoMoneda($res['ingresos_netos'])) ?> − <?= e(formatoMoneda($res['egresos_totales'])) ?>
    = <strong class="<?= $ganancia >= 0 ? 'text-emerald-700' : 'text-rose-600' ?>"><?= e(formatoMoneda($ganancia)) ?></strong>.
</p>

<div class="mb-6 grid gap-6 xl:grid-cols-2">
    <?php ui_seccion('Inversión en ingredientes', 'Por insumo, solo compras recibidas'); ?>
        <?php if ($inversion === []): ?>
            <?php ui_vacio('No hay compras recibidas en este periodo.', '🥬'); ?>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="tbl">
                    <thead><tr><th>Insumo</th><th class="text-right">Comprado</th><th class="text-right">Costo prom.</th><th class="text-right">Inversión</th><th class="w-28"></th></tr></thead>
                    <tbody>
                    <?php foreach ($inversion as $r): ?>
                        <tr>
                            <td class="font-medium"><?= e($r['insumo']) ?></td>
                            <td class="text-right"><?= e(rtrim(rtrim(number_format((float) $r['cantidad_comprada'], 3, '.', ''), '0'), '.')) ?> <?= e($r['unidad_medida']) ?></td>
                            <td class="text-right"><?= e(formatoMoneda($r['costo_promedio'] ?? 0)) ?></td>
                            <td class="text-right font-semibold"><?= e(formatoMoneda($r['inversion'])) ?></td>
                            <td><?= fin_barra($totInv > 0 ? (float) $r['inversion'] / $totInv * 100 : 0) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php ui_seccion_fin(); ?>

    <?php ui_seccion('Pago de empleados', 'Nómina pagada por empleado'); ?>
        <?php if ($nomina === []): ?>
            <?php ui_vacio('No hay pagos de nómina en este periodo.', '👥'); ?>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="tbl">
                    <thead><tr><th>Empleado</th><th>Puesto</th><th class="text-right">Pagos</th><th class="text-right">Total pagado</th><th class="w-28"></th></tr></thead>
                    <tbody>
                    <?php foreach ($nomina as $r): ?>
                        <tr>
                            <td class="font-medium"><?= e($r['nombre']) ?></td>
                            <td class="text-stone-600"><?= e((string) ($r['puesto'] ?? '—')) ?></td>
                            <td class="text-right"><?= (int) $r['num_pagos'] ?></td>
                            <td class="text-right font-semibold"><?= e(formatoMoneda($r['total_pagado'])) ?></td>
                            <td><?= fin_barra($totNom > 0 ? (float) $r['total_pagado'] / $totNom * 100 : 0, 'bg-sky-500') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php ui_seccion_fin(); ?>
</div>

<div class="grid gap-6 xl:grid-cols-2">
    <?php ui_seccion('Gastos generales por categoría', 'Solo categorías con gasto (GROUP BY + HAVING)'); ?>
        <?php if ($gastosCat === []): ?>
            <?php ui_vacio('No hay gastos en este periodo.', '💸'); ?>
        <?php else: ?>
            <ul class="divide-y divide-stone-100">
                <?php foreach ($gastosCat as $r): ?>
                    <li class="px-5 py-3">
                        <div class="mb-1 flex items-center justify-between text-sm">
                            <span class="font-medium"><?= e(ucfirst($r['categoria'])) ?> <span class="text-xs text-stone-400">(<?= (int) $r['num_gastos'] ?>)</span></span>
                            <span class="font-semibold"><?= e(formatoMoneda($r['total'])) ?> <span class="text-xs font-normal text-stone-500"><?= e(number_format((float) $r['porcentaje'], 1)) ?> %</span></span>
                        </div>
                        <?= fin_barra((float) $r['porcentaje'], 'bg-amber-500') ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    <?php ui_seccion_fin(); ?>

    <?php ui_seccion('Detalle de gastos', 'Los 100 más recientes del periodo'); ?>
        <?php if ($gastosDet === []): ?>
            <?php ui_vacio('No hay gastos en este periodo.', '🧾'); ?>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="tbl">
                    <thead><tr><th>Fecha</th><th>Concepto</th><th>Categoría</th><th class="text-right">Monto</th></tr></thead>
                    <tbody>
                    <?php foreach ($gastosDet as $g): ?>
                        <tr>
                            <td class="whitespace-nowrap text-xs"><?= e(date('d/m/Y', strtotime((string) $g['fecha']))) ?></td>
                            <td><?= e($g['concepto']) ?>
                                <?php if (!empty($g['observaciones'])): ?><span class="block text-xs text-stone-500"><?= e($g['observaciones']) ?></span><?php endif; ?>
                            </td>
                            <td><?= e(ucfirst($g['categoria'])) ?></td>
                            <td class="text-right font-semibold"><?= e(formatoMoneda($g['monto'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php ui_seccion_fin(); ?>
</div>
<?php layoutFin(); ?>
