<?php
// modules/dashboards/cajero.php — Panel de caja (rol: cajero)

$idEmpleado = (int) ($_SESSION['id_empleado'] ?? 0);
$misVentas = ['c' => 0, 't' => 0];
$pagosHoy = $porCobrar = [];
$corte = null;

$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');

if ($pdo instanceof PDO) {
    $misVentas = seguro(function () use ($pdo, $idEmpleado) {
        $st = $pdo->prepare(
            'SELECT COUNT(*) AS c, COALESCE(SUM(total), 0) AS t
               FROM ventas
              WHERE id_empleado = :e
                AND fecha_hora >= CURDATE()
                AND fecha_hora <  CURDATE() + INTERVAL 1 DAY'
        );
        $st->execute([':e' => $idEmpleado]);

        return $st->fetch() ?: ['c' => 0, 't' => 0];
    }, $misVentas, 'mis ventas de hoy');

    $pagosHoy = seguro(fn() => $pdo->query(
        'SELECT metodo_pago, COUNT(*) AS n, COALESCE(SUM(monto), 0) AS total
           FROM pagos
          WHERE fecha_hora >= CURDATE() AND fecha_hora < CURDATE() + INTERVAL 1 DAY
          GROUP BY metodo_pago'
    )->fetchAll(), [], 'pagos de hoy');

    $corte = seguro(function () use ($pdo, $idEmpleado) {
        $st = $pdo->prepare(
            'SELECT id_corte_caja, fecha_apertura, fondo_inicial
               FROM cortes_caja
              WHERE id_empleado = :e AND fecha_cierre IS NULL
              ORDER BY fecha_apertura DESC LIMIT 1'
        );
        $st->execute([':e' => $idEmpleado]);

        return $st->fetch() ?: null;
    }, null, 'corte de caja');

    $porCobrar = seguro(fn() => $pdo->query(
        "SELECT o.folio, o.tipo_orden, o.estado, o.total,
                COALESCE(p.pagado, 0) AS pagado,
                (o.total - COALESCE(p.pagado, 0)) AS saldo
           FROM ordenes o
           LEFT JOIN (SELECT id_orden, SUM(monto) AS pagado FROM pagos GROUP BY id_orden) p
                  ON p.id_orden = o.id_orden
          WHERE o.estado IN ('listo', 'entregado')
            AND o.total > COALESCE(p.pagado, 0)
          ORDER BY o.fecha_hora
          LIMIT 20"
    )->fetchAll(), [], 'órdenes por cobrar');
}

$totalPagosHoy = array_sum(array_map(fn($p) => (float) $p['total'], $pagosHoy));

layoutInicio('Dashboard de caja', 'Cobros, ventas y corte de caja');
?>
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
    <?php
    ui_tarjeta('Mis ventas hoy', formatoMoneda($misVentas['t']), (int) $misVentas['c'] . ' ventas registradas por ti', 'text-emerald-700');
    ui_tarjeta('Cobrado hoy (caja)', formatoMoneda($totalPagosHoy), 'Todos los métodos de pago');
    ui_tarjeta('Por cobrar', (string) count($porCobrar), 'Órdenes con saldo pendiente', count($porCobrar) > 0 ? 'text-amber-600' : 'text-slate-900');
    ui_tarjeta(
        'Corte de caja',
        $corte ? 'Abierto' : 'Sin corte abierto',
        $corte ? 'Desde ' . $corte['fecha_apertura'] . ' · fondo ' . formatoMoneda($corte['fondo_inicial']) : 'Abre uno antes de cobrar',
        $corte ? 'text-emerald-700' : 'text-rose-600'
    );
    ?>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm lg:col-span-2">
        <h2 class="font-semibold text-slate-900 mb-3">Órdenes por cobrar</h2>
        <?php if ($porCobrar === []): ?>
            <p class="text-sm text-slate-500">No hay órdenes con saldo pendiente.</p>
        <?php else: ?>
            <table class="w-full text-sm">
                <thead><tr class="text-left text-slate-500 border-b"><th class="py-1.5">Folio</th><th>Tipo</th><th>Estado</th><th class="text-right">Total</th><th class="text-right">Saldo</th></tr></thead>
                <tbody>
                <?php foreach ($porCobrar as $o): ?>
                    <tr class="border-b border-slate-100">
                        <td class="py-1.5 font-medium"><?= e($o['folio']) ?></td>
                        <td><?= e(ucfirst($o['tipo_orden'])) ?></td>
                        <td><?= ui_badge_estado($o['estado']) ?></td>
                        <td class="text-right"><?= formatoMoneda($o['total']) ?></td>
                        <td class="text-right font-semibold text-amber-700"><?= formatoMoneda($o['saldo']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <h2 class="font-semibold text-slate-900 mb-3">Pagos de hoy por método</h2>
        <?php if ($pagosHoy === []): ?>
            <p class="text-sm text-slate-500">Aún no hay pagos hoy.</p>
        <?php else: ?>
            <ul class="text-sm divide-y divide-slate-100">
                <?php foreach ($pagosHoy as $p): ?>
                    <li class="py-2 flex justify-between">
                        <span><?= e(ucfirst($p['metodo_pago'])) ?> <span class="text-slate-400">(<?= (int) $p['n'] ?>)</span></span>
                        <span class="font-medium"><?= formatoMoneda($p['total']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
<?php layoutFin();
