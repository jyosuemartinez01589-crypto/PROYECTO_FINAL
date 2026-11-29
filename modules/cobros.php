<?php
// modules/cobros.php — Cobros en caja (cajero)
// Cobra los pedidos del local y las entregas en línea (el cliente ya eligió
// su forma de pago; aquí se cobra al entregar). Exige un corte de caja abierto.
// También permite cancelar pedidos que todavía no se cobran.

require_once __DIR__ . '/../includes/layout.php';

requerirActividad('cobros.registrar');

const COBROS_METODOS = ['efectivo', 'tarjeta', 'transferencia'];

$idEmpleado = idEmpleadoActual();
$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');

/** Corte abierto de esta persona (o null). */
function cobros_corte_abierto(PDO $pdo, int $idEmpleado): ?array
{
    $st = $pdo->prepare(
        'SELECT id_corte_caja, fecha_apertura, fondo_inicial
           FROM cortes_caja
          WHERE id_empleado = :e AND fecha_cierre IS NULL
          ORDER BY fecha_apertura DESC LIMIT 1'
    );
    $st->execute([':e' => $idEmpleado]);

    return $st->fetch() ?: null;
}

/* ------------------------------------------------------------------ */
/* Acciones (POST + CSRF + redirección)                                */
/* ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValido($_POST['csrf'] ?? null)) {
        setFlash('warning', 'La sesión del formulario expiró. Intenta de nuevo.');
        redirect('index.php?mod=cobros');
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

        if ($accion === 'cobrar') {
            if (cobros_corte_abierto($pdo, $idEmpleado) === null) {
                throw new RuntimeException('Abre un corte de caja antes de cobrar.');
            }

            $metodo = (string) ($_POST['metodo'] ?? '');
            $monto  = ui_monto($_POST['monto'] ?? '');

            if (!in_array($metodo, COBROS_METODOS, true)) {
                throw new RuntimeException('Elige un método de pago.');
            }

            if ($monto === null) {
                throw new RuntimeException('Escribe un monto válido (mayor que 0, hasta 2 decimales).');
            }

            $pdo->prepare('CALL sp_registrar_pago(:o, :m, :monto, :e, @saldo, @folio)')->execute([
                ':o'     => $idOrden,
                ':m'     => $metodo,
                ':monto' => $monto,
                ':e'     => $idEmpleado,
            ]);
            $r = $pdo->query('SELECT @saldo AS saldo, @folio AS folio')->fetch();

            if (!empty($r['folio'])) {
                setFlash('success', 'Cobro registrado. Se generó la venta ' . $r['folio'] . '.');
            } else {
                setFlash('success', 'Pago registrado. Saldo pendiente: ' . formatoMoneda((float) ($r['saldo'] ?? 0)) . '.');
            }
        } elseif ($accion === 'cancelar') {
            if (!puede('ordenes.cancelar')) {
                throw new RuntimeException('Tu rol no puede cancelar pedidos.');
            }

            $pdo->prepare('CALL sp_cancelar_orden(:id, :emp, :motivo, :propias)')->execute([
                ':id'      => $idOrden,
                ':emp'     => $idEmpleado,
                ':motivo'  => mb_substr(trim((string) ($_POST['motivo'] ?? '')), 0, 200),
                ':propias' => puede('ordenes.cancelar_todas') ? 0 : 1,
            ]);
            setFlash('success', 'Pedido cancelado. Los ingredientes regresaron al inventario.');
        } elseif ($accion === 'entregar') {
            $st = $pdo->prepare("UPDATE ordenes SET estado = 'entregado' WHERE id_orden = :id AND estado = 'listo'");
            $st->execute([':id' => $idOrden]);
            setFlash(
                $st->rowCount() > 0 ? 'success' : 'warning',
                $st->rowCount() > 0 ? 'Pedido marcado como entregado.' : 'El pedido no está en estado "listo".'
            );
        }
    } catch (Throwable $e) {
        setFlash('error', ui_error_usuario($e, 'No se pudo completar la operación.'));
    }

    redirect('index.php?mod=cobros');
}

/* ------------------------------------------------------------------ */
/* Datos                                                               */
/* ------------------------------------------------------------------ */
$corte = null;
$locales = $enLinea = [];

if ($pdo instanceof PDO) {
    $corte = seguro(fn() => cobros_corte_abierto($pdo, $idEmpleado), null, 'corte de caja');

    $filas = seguro(fn() => $pdo->query(
        "SELECT o.id_orden, o.folio, o.tipo_orden, o.estado, o.total, o.fecha_hora,
                COALESCE((SELECT SUM(p.monto) FROM pagos p WHERE p.id_orden = o.id_orden), 0) AS pagado,
                m.numero AS mesa, c.nombre AS cliente, e.nombre AS tomado_por,
                pl.metodo_pago AS metodo_elegido, pl.direccion_envio,
                (SELECT GROUP_CONCAT(CONCAT(d.cantidad, ' x ', pr.nombre) ORDER BY pr.nombre SEPARATOR ', ')
                   FROM detalle_ordenes d
                   JOIN platillos pr ON pr.id_platillo = d.id_platillo
                  WHERE d.id_orden = o.id_orden) AS resumen
           FROM ordenes o
           LEFT JOIN pedidos_locales  pll ON pll.id_orden = o.id_orden
           LEFT JOIN mesas            m   ON m.id_mesa    = pll.id_mesa
           LEFT JOIN pedidos_en_linea pl  ON pl.id_orden  = o.id_orden
           LEFT JOIN clientes         c   ON c.id_cliente = o.id_cliente
           LEFT JOIN empleados        e   ON e.id_empleado = o.id_empleado
          WHERE o.estado <> 'cancelado'
            AND NOT EXISTS (SELECT 1 FROM ventas v WHERE v.id_orden = o.id_orden)
          ORDER BY o.fecha_hora"
    )->fetchAll(), [], 'pedidos por cobrar');

    foreach ($filas as $f) {
        if ($f['tipo_orden'] === 'linea') {
            $enLinea[] = $f;
        } else {
            $locales[] = $f;
        }
    }
}

$puedeCancelar = puede('ordenes.cancelar');

/** Tarjeta de un pedido por cobrar. */
function cobros_tarjeta(array $o, bool $hayCorte, bool $puedeCancelar): void
{
    $saldo = round((float) $o['total'] - (float) $o['pagado'], 2);
    $linea = $o['tipo_orden'] === 'linea';
    // Una entrega en línea se cobra cuando ya está lista o entregada.
    $cobrable = $hayCorte && $saldo > 0 && (!$linea || in_array($o['estado'], ['listo', 'entregado'], true));
    $id = (int) $o['id_orden'];
    ?>
    <article class="card flex flex-col p-5">
        <div class="flex items-start justify-between gap-2">
            <div>
                <h3 class="text-base font-bold text-stone-900"><?= e($o['folio']) ?></h3>
                <p class="text-xs text-stone-500">
                    <?php if ($linea): ?>
                        Cliente: <?= e((string) ($o['cliente'] ?? '—')) ?>
                    <?php else: ?>
                        Mesa <?= $o['mesa'] !== null ? (int) $o['mesa'] : '—' ?> · Mesero: <?= e((string) ($o['tomado_por'] ?? '—')) ?>
                    <?php endif; ?>
                    · <?= e(date('d/m H:i', strtotime((string) $o['fecha_hora']))) ?>
                </p>
            </div>
            <?= ui_badge_estado($o['estado']) ?>
        </div>

        <p class="mt-3 text-sm text-stone-700"><?= e((string) ($o['resumen'] ?? '—')) ?></p>

        <?php if ($linea): ?>
            <p class="mt-2 text-xs text-stone-500">📍 <?= e((string) ($o['direccion_envio'] ?? '')) ?></p>
            <p class="mt-1 flex items-center gap-2 text-xs text-stone-500">El cliente eligió pagar con <?= ui_badge_estado((string) $o['metodo_elegido']) ?></p>
        <?php endif; ?>

        <dl class="mt-3 grid grid-cols-3 gap-2 rounded-xl bg-stone-50 p-3 text-center text-xs">
            <div><dt class="text-stone-500">Total</dt><dd class="text-sm font-bold"><?= e(formatoMoneda($o['total'])) ?></dd></div>
            <div><dt class="text-stone-500">Pagado</dt><dd class="text-sm font-bold"><?= e(formatoMoneda($o['pagado'])) ?></dd></div>
            <div><dt class="text-stone-500">Saldo</dt><dd class="text-sm font-extrabold text-brand-700"><?= e(formatoMoneda($saldo)) ?></dd></div>
        </dl>

        <?php if ($o['estado'] === 'listo'): ?>
            <form method="POST" class="mt-3">
                <?= csrfCampo() ?>
                <input type="hidden" name="accion" value="entregar">
                <input type="hidden" name="id_orden" value="<?= $id ?>">
                <button type="submit" class="btn btn-ghost btn-sm w-full">📦 Marcar entregado</button>
            </form>
        <?php endif; ?>

        <?php if ($cobrable): ?>
            <details class="mt-3 rounded-xl border border-emerald-200 bg-emerald-50/60 p-3">
                <summary class="cursor-pointer text-sm font-semibold text-emerald-800">💵 Cobrar</summary>
                <form method="POST" class="mt-3 space-y-2">
                    <?= csrfCampo() ?>
                    <input type="hidden" name="accion" value="cobrar">
                    <input type="hidden" name="id_orden" value="<?= $id ?>">
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="label" for="metodo-<?= $id ?>">Método</label>
                            <select id="metodo-<?= $id ?>" name="metodo" class="input">
                                <?php foreach (COBROS_METODOS as $m): ?>
                                    <option value="<?= e($m) ?>" <?= ($o['metodo_elegido'] ?? 'efectivo') === $m ? 'selected' : '' ?>><?= e(ucfirst($m)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="label" for="monto-<?= $id ?>">Monto</label>
                            <input id="monto-<?= $id ?>" name="monto" type="number" step="0.01" min="0.01"
                                   max="<?= e(number_format($saldo, 2, '.', '')) ?>"
                                   value="<?= e(number_format($saldo, 2, '.', '')) ?>" required class="input">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-ok btn-sm w-full">Registrar cobro</button>
                </form>
            </details>
        <?php elseif ($saldo > 0 && !$hayCorte): ?>
            <p class="mt-3 text-xs text-amber-700">Abre tu corte de caja para poder cobrar.</p>
        <?php elseif ($saldo > 0 && $linea): ?>
            <p class="mt-3 text-xs text-stone-500">Se cobra al entregar, cuando cocina lo marque como listo.</p>
        <?php endif; ?>

        <?php if ($puedeCancelar && (float) $o['pagado'] <= 0): ?>
            <details class="mt-3 rounded-xl border border-rose-200 bg-rose-50/60 p-3">
                <summary class="cursor-pointer text-sm font-semibold text-rose-700">Cancelar pedido</summary>
                <form method="POST" class="mt-3 space-y-2">
                    <?= csrfCampo() ?>
                    <input type="hidden" name="accion" value="cancelar">
                    <input type="hidden" name="id_orden" value="<?= $id ?>">
                    <label class="label" for="cm-<?= $id ?>">Motivo</label>
                    <input id="cm-<?= $id ?>" name="motivo" required minlength="3" maxlength="200" class="input" placeholder="Ej. El cliente ya no lo quiso">
                    <button type="submit" class="btn btn-danger btn-sm"
                            onclick="return confirm('¿Cancelar este pedido?');">Confirmar cancelación</button>
                </form>
            </details>
        <?php endif; ?>
    </article>
    <?php
}

layoutInicio('Cobros', 'Cobra los pedidos del local y las entregas en línea');
?>
<?php if ($corte === null): ?>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
        <span>⚠️ No tienes un corte de caja abierto. Ábrelo para poder registrar cobros.</span>
        <?php if (puedeAcceder('corte_caja')): ?>
            <a href="index.php?mod=corte_caja" class="btn btn-primary btn-sm">Abrir corte de caja</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="mb-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
        🧮 Corte abierto desde <?= e(date('d/m H:i', strtotime((string) $corte['fecha_apertura']))) ?>
        · fondo inicial <?= e(formatoMoneda($corte['fondo_inicial'])) ?>
    </div>
<?php endif; ?>

<h2 class="mb-3 text-sm font-bold text-stone-900">🍽️ Local <span class="ml-1 rounded-full bg-stone-200 px-2 py-0.5 text-xs"><?= count($locales) ?></span></h2>
<?php if ($locales === []): ?>
    <div class="card mb-8"><?php ui_vacio('No hay pedidos del local por cobrar.', '✅'); ?></div>
<?php else: ?>
    <div class="mb-8 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <?php foreach ($locales as $o) { cobros_tarjeta($o, $corte !== null, $puedeCancelar); } ?>
    </div>
<?php endif; ?>

<h2 class="mb-3 text-sm font-bold text-stone-900">🛵 En línea <span class="ml-1 rounded-full bg-violet-100 px-2 py-0.5 text-xs text-violet-800"><?= count($enLinea) ?></span>
    <span class="ml-2 text-xs font-normal text-stone-500">se cobran al entregar</span></h2>
<?php if ($enLinea === []): ?>
    <div class="card"><?php ui_vacio('No hay entregas en línea por cobrar.', '🛵'); ?></div>
<?php else: ?>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <?php foreach ($enLinea as $o) { cobros_tarjeta($o, $corte !== null, $puedeCancelar); } ?>
    </div>
<?php endif; ?>
<?php layoutFin(); ?>
