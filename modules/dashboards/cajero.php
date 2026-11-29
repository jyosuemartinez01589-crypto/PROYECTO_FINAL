<?php
// modules/dashboards/cajero.php — Panel de caja (perfil: cajero)

$idEmpleado = idEmpleadoActual();
$misVentas = ['c' => 0, 't' => 0];
$pagosHoy = $porCobrar = [];
$pendientes = ['n' => 0, 'saldo' => 0];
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

    // Mismo criterio que el módulo Cobros: pedidos no cancelados que aún no son venta.
    $pendientes = seguro(fn() => $pdo->query(
        "SELECT COUNT(*) AS n, COALESCE(SUM(o.total - COALESCE(p.pagado, 0)), 0) AS saldo
           FROM ordenes o
           LEFT JOIN (SELECT id_orden, SUM(monto) AS pagado FROM pagos GROUP BY id_orden) p
                  ON p.id_orden = o.id_orden
          WHERE o.estado <> 'cancelado'
            AND NOT EXISTS (SELECT 1 FROM ventas v WHERE v.id_orden = o.id_orden)"
    )->fetch() ?: ['n' => 0, 'saldo' => 0], $pendientes, 'pedidos por cobrar');

    $porCobrar = seguro(fn() => $pdo->query(
        "SELECT o.folio, o.tipo_orden, o.estado, o.total,
                (o.total - COALESCE(p.pagado, 0)) AS saldo
           FROM ordenes o
           LEFT JOIN (SELECT id_orden, SUM(monto) AS pagado FROM pagos GROUP BY id_orden) p
                  ON p.id_orden = o.id_orden
          WHERE o.estado <> 'cancelado'
            AND NOT EXISTS (SELECT 1 FROM ventas v WHERE v.id_orden = o.id_orden)
          ORDER BY o.fecha_hora
          LIMIT 8"
    )->fetchAll(), [], 'pedidos por cobrar');
}

$totalPagosHoy = array_sum(array_map(fn($p) => (float) $p['total'], $pagosHoy));

layoutInicio('Panel de caja', 'Cobros, devoluciones y corte de caja');
?>
<div class="mb-8 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <?php
    ui_tarjeta('Mis ventas hoy', formatoMoneda($misVentas['t']), (int) $misVentas['c'] . ' ventas registradas por ti', 'text-emerald-700', '💰');
    ui_tarjeta('Cobrado hoy (caja)', formatoMoneda($totalPagosHoy), 'Todos los métodos de pago', 'text-stone-900', '💵');
    ui_tarjeta('Por cobrar', (string) (int) $pendientes['n'], formatoMoneda($pendientes['saldo']) . ' de saldo pendiente', (int) $pendientes['n'] > 0 ? 'text-amber-600' : 'text-stone-900', '🧾');
    ui_tarjeta(
        'Corte de caja',
        $corte ? 'Abierto' : 'Sin corte abierto',
        $corte ? 'Desde ' . date('d/m H:i', strtotime((string) $corte['fecha_apertura'])) . ' · fondo ' . formatoMoneda($corte['fondo_inicial']) : 'Ábrelo antes de cobrar',
        $corte ? 'text-emerald-700' : 'text-rose-600',
        '🧮'
    );
    ?>
</div>

<div class="mb-8 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <?php
    ui_acceso('cobros', '💵', 'Cobros', 'Cobrar pedidos del local y entregas en línea');
    ui_acceso('corte_caja', '🧮', 'Corte de caja', $corte ? 'Cerrar tu corte' : 'Abrir tu corte');
    ui_acceso('devoluciones', '↩️', 'Devoluciones', 'Reembolsar lo ya cobrado');
    ui_acceso('ventas', '📈', 'Ventas', 'Historial de ventas');
    ?>
</div>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
    <div class="lg:col-span-2">
        <?php ui_seccion('Pedidos por cobrar', 'Los 8 más antiguos', puedeAcceder('cobros') ? '<a href="index.php?mod=cobros" class="text-xs font-semibold text-brand-700 hover:underline">Ir a cobros →</a>' : ''); ?>
            <?php if ($porCobrar === []): ?>
                <?php ui_vacio('No hay pedidos por cobrar.', '✅'); ?>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="tbl">
                        <thead><tr><th>Folio</th><th>Tipo</th><th>Estado</th><th class="text-right">Total</th><th class="text-right">Saldo</th></tr></thead>
                        <tbody>
                        <?php foreach ($porCobrar as $o): ?>
                            <tr>
                                <td class="font-semibold"><?= e($o['folio']) ?></td>
                                <td><?= ui_badge_estado($o['tipo_orden']) ?></td>
                                <td><?= ui_badge_estado($o['estado']) ?></td>
                                <td class="text-right"><?= e(formatoMoneda($o['total'])) ?></td>
                                <td class="text-right font-semibold text-brand-700"><?= e(formatoMoneda($o['saldo'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php ui_seccion_fin(); ?>
    </div>

    <?php ui_seccion('Pagos de hoy por método'); ?>
        <?php if ($pagosHoy === []): ?>
            <?php ui_vacio('Aún no hay pagos hoy.', '💵'); ?>
        <?php else: ?>
            <ul class="divide-y divide-stone-100 text-sm">
                <?php foreach ($pagosHoy as $p): ?>
                    <li class="flex items-center justify-between px-5 py-3">
                        <span class="flex items-center gap-2"><?= ui_badge_estado($p['metodo_pago']) ?> <span class="text-stone-400">(<?= (int) $p['n'] ?>)</span></span>
                        <span class="font-semibold"><?= e(formatoMoneda($p['total'])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    <?php ui_seccion_fin(); ?>
</div>
<?php layoutFin(); ?>
