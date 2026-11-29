<?php
// modules/devoluciones.php — Devoluciones / reembolsos (cajero)
// Reembolsa dinero de un pedido ya cobrado. sp_registrar_devolucion valida
// que lo devuelto nunca pase de lo cobrado y genera el folio D-AAAA-NNNN.
// Las devoluciones en efectivo bajan el efectivo esperado del corte.

require_once __DIR__ . '/../includes/layout.php';

requerirActividad('devoluciones.registrar');

const DEVOLUCION_METODOS = ['efectivo', 'tarjeta', 'transferencia'];

$idEmpleado = idEmpleadoActual();
$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');

/* ------------------------------------------------------------------ */
/* Registrar (POST + CSRF + redirección)                               */
/* ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValido($_POST['csrf'] ?? null)) {
        setFlash('warning', 'La sesión del formulario expiró. Intenta de nuevo.');
        redirect('index.php?mod=devoluciones');
    }

    try {
        if (!$pdo instanceof PDO) {
            throw new RuntimeException('No hay conexión con la base de datos.');
        }

        $idOrden = (int) ($_POST['id_orden'] ?? 0);
        $metodo  = (string) ($_POST['metodo'] ?? '');
        $monto   = ui_monto($_POST['monto'] ?? '');
        $motivo  = trim((string) ($_POST['motivo'] ?? ''));

        if ($idOrden <= 0) {
            throw new RuntimeException('Elige el pedido a reembolsar.');
        }

        if (!in_array($metodo, DEVOLUCION_METODOS, true)) {
            throw new RuntimeException('Elige cómo se devuelve el dinero.');
        }

        if ($monto === null) {
            throw new RuntimeException('Escribe un monto válido (mayor que 0, hasta 2 decimales).');
        }

        if (mb_strlen($motivo) < 3) {
            throw new RuntimeException('Escribe el motivo de la devolución (mínimo 3 caracteres).');
        }

        $pdo->prepare('CALL sp_registrar_devolucion(:o, :monto, :metodo, :motivo, :e, @folio, @restante)')->execute([
            ':o'      => $idOrden,
            ':monto'  => $monto,
            ':metodo' => $metodo,
            ':motivo' => mb_substr($motivo, 0, 200),
            ':e'      => $idEmpleado,
        ]);
        $r = $pdo->query('SELECT @folio AS folio, @restante AS restante')->fetch();

        setFlash(
            'success',
            'Devolución ' . ($r['folio'] ?? '') . ' registrada por ' . formatoMoneda((float) $monto)
            . '. Aún reembolsable de ese pedido: ' . formatoMoneda((float) ($r['restante'] ?? 0)) . '.'
        );
    } catch (Throwable $e) {
        setFlash('error', ui_error_usuario($e, 'No se pudo registrar la devolución.'));
    }

    redirect('index.php?mod=devoluciones');
}

/* ------------------------------------------------------------------ */
/* Datos                                                               */
/* ------------------------------------------------------------------ */
$reembolsables = $historial = [];

if ($pdo instanceof PDO) {
    $reembolsables = seguro(fn() => $pdo->query(
        'SELECT o.id_orden, o.folio, o.tipo_orden, o.fecha_hora,
                p.pagado, COALESCE(d.devuelto, 0) AS devuelto,
                (p.pagado - COALESCE(d.devuelto, 0)) AS reembolsable
           FROM ordenes o
           JOIN (SELECT id_orden, SUM(monto) AS pagado FROM pagos GROUP BY id_orden) p
                  ON p.id_orden = o.id_orden
           LEFT JOIN (SELECT id_orden, SUM(monto) AS devuelto FROM devoluciones GROUP BY id_orden) d
                  ON d.id_orden = o.id_orden
          WHERE o.fecha_hora >= (NOW() - INTERVAL 30 DAY)
            AND p.pagado > COALESCE(d.devuelto, 0)
          ORDER BY o.fecha_hora DESC
          LIMIT 200'
    )->fetchAll(), [], 'pedidos reembolsables');

    $historial = seguro(fn() => $pdo->query(
        'SELECT dv.folio, o.folio AS orden, dv.monto, dv.metodo_reembolso, dv.motivo,
                e.nombre AS cajero, dv.fecha_hora
           FROM devoluciones dv
           JOIN ordenes o ON o.id_orden = dv.id_orden
           LEFT JOIN empleados e ON e.id_empleado = dv.id_empleado
          ORDER BY dv.fecha_hora DESC
          LIMIT 30'
    )->fetchAll(), [], 'historial de devoluciones');
}

layoutInicio('Devoluciones', 'Reembolsa lo que ya se cobró de un pedido');
?>
<div class="mb-8 grid gap-6 lg:grid-cols-3">
    <div class="lg:col-span-1">
        <?php ui_seccion('Nueva devolución', 'Últimos 30 días, solo pedidos con dinero por devolver'); ?>
            <?php if ($reembolsables === []): ?>
                <?php ui_vacio('No hay pedidos con dinero por reembolsar.', '↩️'); ?>
            <?php else: ?>
                <form method="POST" class="space-y-3 p-5" id="form-devolucion">
                    <?= csrfCampo() ?>
                    <div>
                        <label class="label" for="id_orden">Pedido</label>
                        <select id="id_orden" name="id_orden" required class="input">
                            <option value="">Elige un pedido…</option>
                            <?php foreach ($reembolsables as $r): ?>
                                <option value="<?= (int) $r['id_orden'] ?>"
                                        data-max="<?= e(number_format((float) $r['reembolsable'], 2, '.', '')) ?>">
                                    <?= e($r['folio']) ?> — reembolsable <?= e(formatoMoneda($r['reembolsable'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="label" for="monto">Monto</label>
                            <input id="monto" name="monto" type="number" step="0.01" min="0.01" required class="input">
                        </div>
                        <div>
                            <label class="label" for="metodo">Se devuelve en</label>
                            <select id="metodo" name="metodo" class="input">
                                <?php foreach (DEVOLUCION_METODOS as $m): ?>
                                    <option value="<?= e($m) ?>"><?= e(ucfirst($m)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="label" for="motivo">Motivo</label>
                        <input id="motivo" name="motivo" required minlength="3" maxlength="200" class="input"
                               placeholder="Ej. Platillo en mal estado">
                    </div>
                    <button type="submit" class="btn btn-primary w-full"
                            onclick="return confirm('¿Registrar esta devolución?');">Registrar devolución</button>
                </form>
                <script>
                    (function () {
                        var sel = document.getElementById('id_orden');
                        var monto = document.getElementById('monto');
                        if (!sel || !monto) { return; }
                        sel.addEventListener('change', function () {
                            var op = sel.options[sel.selectedIndex];
                            var max = op ? op.getAttribute('data-max') : null;
                            if (max) { monto.value = max; monto.max = max; } else { monto.value = ''; monto.removeAttribute('max'); }
                        });
                    })();
                </script>
            <?php endif; ?>
        <?php ui_seccion_fin(); ?>
    </div>

    <div class="lg:col-span-2">
        <?php ui_seccion('Historial de devoluciones', 'Las 30 más recientes'); ?>
            <?php if ($historial === []): ?>
                <?php ui_vacio('Todavía no hay devoluciones.', '📋'); ?>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="tbl">
                        <thead><tr><th>Folio</th><th>Pedido</th><th class="text-right">Monto</th><th>Método</th><th>Motivo</th><th>Cajero</th><th>Fecha</th></tr></thead>
                        <tbody>
                        <?php foreach ($historial as $h): ?>
                            <tr>
                                <td class="font-semibold"><?= e($h['folio']) ?></td>
                                <td><?= e($h['orden']) ?></td>
                                <td class="text-right font-semibold text-rose-600"><?= e(formatoMoneda($h['monto'])) ?></td>
                                <td><?= ui_badge_estado($h['metodo_reembolso']) ?></td>
                                <td class="max-w-[14rem] truncate text-stone-600" title="<?= e($h['motivo']) ?>"><?= e($h['motivo']) ?></td>
                                <td><?= e((string) ($h['cajero'] ?? '—')) ?></td>
                                <td class="whitespace-nowrap text-xs"><?= e(date('d/m/Y H:i', strtotime((string) $h['fecha_hora']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php ui_seccion_fin(); ?>
    </div>
</div>
<?php layoutFin(); ?>
