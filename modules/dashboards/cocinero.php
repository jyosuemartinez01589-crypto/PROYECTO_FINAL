<?php
// modules/dashboards/cocinero.php — Panel de cocina (perfil: cocinero)
// app_cocinero solo puede cambiar ordenes.estado (UPDATE por columna) y ve el
// nombre/puesto de quien tomó el pedido (SELECT por columna en empleados/clientes).

$puedePreparar = puede('cocina.preparar');
$verResponsable = puede('cocina.ver_responsable');

$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo instanceof PDO) {
    if (!csrfValido($_POST['csrf'] ?? null)) {
        setFlash('warning', 'La sesión del formulario expiró. Intenta de nuevo.');
    } elseif (!$puedePreparar) {
        setFlash('warning', 'Tu rol no puede cambiar el estado de los pedidos.');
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
    // Los datos de quién tomó el pedido solo se piden si el rol tiene esa actividad.
    $extra = $verResponsable
        ? ', e.nombre AS empleado, e.puesto AS empleado_puesto, c.nombre AS cliente'
        : '';

    $filas = seguro(fn() => $pdo->query(
        "SELECT o.id_orden, o.folio, o.estado, o.tipo_orden, o.fecha_hora,
                d.cantidad, p.nombre AS platillo, d.observaciones,
                m.numero AS mesa $extra
           FROM ordenes o
           JOIN detalle_ordenes d ON d.id_orden = o.id_orden
           JOIN platillos p ON p.id_platillo = d.id_platillo
           LEFT JOIN pedidos_locales pl ON pl.id_orden = o.id_orden
           LEFT JOIN mesas m ON m.id_mesa = pl.id_mesa
           LEFT JOIN empleados e ON e.id_empleado = o.id_empleado
           LEFT JOIN clientes c ON c.id_cliente = o.id_cliente
          WHERE o.estado IN ('pendiente', 'preparando')
          ORDER BY o.fecha_hora, o.id_orden, d.id_detalle_orden"
    )->fetchAll(), [], 'cola de cocina');

    foreach ($filas as $f) {
        $id = (int) $f['id_orden'];
        $ordenes[$id] ??= [
            'id' => $id, 'folio' => $f['folio'], 'estado' => $f['estado'],
            'tipo' => $f['tipo_orden'], 'hora' => $f['fecha_hora'], 'mesa' => $f['mesa'],
            'empleado' => $f['empleado'] ?? null, 'puesto' => $f['empleado_puesto'] ?? null,
            'cliente' => $f['cliente'] ?? null, 'items' => [],
        ];
        $ordenes[$id]['items'][] = $f;
    }
}

$pendientes = count(array_filter($ordenes, fn($o) => $o['estado'] === 'pendiente'));

layoutInicio('Panel de cocina', 'Pedidos por preparar, en orden de llegada');
?>
<div class="mb-8 grid max-w-xl grid-cols-1 gap-4 sm:grid-cols-2">
    <?php
    ui_tarjeta('Pendientes', (string) $pendientes, 'Esperando inicio', 'text-amber-600', '⏳');
    ui_tarjeta('En preparación', (string) (count($ordenes) - $pendientes), 'En la plancha', 'text-sky-700', '🔥');
    ?>
</div>

<?php if ($ordenes === []): ?>
    <div class="card"><?php ui_vacio('No hay pedidos en cola. ¡Buen momento para limpiar la plancha!', '🧽'); ?></div>
<?php else: ?>
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
        <?php foreach ($ordenes as $o): ?>
            <article class="card flex flex-col p-5">
                <div class="mb-1 flex items-start justify-between gap-2">
                    <h2 class="text-lg font-extrabold text-stone-900"><?= e($o['folio']) ?></h2>
                    <?= ui_badge_estado($o['estado']) ?>
                </div>
                <p class="text-xs text-stone-500">
                    <?= ui_badge_estado($o['tipo']) ?>
                    <?php if ($o['tipo'] === 'local' && $o['mesa'] !== null): ?> · Mesa <?= (int) $o['mesa'] ?><?php endif; ?>
                    · <?= e(date('H:i', strtotime((string) $o['hora']))) ?>
                </p>

                <?php if ($verResponsable): ?>
                    <p class="mt-3 rounded-xl bg-brand-50 px-3 py-2 text-sm text-brand-900">
                        <?php if ($o['tipo'] === 'local'): ?>
                            <span class="font-semibold">Pedido por:</span>
                            <?= e((string) ($o['empleado'] ?? '—')) ?><?= !empty($o['puesto']) ? ' (' . e($o['puesto']) . ')' : '' ?>
                            <?= $o['mesa'] !== null ? ' · Mesa ' . (int) $o['mesa'] : '' ?>
                        <?php else: ?>
                            <span class="font-semibold">Cliente en línea:</span> <?= e((string) ($o['cliente'] ?? '—')) ?>
                        <?php endif; ?>
                    </p>
                <?php endif; ?>

                <ul class="my-4 flex-1 space-y-1.5 text-sm">
                    <?php foreach ($o['items'] as $i): ?>
                        <li>
                            <span class="font-extrabold text-brand-700"><?= (int) $i['cantidad'] ?>×</span> <?= e($i['platillo']) ?>
                            <?php if (!empty($i['observaciones'])): ?>
                                <span class="block text-xs text-amber-700">Nota: <?= e($i['observaciones']) ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <?php if ($puedePreparar): ?>
                    <form method="POST" action="index.php?mod=dashboard">
                        <?= csrfCampo() ?>
                        <input type="hidden" name="id_orden" value="<?= (int) $o['id'] ?>">
                        <?php if ($o['estado'] === 'pendiente'): ?>
                            <button name="accion" value="preparar" class="btn w-full bg-sky-600 py-2.5 text-white hover:bg-sky-700">🔥 Empezar a preparar</button>
                        <?php else: ?>
                            <button name="accion" value="listo" class="btn btn-ok w-full py-2.5">✅ Marcar como lista</button>
                        <?php endif; ?>
                    </form>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php layoutFin(); ?>
