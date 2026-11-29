<?php
// modules/ventas.php — Historial de ventas cobradas (cajero, auditor y admin)

require_once __DIR__ . '/../includes/layout.php';

requerirActividad('ventas.ver');

[$desde, $hasta] = ui_rango_fechas();
$hastaSiguiente = date('Y-m-d', strtotime($hasta . ' +1 day'));

$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');
$ventas = [];
$resumen = ['n' => 0, 'total' => 0.0];

if ($pdo instanceof PDO) {
    $resumen = seguro(function () use ($pdo, $desde, $hastaSiguiente) {
        $st = $pdo->prepare(
            'SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS total
               FROM ventas
              WHERE fecha_hora >= :d AND fecha_hora < :h'
        );
        $st->execute([':d' => $desde, ':h' => $hastaSiguiente]);

        return $st->fetch() ?: ['n' => 0, 'total' => 0];
    }, $resumen, 'resumen de ventas');

    $ventas = seguro(function () use ($pdo, $desde, $hastaSiguiente) {
        $st = $pdo->prepare(
            "SELECT v.folio, v.fecha_hora, v.total, o.folio AS orden, o.tipo_orden,
                    e.nombre AS cajero,
                    (SELECT GROUP_CONCAT(DISTINCT p.metodo_pago ORDER BY p.metodo_pago SEPARATOR ', ')
                       FROM pagos p WHERE p.id_orden = v.id_orden) AS metodos
               FROM ventas v
               JOIN ordenes o ON o.id_orden = v.id_orden
               LEFT JOIN empleados e ON e.id_empleado = v.id_empleado
              WHERE v.fecha_hora >= :d AND v.fecha_hora < :h
              ORDER BY v.fecha_hora DESC
              LIMIT 500"
        );
        $st->execute([':d' => $desde, ':h' => $hastaSiguiente]);

        return $st->fetchAll();
    }, [], 'ventas del periodo');
}

$n = (int) $resumen['n'];
$total = (float) $resumen['total'];

layoutInicio('Ventas', 'Ventas cobradas del ' . date('d/m/Y', strtotime($desde)) . ' al ' . date('d/m/Y', strtotime($hasta)), ui_filtro_fechas('ventas', $desde, $hasta));
?>
<div class="mb-6 grid gap-4 sm:grid-cols-3">
    <?php
    ui_tarjeta('Ventas del periodo', (string) $n, 'Pedidos cobrados por completo', 'text-stone-900', '🧾');
    ui_tarjeta('Total vendido', formatoMoneda($total), '', 'text-emerald-700', '💰');
    ui_tarjeta('Ticket promedio', formatoMoneda($n > 0 ? $total / $n : 0), 'Total / ventas', 'text-stone-900', '📊');
    ?>
</div>

<?php ui_seccion('Detalle de ventas', $n > count($ventas) ? 'Se muestran las 500 más recientes de ' . $n : ''); ?>
<?php if ($ventas === []): ?>
    <?php ui_vacio('No hay ventas en este periodo.', '📈'); ?>
<?php else: ?>
    <div class="overflow-x-auto">
        <table class="tbl">
            <thead><tr><th>Venta</th><th>Pedido</th><th>Tipo</th><th>Cajero</th><th>Pagó con</th><th>Fecha</th><th class="text-right">Total</th></tr></thead>
            <tbody>
            <?php foreach ($ventas as $v): ?>
                <tr>
                    <td class="font-semibold"><?= e($v['folio']) ?></td>
                    <td><?= e($v['orden']) ?></td>
                    <td><?= ui_badge_estado($v['tipo_orden']) ?></td>
                    <td><?= e((string) ($v['cajero'] ?? '—')) ?></td>
                    <td class="text-xs text-stone-600"><?= e((string) ($v['metodos'] ?? '—')) ?></td>
                    <td class="whitespace-nowrap text-xs"><?= e(date('d/m/Y H:i', strtotime((string) $v['fecha_hora']))) ?></td>
                    <td class="text-right font-semibold"><?= e(formatoMoneda($v['total'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php ui_seccion_fin(); ?>
<?php layoutFin(); ?>
