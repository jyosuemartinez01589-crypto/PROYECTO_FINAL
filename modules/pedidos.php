<?php
// modules/pedidos.php — Mis pedidos activos (mesero)
// Lista los pedidos del local que tomó esta persona, permite cancelarlos
// (solo los pendientes, con motivo) y marcarlos como entregados.

require_once __DIR__ . '/../includes/layout.php';

requerirActividad('ordenes.crear');

$idEmpleado = idEmpleadoActual();
$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');

/* ------------------------------------------------------------------ */
/* Acciones (POST + CSRF + redirección)                                */
/* ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValido($_POST['csrf'] ?? null)) {
        setFlash('warning', 'La sesión del formulario expiró. Intenta de nuevo.');
        redirect('index.php?mod=pedidos');
    }

    $accion  = (string) ($_POST['accion'] ?? '');
    $idOrden = (int) ($_POST['id_orden'] ?? 0);

    try {
        if (!$pdo instanceof PDO) {
            throw new RuntimeException('No hay conexión con la base de datos.');
        }

        if ($idOrden <= 0) {
            throw new RuntimeException('El pedido no es válido.');
        }

        if ($accion === 'cancelar') {
            if (!puede('ordenes.cancelar')) {
                throw new RuntimeException('Tu rol no puede cancelar pedidos.');
            }

            $motivo  = trim((string) ($_POST['motivo'] ?? ''));
            $propias = puede('ordenes.cancelar_todas') ? 0 : 1;

            $pdo->prepare('CALL sp_cancelar_orden(:id, :emp, :motivo, :propias)')->execute([
                ':id'      => $idOrden,
                ':emp'     => $idEmpleado,
                ':motivo'  => mb_substr($motivo, 0, 200),
                ':propias' => $propias,
            ]);

            setFlash('success', 'Pedido cancelado. Los ingredientes regresaron al inventario.');
        } elseif ($accion === 'entregar') {
            $st = $pdo->prepare(
                "UPDATE ordenes SET estado = 'entregado'
                  WHERE id_orden = :id AND estado = 'listo' AND id_empleado = :emp"
            );
            $st->execute([':id' => $idOrden, ':emp' => $idEmpleado]);

            setFlash(
                $st->rowCount() > 0 ? 'success' : 'warning',
                $st->rowCount() > 0 ? 'Pedido marcado como entregado.' : 'El pedido todavía no está listo o ya cambió de estado.'
            );
        }
    } catch (Throwable $e) {
        setFlash('error', ui_error_usuario($e, 'No se pudo completar la acción sobre el pedido.'));
    }

    redirect('index.php?mod=pedidos');
}

/* ------------------------------------------------------------------ */
/* Datos                                                               */
/* ------------------------------------------------------------------ */
$resumenSql = "(SELECT GROUP_CONCAT(CONCAT(d.cantidad, ' x ', p.nombre) ORDER BY p.nombre SEPARATOR ', ')
                  FROM detalle_ordenes d
                  JOIN platillos p ON p.id_platillo = d.id_platillo
                 WHERE d.id_orden = o.id_orden) AS resumen";

$activos = $historial = [];

if ($pdo instanceof PDO) {
    $activos = seguro(function () use ($pdo, $idEmpleado, $resumenSql) {
        $st = $pdo->prepare(
            "SELECT o.id_orden, o.folio, o.estado, o.total, o.fecha_hora,
                    m.numero AS mesa, c.nombre AS cliente, $resumenSql
               FROM ordenes o
               LEFT JOIN pedidos_locales pl ON pl.id_orden = o.id_orden
               LEFT JOIN mesas m ON m.id_mesa = pl.id_mesa
               LEFT JOIN clientes c ON c.id_cliente = o.id_cliente
              WHERE o.id_empleado = :e
                AND o.tipo_orden = 'local'
                AND o.estado IN ('pendiente', 'preparando', 'listo')
              ORDER BY o.fecha_hora DESC"
        );
        $st->execute([':e' => $idEmpleado]);

        return $st->fetchAll();
    }, [], 'mis pedidos activos');

    $historial = seguro(function () use ($pdo, $idEmpleado, $resumenSql) {
        $st = $pdo->prepare(
            "SELECT o.folio, o.estado, o.total, o.fecha_hora, o.motivo_cancelacion,
                    m.numero AS mesa, $resumenSql
               FROM ordenes o
               LEFT JOIN pedidos_locales pl ON pl.id_orden = o.id_orden
               LEFT JOIN mesas m ON m.id_mesa = pl.id_mesa
              WHERE o.id_empleado = :e
                AND o.tipo_orden = 'local'
                AND o.estado IN ('entregado', 'cancelado')
                AND o.fecha_hora >= CURDATE()
              ORDER BY o.fecha_hora DESC
              LIMIT 15"
        );
        $st->execute([':e' => $idEmpleado]);

        return $st->fetchAll();
    }, [], 'pedidos de hoy');
}

$puedeCancelar      = puede('ordenes.cancelar');
$puedeCancelarTodas = puede('ordenes.cancelar_todas');

layoutInicio(
    'Pedidos',
    'Los pedidos del local que tomaste y siguen en curso',
    '<a href="index.php?mod=pedidos_nuevo" class="btn btn-primary">➕ Nuevo pedido</a>'
);
?>
<?php if (($_GET['ok'] ?? '') === '1'): ?>
    <script>try { window.localStorage.removeItem('carrito_mesero'); } catch (e) { /* sin almacenamiento */ }</script>
<?php endif; ?>

<?php if ($activos === []): ?>
    <div class="card mb-8">
        <?php ui_vacio('No tienes pedidos activos. ¡Toma el primero!', '🧾'); ?>
        <div class="pb-8 text-center"><a href="index.php?mod=pedidos_nuevo" class="btn btn-primary">➕ Nuevo pedido</a></div>
    </div>
<?php else: ?>
    <div class="mb-8 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <?php foreach ($activos as $o):
            $puedeCancelarEste = $puedeCancelar && ($o['estado'] === 'pendiente' || $puedeCancelarTodas); ?>
            <article class="card flex flex-col p-5">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold text-stone-900"><?= e($o['folio']) ?></h2>
                        <p class="text-xs text-stone-500">
                            <?= $o['mesa'] !== null ? 'Mesa ' . (int) $o['mesa'] : 'Sin mesa' ?>
                            · <?= e(date('H:i', strtotime((string) $o['fecha_hora']))) ?>
                            <?php if (!empty($o['cliente'])): ?> · <?= e($o['cliente']) ?><?php endif; ?>
                        </p>
                    </div>
                    <?= ui_badge_estado($o['estado']) ?>
                </div>

                <p class="mt-3 flex-1 text-sm text-stone-700"><?= e((string) ($o['resumen'] ?? '—')) ?></p>
                <p class="mt-3 text-lg font-extrabold text-brand-700"><?= e(formatoMoneda($o['total'])) ?></p>

                <?php if ($o['estado'] === 'listo'): ?>
                    <form method="POST" class="mt-3">
                        <?= csrfCampo() ?>
                        <input type="hidden" name="accion" value="entregar">
                        <input type="hidden" name="id_orden" value="<?= (int) $o['id_orden'] ?>">
                        <button type="submit" class="btn btn-ok w-full">✅ Marcar entregado</button>
                    </form>
                <?php endif; ?>

                <?php if ($puedeCancelarEste): ?>
                    <details class="mt-3 rounded-xl border border-rose-200 bg-rose-50/60 p-3">
                        <summary class="cursor-pointer text-sm font-semibold text-rose-700">Cancelar pedido</summary>
                        <form method="POST" class="mt-3 space-y-2">
                            <?= csrfCampo() ?>
                            <input type="hidden" name="accion" value="cancelar">
                            <input type="hidden" name="id_orden" value="<?= (int) $o['id_orden'] ?>">
                            <label class="label" for="motivo-<?= (int) $o['id_orden'] ?>">Motivo</label>
                            <input id="motivo-<?= (int) $o['id_orden'] ?>" name="motivo" required minlength="3" maxlength="200"
                                   class="input" placeholder="Ej. El cliente se fue">
                            <button type="submit" class="btn btn-danger btn-sm"
                                    onclick="return confirm('¿Cancelar este pedido?');">Confirmar cancelación</button>
                        </form>
                    </details>
                <?php elseif ($o['estado'] !== 'pendiente' && $puedeCancelar): ?>
                    <p class="mt-3 text-xs text-stone-500">Ya está en cocina: solo caja puede cancelarlo.</p>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php ui_seccion('Mi historial de hoy', 'Pedidos entregados o cancelados'); ?>
<?php if ($historial === []): ?>
    <?php ui_vacio('Todavía no hay pedidos cerrados hoy.', '📋'); ?>
<?php else: ?>
    <div class="overflow-x-auto">
        <table class="tbl">
            <thead><tr><th>Folio</th><th>Mesa</th><th>Pedido</th><th>Estado</th><th class="text-right">Total</th></tr></thead>
            <tbody>
            <?php foreach ($historial as $h): ?>
                <tr>
                    <td class="font-semibold"><?= e($h['folio']) ?></td>
                    <td><?= $h['mesa'] !== null ? (int) $h['mesa'] : '—' ?></td>
                    <td class="text-stone-600">
                        <?= e((string) ($h['resumen'] ?? '—')) ?>
                        <?php if ($h['estado'] === 'cancelado' && !empty($h['motivo_cancelacion'])): ?>
                            <span class="block text-xs text-rose-600">Motivo: <?= e($h['motivo_cancelacion']) ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?= ui_badge_estado($h['estado']) ?></td>
                    <td class="text-right"><?= e(formatoMoneda($h['total'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php ui_seccion_fin(); ?>
<?php layoutFin(); ?>
