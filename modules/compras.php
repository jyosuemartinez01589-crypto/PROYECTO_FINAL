<?php
// modules/compras.php — Compras a proveedores (admin)
// Una compra nace 'pendiente' (no toca el inventario). Al marcarla 'recibida'
// el trigger trg_compras_au_recibir_stock suma el stock. La compra nueva se
// guarda en UNA transacción: compra + renglones + total (o nada).

require_once __DIR__ . '/../includes/layout.php';

requerirActividad('compras.gestionar');

const COMPRAS_RENGLONES = 5;

$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');
$error = null;
$proveedores = $insumos = $compras = [];

if ($pdo instanceof PDO) {
    $proveedores = seguro(fn() => $pdo->query('SELECT id_proveedor, nombre FROM proveedores ORDER BY nombre')->fetchAll(), [], 'proveedores');
    $insumos     = seguro(fn() => $pdo->query('SELECT id_inventario, nombre, unidad_medida FROM inventario ORDER BY nombre')->fetchAll(), [], 'insumos');
}

$formProveedor = (int) ($_POST['id_proveedor'] ?? 0);
$formRenglones = [];

for ($i = 0; $i < COMPRAS_RENGLONES; $i++) {
    $formRenglones[$i] = [
        'insumo'   => (string) ($_POST['insumo'][$i] ?? ''),
        'cantidad' => (string) ($_POST['cantidad'][$i] ?? ''),
        'precio'   => (string) ($_POST['precio'][$i] ?? ''),
    ];
}

/**
 * Crea la compra completa en una transacción. $renglones: [id_inventario, cantidad, precio].
 * Reintenta si el folio se repite (dos compras al mismo tiempo).
 */
function compras_crear(PDO $pdo, int $idProveedor, int $idEmpleado, array $renglones): string
{
    $ultimo = null;
    $prefijo = 'C-' . date('Y') . '-';

    for ($intento = 1; $intento <= 3; $intento++) {
        try {
            $pdo->beginTransaction();

            $st = $pdo->prepare(
                "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(folio, '-', -1) AS UNSIGNED)), 0) + 1
                   FROM compras WHERE folio LIKE :p"
            );
            $st->execute([':p' => $prefijo . '%']);
            $folio = $prefijo . str_pad((string) (int) $st->fetchColumn(), 4, '0', STR_PAD_LEFT);

            $pdo->prepare(
                "INSERT INTO compras (folio, id_proveedor, id_empleado, estado, total)
                 VALUES (:f, :p, :e, 'pendiente', 0)"
            )->execute([':f' => $folio, ':p' => $idProveedor, ':e' => $idEmpleado]);
            $idCompra = (int) $pdo->lastInsertId();

            // El subtotal se calcula en SQL con DECIMAL para cumplir exacto el CHECK de la tabla
            // (subtotal = ROUND(cantidad * precio_unitario, 2)). Cada :parametro se usa una sola vez.
            $det = $pdo->prepare(
                'INSERT INTO detalle_compras (id_compra, id_inventario, cantidad, precio_unitario, subtotal)
                 VALUES (:c, :i, :cant, :precio, ROUND(CAST(:cant2 AS DECIMAL(10,3)) * CAST(:precio2 AS DECIMAL(10,2)), 2))'
            );

            foreach ($renglones as [$idInsumo, $cantidad, $precio]) {
                $det->execute([
                    ':c'       => $idCompra,
                    ':i'       => $idInsumo,
                    ':cant'    => $cantidad,
                    ':precio'  => $precio,
                    ':cant2'   => $cantidad,
                    ':precio2' => $precio,
                ]);
            }

            $pdo->prepare(
                'UPDATE compras
                    SET total = (SELECT COALESCE(SUM(subtotal), 0) FROM detalle_compras WHERE id_compra = :c1)
                  WHERE id_compra = :c2'
            )->execute([':c1' => $idCompra, ':c2' => $idCompra]);

            $pdo->commit();

            return $folio;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $ultimo = $e;

            if (!($e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1062)) {
                throw $e;
            }
        }
    }

    throw $ultimo ?? new RuntimeException('No se pudo crear la compra.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = (string) ($_POST['accion'] ?? '');

    try {
        if (!csrfValido($_POST['csrf'] ?? null)) {
            throw new RuntimeException('La sesión del formulario expiró. Intenta de nuevo.');
        }

        if (!$pdo instanceof PDO) {
            throw new RuntimeException('No hay conexión con la base de datos.');
        }

        if ($accion === 'recibir' || $accion === 'cancelar') {
            $idCompra = (int) ($_POST['id_compra'] ?? 0);
            $nuevo = $accion === 'recibir' ? 'recibida' : 'cancelada';

            $st = $pdo->prepare("UPDATE compras SET estado = :n WHERE id_compra = :id AND estado = 'pendiente'");
            $st->execute([':n' => $nuevo, ':id' => $idCompra]);

            if ($st->rowCount() > 0) {
                setFlash('success', $accion === 'recibir'
                    ? 'Compra recibida: el inventario ya se actualizó.'
                    : 'Compra cancelada. El inventario no cambió.');
            } else {
                setFlash('warning', 'La compra ya no está pendiente.');
            }

            redirect('index.php?mod=compras');
        }

        if ($accion === 'nueva') {
            $idEmpleado = idEmpleadoActual();

            if ($idEmpleado <= 0) {
                throw new RuntimeException('Tu usuario no está ligado a un empleado.');
            }

            if (!in_array((string) $formProveedor, array_map('strval', array_column($proveedores, 'id_proveedor')), true)) {
                throw new RuntimeException('Elige un proveedor.');
            }

            $idsValidos = array_map('strval', array_column($insumos, 'id_inventario'));
            $renglones = [];
            $vistos = [];

            foreach ($formRenglones as $n => $r) {
                if ($r['insumo'] === '' && trim($r['cantidad']) === '' && trim($r['precio']) === '') {
                    continue;
                }

                $num = $n + 1;

                if (!in_array($r['insumo'], $idsValidos, true)) {
                    throw new RuntimeException('Renglón ' . $num . ': elige un insumo.');
                }

                if (isset($vistos[$r['insumo']])) {
                    throw new RuntimeException('Renglón ' . $num . ': ese insumo ya está en la compra; suma las cantidades en un solo renglón.');
                }

                $vistos[$r['insumo']] = true;
                $cant = trim($r['cantidad']);

                if (!preg_match('/^\d+(\.\d{1,3})?$/', $cant) || (float) $cant <= 0 || (float) $cant > 9999999.999) {
                    throw new RuntimeException('Renglón ' . $num . ': la cantidad debe ser mayor que 0 (hasta 3 decimales).');
                }

                $precio = ui_monto($r['precio'], 99999999.99);

                if ($precio === null) {
                    throw new RuntimeException('Renglón ' . $num . ': el precio unitario debe ser mayor que 0 (hasta 2 decimales).');
                }

                $renglones[] = [(int) $r['insumo'], number_format((float) $cant, 3, '.', ''), $precio];
            }

            if ($renglones === []) {
                throw new RuntimeException('Agrega al menos un renglón a la compra.');
            }

            $folio = compras_crear($pdo, $formProveedor, $idEmpleado, $renglones);
            setFlash('success', 'Compra ' . $folio . ' registrada como pendiente. Márcala como recibida cuando llegue la mercancía.');
            redirect('index.php?mod=compras');
        }
    } catch (Throwable $e) {
        $error = ui_error_usuario($e, 'No se pudo completar la operación.');
    }
}

if ($pdo instanceof PDO) {
    $compras = seguro(fn() => $pdo->query(
        "SELECT c.id_compra, c.folio, c.estado, c.fecha_compra, c.fecha_recepcion, c.total,
                p.nombre AS proveedor,
                (SELECT GROUP_CONCAT(i.nombre ORDER BY i.nombre SEPARATOR ', ')
                   FROM detalle_compras d JOIN inventario i ON i.id_inventario = d.id_inventario
                  WHERE d.id_compra = c.id_compra) AS insumos
           FROM compras c
           JOIN proveedores p ON p.id_proveedor = c.id_proveedor
          ORDER BY (c.estado = 'pendiente') DESC, c.fecha_compra DESC
          LIMIT 40"
    )->fetchAll(), [], 'compras');
}

layoutInicio('Compras', 'Pide insumos a tus proveedores y recíbelos para sumar el inventario');
?>
<?php if ($error !== null): ?>
    <div class="mb-6 flex items-start gap-3 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700"><span>⛔</span><span><?= e($error) ?></span></div>
<?php endif; ?>

<div class="grid gap-6 xl:grid-cols-3">
    <div class="xl:col-span-1">
        <?php ui_seccion('Nueva compra', 'Hasta ' . COMPRAS_RENGLONES . ' insumos por compra'); ?>
            <form method="POST" class="space-y-3 p-5" id="form-compra">
                <?= csrfCampo() ?>
                <input type="hidden" name="accion" value="nueva">
                <div>
                    <label class="label" for="id_proveedor">Proveedor *</label>
                    <select id="id_proveedor" name="id_proveedor" required class="input">
                        <option value="">Elige un proveedor…</option>
                        <?php foreach ($proveedores as $p): ?>
                            <option value="<?= (int) $p['id_proveedor'] ?>" <?= $formProveedor === (int) $p['id_proveedor'] ? 'selected' : '' ?>><?= e($p['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="space-y-2">
                    <?php for ($i = 0; $i < COMPRAS_RENGLONES; $i++): ?>
                        <div class="rounded-xl border border-stone-200 p-2">
                            <select name="insumo[<?= $i ?>]" class="input mb-2" aria-label="Insumo <?= $i + 1 ?>">
                                <option value="">Insumo <?= $i + 1 ?>…</option>
                                <?php foreach ($insumos as $ins): ?>
                                    <option value="<?= (int) $ins['id_inventario'] ?>" <?= $formRenglones[$i]['insumo'] === (string) $ins['id_inventario'] ? 'selected' : '' ?>>
                                        <?= e($ins['nombre']) ?> (<?= e($ins['unidad_medida']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="grid grid-cols-2 gap-2">
                                <input name="cantidad[<?= $i ?>]" type="number" step="0.001" min="0.001" class="input js-cant" placeholder="Cantidad"
                                       value="<?= e($formRenglones[$i]['cantidad']) ?>" aria-label="Cantidad <?= $i + 1 ?>">
                                <input name="precio[<?= $i ?>]" type="number" step="0.01" min="0.01" class="input js-precio" placeholder="Precio unit."
                                       value="<?= e($formRenglones[$i]['precio']) ?>" aria-label="Precio unitario <?= $i + 1 ?>">
                            </div>
                        </div>
                    <?php endfor; ?>
                </div>

                <p class="flex items-baseline justify-between border-t border-stone-200 pt-3 text-sm">
                    <span class="font-bold text-stone-900">Total de la compra</span>
                    <span class="text-xl font-extrabold text-brand-700" id="total-compra">$0.00</span>
                </p>
                <button type="submit" class="btn btn-primary w-full">Registrar compra</button>
            </form>
            <script>
                (function () {
                    var f = document.getElementById('form-compra');
                    var out = document.getElementById('total-compra');
                    if (!f || !out) { return; }
                    function calc() {
                        var c = f.querySelectorAll('.js-cant'), p = f.querySelectorAll('.js-precio'), t = 0;
                        for (var i = 0; i < c.length; i++) { t += (parseFloat(c[i].value) || 0) * (parseFloat(p[i].value) || 0); }
                        out.textContent = '$' + t.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                    }
                    f.addEventListener('input', calc);
                    calc();
                })();
            </script>
        <?php ui_seccion_fin(); ?>
    </div>

    <div class="xl:col-span-2">
        <?php ui_seccion('Compras', 'Las pendientes primero'); ?>
            <?php if ($compras === []): ?>
                <?php ui_vacio('Todavía no hay compras registradas.', '📦'); ?>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="tbl">
                        <thead><tr><th>Folio</th><th>Proveedor / insumos</th><th>Estado</th><th>Fecha</th><th class="text-right">Total</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($compras as $c): ?>
                            <tr>
                                <td class="font-semibold"><?= e($c['folio']) ?></td>
                                <td><?= e($c['proveedor']) ?>
                                    <span class="block max-w-[16rem] truncate text-xs text-stone-500" title="<?= e((string) ($c['insumos'] ?? '')) ?>"><?= e((string) ($c['insumos'] ?? '—')) ?></span>
                                </td>
                                <td><?= ui_badge_estado($c['estado']) ?></td>
                                <td class="whitespace-nowrap text-xs"><?= e(date('d/m/Y', strtotime((string) ($c['fecha_recepcion'] ?? $c['fecha_compra'])))) ?></td>
                                <td class="text-right font-semibold"><?= e(formatoMoneda($c['total'])) ?></td>
                                <td class="whitespace-nowrap text-right">
                                    <?php if ($c['estado'] === 'pendiente'): ?>
                                        <form method="POST" class="inline">
                                            <?= csrfCampo() ?>
                                            <input type="hidden" name="id_compra" value="<?= (int) $c['id_compra'] ?>">
                                            <button name="accion" value="recibir" class="btn btn-ok btn-sm"
                                                    onclick="return confirm('¿Marcar como recibida? Se sumará al inventario.');">Recibir</button>
                                            <button name="accion" value="cancelar" class="btn btn-ghost btn-sm"
                                                    onclick="return confirm('¿Cancelar esta compra?');">Cancelar</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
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
