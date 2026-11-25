<?php
// modules/dashboards/mesero.php — Panel de sala (rol: mesero)

$idEmpleado = (int) ($_SESSION['id_empleado'] ?? 0);
$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');

// Cambiar una mesa entre libre / ocupada (app_mesero tiene UPDATE en mesas).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo instanceof PDO) {
    if (!csrfValido($_POST['csrf'] ?? null)) {
        setFlash('warning', 'La sesión del formulario expiró. Intenta de nuevo.');
    } else {
        $idMesa = (int) ($_POST['id_mesa'] ?? 0);
        $filas = seguro(function () use ($pdo, $idMesa) {
            $st = $pdo->prepare(
                "UPDATE mesas SET estado = IF(estado = 'libre', 'ocupada', 'libre') WHERE id_mesa = :id"
            );
            $st->execute([':id' => $idMesa]);

            return $st->rowCount();
        }, 0, 'actualizar mesa');
        setFlash($filas > 0 ? 'success' : 'warning', $filas > 0 ? 'Mesa actualizada.' : 'No se pudo actualizar la mesa.');
    }
    redirect('index.php?mod=dashboard');
}

$mesas = $misOrdenes = [];
$hoy = ['c' => 0, 't' => 0];

if ($pdo instanceof PDO) {
    $mesas = seguro(fn() => $pdo->query('SELECT id_mesa, numero, estado FROM mesas ORDER BY numero')->fetchAll(), [], 'mesas');

    $misOrdenes = seguro(function () use ($pdo, $idEmpleado) {
        $st = $pdo->prepare(
            "SELECT o.folio, o.estado, o.total, o.fecha_hora, m.numero AS mesa
               FROM ordenes o
               LEFT JOIN pedidos_locales pl ON pl.id_orden = o.id_orden
               LEFT JOIN mesas m ON m.id_mesa = pl.id_mesa
              WHERE o.id_empleado = :e
                AND o.tipo_orden = 'local'
                AND o.estado IN ('pendiente', 'preparando', 'listo')
              ORDER BY o.fecha_hora DESC"
        );
        $st->execute([':e' => $idEmpleado]);

        return $st->fetchAll();
    }, [], 'mis órdenes activas');

    $hoy = seguro(function () use ($pdo, $idEmpleado) {
        $st = $pdo->prepare(
            "SELECT COUNT(*) AS c, COALESCE(SUM(total), 0) AS t
               FROM ordenes
              WHERE id_empleado = :e AND estado <> 'cancelado' AND fecha_hora >= CURDATE()"
        );
        $st->execute([':e' => $idEmpleado]);

        return $st->fetch() ?: ['c' => 0, 't' => 0];
    }, $hoy, 'mis órdenes de hoy');
}

$libres = count(array_filter($mesas, fn($m) => $m['estado'] === 'libre'));

layoutInicio('Dashboard de sala', 'Mesas y órdenes que atiendes');
?>
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-8">
    <?php
    ui_tarjeta('Mesas libres', $libres . ' de ' . count($mesas), '', 'text-emerald-700');
    ui_tarjeta('Mis órdenes activas', (string) count($misOrdenes), 'Pendientes, preparando o listas', 'text-amber-600');
    ui_tarjeta('Mis órdenes hoy', (string) (int) $hoy['c'], formatoMoneda($hoy['t']) . ' tomados');
    ?>
</div>

<section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm mb-6">
    <h2 class="font-semibold text-slate-900 mb-3">Mesas</h2>
    <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-6 gap-3">
        <?php foreach ($mesas as $m): ?>
            <form method="POST" class="rounded-lg border border-slate-200 p-3 text-center">
                <?= csrfCampo() ?>
                <input type="hidden" name="id_mesa" value="<?= (int) $m['id_mesa'] ?>">
                <p class="font-bold text-slate-900">Mesa <?= (int) $m['numero'] ?></p>
                <p class="my-1.5"><?= ui_badge_estado($m['estado']) ?></p>
                <button type="submit" class="text-xs text-amber-700 hover:underline">
                    Marcar <?= $m['estado'] === 'libre' ? 'ocupada' : 'libre' ?>
                </button>
            </form>
        <?php endforeach; ?>
    </div>
</section>

<section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
    <h2 class="font-semibold text-slate-900 mb-3">Mis órdenes activas</h2>
    <?php if ($misOrdenes === []): ?>
        <p class="text-sm text-slate-500">No tienes órdenes activas.</p>
    <?php else: ?>
        <table class="w-full text-sm">
            <thead><tr class="text-left text-slate-500 border-b"><th class="py-1.5">Folio</th><th>Mesa</th><th>Estado</th><th>Hora</th><th class="text-right">Total</th></tr></thead>
            <tbody>
            <?php foreach ($misOrdenes as $o): ?>
                <tr class="border-b border-slate-100">
                    <td class="py-1.5 font-medium"><?= e($o['folio']) ?></td>
                    <td><?= $o['mesa'] !== null ? (int) $o['mesa'] : '—' ?></td>
                    <td><?= ui_badge_estado($o['estado']) ?></td>
                    <td class="text-xs"><?= e($o['fecha_hora']) ?></td>
                    <td class="text-right"><?= formatoMoneda($o['total']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>
<?php layoutFin();
