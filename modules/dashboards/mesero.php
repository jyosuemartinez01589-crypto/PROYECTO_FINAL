<?php
// modules/dashboards/mesero.php — Panel de sala (perfil: mesero)

$idEmpleado = idEmpleadoActual();
$puedeMesas = puede('mesas.gestionar');
$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');

// Cambiar una mesa entre libre / ocupada (app_mesero tiene UPDATE en mesas).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo instanceof PDO) {
    if (!csrfValido($_POST['csrf'] ?? null)) {
        setFlash('warning', 'La sesión del formulario expiró. Intenta de nuevo.');
    } elseif (!$puedeMesas) {
        setFlash('warning', 'Tu rol no puede cambiar el estado de las mesas.');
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

layoutInicio(
    'Panel de sala',
    'Mesas y pedidos que atiendes',
    puedeAcceder('pedidos_nuevo') ? '<a href="index.php?mod=pedidos_nuevo" class="btn btn-primary px-5 py-3 text-base">➕ Nuevo pedido</a>' : ''
);
?>
<div class="mb-8 grid grid-cols-1 gap-4 sm:grid-cols-3">
    <?php
    ui_tarjeta('Mesas libres', $libres . ' de ' . count($mesas), '', 'text-emerald-700', '🪑');
    ui_tarjeta('Mis pedidos activos', (string) count($misOrdenes), 'Pendientes, preparando o listos', 'text-amber-600', '🔥');
    ui_tarjeta('Mis pedidos hoy', (string) (int) $hoy['c'], formatoMoneda($hoy['t']) . ' tomados', 'text-stone-900', '🧾');
    ?>
</div>

<div class="mb-6">
    <?php ui_seccion('Mesas', $puedeMesas ? 'Toca una mesa para marcarla libre u ocupada' : ''); ?>
        <div class="grid grid-cols-2 gap-3 p-5 sm:grid-cols-4 lg:grid-cols-6">
            <?php foreach ($mesas as $m):
                $libre = $m['estado'] === 'libre'; ?>
                <form method="POST" action="index.php?mod=dashboard"
                      class="rounded-2xl border p-3 text-center <?= $libre ? 'border-emerald-200 bg-emerald-50/60' : 'border-rose-200 bg-rose-50/60' ?>">
                    <?= csrfCampo() ?>
                    <input type="hidden" name="id_mesa" value="<?= (int) $m['id_mesa'] ?>">
                    <p class="text-2xl">🪑</p>
                    <p class="font-bold text-stone-900">Mesa <?= (int) $m['numero'] ?></p>
                    <p class="my-1.5"><?= ui_badge_estado($m['estado']) ?></p>
                    <?php if ($puedeMesas): ?>
                        <button type="submit" class="text-xs font-semibold text-brand-700 hover:underline">
                            Marcar <?= $libre ? 'ocupada' : 'libre' ?>
                        </button>
                    <?php endif; ?>
                </form>
            <?php endforeach; ?>
        </div>
    <?php ui_seccion_fin(); ?>
</div>

<?php ui_seccion('Mis pedidos activos', '', '<a href="index.php?mod=pedidos" class="text-xs font-semibold text-brand-700 hover:underline">Ver y cancelar →</a>'); ?>
    <?php if ($misOrdenes === []): ?>
        <?php ui_vacio('No tienes pedidos activos.', '🧾'); ?>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="tbl">
                <thead><tr><th>Folio</th><th>Mesa</th><th>Estado</th><th>Hora</th><th class="text-right">Total</th></tr></thead>
                <tbody>
                <?php foreach ($misOrdenes as $o): ?>
                    <tr>
                        <td class="font-semibold"><?= e($o['folio']) ?></td>
                        <td><?= $o['mesa'] !== null ? (int) $o['mesa'] : '—' ?></td>
                        <td><?= ui_badge_estado($o['estado']) ?></td>
                        <td class="text-xs"><?= e(date('H:i', strtotime((string) $o['fecha_hora']))) ?></td>
                        <td class="text-right"><?= e(formatoMoneda($o['total'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php ui_seccion_fin(); ?>
<?php layoutFin(); ?>
