<?php
// modules/dashboards/cocinero.php — Panel de cocina (rol: cocinero)
// app_cocinero solo puede cambiar ordenes.estado (UPDATE por columna).

$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo instanceof PDO) {
    if (!csrfValido($_POST['csrf'] ?? null)) {
        setFlash('warning', 'La sesión del formulario expiró. Intenta de nuevo.');
    } else {
        // Solo avanza en el orden pendiente -> preparando -> listo.
        $transiciones = [
            'preparar' => ['pendiente', 'preparando'],
            'listo'    => ['preparando', 'listo'],
        ];
        $accion  = (string) ($_POST['accion'] ?? '');
        $idOrden = (int) ($_POST['id_orden'] ?? 0);

        if ($idOrden > 0 && isset($transiciones[$accion])) {
            [$desde, $hacia] = $transiciones[$accion];

            $filas = seguro(function () use ($pdo, $idOrden, $desde, $hacia) {
                $st = $pdo->prepare('UPDATE ordenes SET estado = :hacia WHERE id_orden = :id AND estado = :desde');
                $st->execute([':hacia' => $hacia, ':id' => $idOrden, ':desde' => $desde]);

                return $st->rowCount();
            }, 0, 'actualizar la orden');

            setFlash(
                $filas > 0 ? 'success' : 'warning',
                $filas > 0 ? 'Orden actualizada a "' . $hacia . '".' : 'La orden ya había cambiado de estado.'
            );
        }
    }
    redirect('index.php?mod=dashboard');
}

$ordenes = [];

if ($pdo instanceof PDO) {
    $filas = seguro(fn() => $pdo->query(
        "SELECT o.id_orden, o.folio, o.estado, o.tipo_orden, o.fecha_hora,
                d.cantidad, p.nombre AS platillo, d.observaciones
           FROM ordenes o
           JOIN detalle_ordenes d ON d.id_orden = o.id_orden
           JOIN platillos p ON p.id_platillo = d.id_platillo
          WHERE o.estado IN ('pendiente', 'preparando')
          ORDER BY o.fecha_hora, o.id_orden, d.id_detalle_orden"
    )->fetchAll(), [], 'cola de cocina');

    foreach ($filas as $f) {
        $id = (int) $f['id_orden'];
        $ordenes[$id] ??= [
            'id' => $id, 'folio' => $f['folio'], 'estado' => $f['estado'],
            'tipo' => $f['tipo_orden'], 'hora' => $f['fecha_hora'], 'items' => [],
        ];
        $ordenes[$id]['items'][] = $f;
    }
}

$pendientes = count(array_filter($ordenes, fn($o) => $o['estado'] === 'pendiente'));

layoutInicio('Dashboard de cocina', 'Órdenes por preparar, en orden de llegada');
?>
<div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-8 max-w-xl">
    <?php
    ui_tarjeta('Pendientes', (string) $pendientes, 'Esperando inicio', 'text-amber-600');
    ui_tarjeta('En preparación', (string) (count($ordenes) - $pendientes), 'En la plancha', 'text-sky-700');
    ?>
</div>

<?php if ($ordenes === []): ?>
    <p class="text-sm text-slate-500">No hay órdenes en cola. ¡Buen momento para limpiar la plancha!</p>
<?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        <?php foreach ($ordenes as $o): ?>
            <article class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                <div class="flex items-center justify-between mb-2">
                    <h2 class="font-bold text-slate-900"><?= e($o['folio']) ?></h2>
                    <?= ui_badge_estado($o['estado']) ?>
                </div>
                <p class="text-xs text-slate-500 mb-3">
                    <?= e(ucfirst($o['tipo'])) ?> · <?= e($o['hora']) ?>
                </p>
                <ul class="text-sm space-y-1 mb-4">
                    <?php foreach ($o['items'] as $i): ?>
                        <li>
                            <span class="font-semibold"><?= (int) $i['cantidad'] ?>×</span> <?= e($i['platillo']) ?>
                            <?php if (!empty($i['observaciones'])): ?>
                                <span class="block text-xs text-amber-700">Nota: <?= e($i['observaciones']) ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <form method="POST">
                    <?= csrfCampo() ?>
                    <input type="hidden" name="id_orden" value="<?= (int) $o['id'] ?>">
                    <?php if ($o['estado'] === 'pendiente'): ?>
                        <button name="accion" value="preparar" class="w-full rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-sm font-medium py-2">
                            Empezar a preparar
                        </button>
                    <?php else: ?>
                        <button name="accion" value="listo" class="w-full rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-medium py-2">
                            Marcar como lista
                        </button>
                    <?php endif; ?>
                </form>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php layoutFin();
