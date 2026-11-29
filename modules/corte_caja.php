<?php
// modules/corte_caja.php — Corte de caja (cajero)
// Abre el corte con un fondo inicial y lo cierra contando el efectivo.
// Los totales salen SOLO de los cobros y devoluciones de esta persona desde
// que abrió el corte (pagos.id_empleado / devoluciones.id_empleado).

require_once __DIR__ . '/../includes/layout.php';

requerirActividad('corte.hacer');

$idEmpleado = idEmpleadoActual();
$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');

function corte_abierto(PDO $pdo, int $idEmpleado): ?array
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
        redirect('index.php?mod=corte_caja');
    }

    $accion = (string) ($_POST['accion'] ?? '');

    try {
        if (!$pdo instanceof PDO) {
            throw new RuntimeException('No hay conexión con la base de datos.');
        }

        if ($accion === 'abrir') {
            $fondoTxt = trim((string) ($_POST['fondo'] ?? ''));

            if ($fondoTxt === '' || !preg_match('/^\d+(\.\d{1,2})?$/', $fondoTxt) || (float) $fondoTxt > 99999999.99) {
                throw new RuntimeException('El fondo inicial debe ser un monto válido (puede ser 0).');
            }

            $pdo->prepare('CALL sp_abrir_corte_caja(:e, :f, @corte)')->execute([
                ':e' => $idEmpleado,
                ':f' => number_format((float) $fondoTxt, 2, '.', ''),
            ]);
            setFlash('success', 'Corte de caja abierto. Ya puedes cobrar.');
        } elseif ($accion === 'cerrar') {
            $abierto = corte_abierto($pdo, $idEmpleado);

            if ($abierto === null) {
                throw new RuntimeException('No tienes un corte abierto.');
            }

            $contadoTxt = trim((string) ($_POST['contado'] ?? ''));

            if ($contadoTxt === '' || !preg_match('/^\d+(\.\d{1,2})?$/', $contadoTxt) || (float) $contadoTxt > 99999999.99) {
                throw new RuntimeException('Escribe el efectivo contado (puede ser 0).');
            }

            $pdo->prepare('CALL sp_cerrar_corte_caja(:id, :contado, :obs, @esperado, @dif)')->execute([
                ':id'      => (int) $abierto['id_corte_caja'],
                ':contado' => number_format((float) $contadoTxt, 2, '.', ''),
                ':obs'     => mb_substr(trim((string) ($_POST['observaciones'] ?? '')), 0, 500) ?: null,
            ]);
            $r = $pdo->query('SELECT @esperado AS esperado, @dif AS dif')->fetch();
            $dif = (float) ($r['dif'] ?? 0);

            if (abs($dif) < 0.005) {
                $msg = 'Corte cerrado. La caja cuadra: esperado ' . formatoMoneda((float) $r['esperado']) . '.';
            } elseif ($dif < 0) {
                $msg = 'Corte cerrado con FALTANTE de ' . formatoMoneda(abs($dif)) . ' (esperado ' . formatoMoneda((float) $r['esperado']) . ').';
            } else {
                $msg = 'Corte cerrado con SOBRANTE de ' . formatoMoneda($dif) . ' (esperado ' . formatoMoneda((float) $r['esperado']) . ').';
            }

            setFlash(abs($dif) < 0.005 ? 'success' : 'warning', $msg);
        }
    } catch (Throwable $e) {
        setFlash('error', ui_error_usuario($e, 'No se pudo completar el corte de caja.'));
    }

    redirect('index.php?mod=corte_caja');
}

/* ------------------------------------------------------------------ */
/* Datos                                                               */
/* ------------------------------------------------------------------ */
$corte = null;
$porMetodo = ['efectivo' => ['n' => 0, 'total' => 0.0], 'tarjeta' => ['n' => 0, 'total' => 0.0], 'transferencia' => ['n' => 0, 'total' => 0.0]];
$devEfectivo = 0.0;
$historial = [];

if ($pdo instanceof PDO) {
    $corte = seguro(fn() => corte_abierto($pdo, $idEmpleado), null, 'corte abierto');

    if ($corte !== null) {
        $filas = seguro(function () use ($pdo, $idEmpleado, $corte) {
            $st = $pdo->prepare(
                'SELECT metodo_pago, COUNT(*) AS n, COALESCE(SUM(monto), 0) AS total
                   FROM pagos
                  WHERE id_empleado = :e AND fecha_hora >= :ap
                  GROUP BY metodo_pago'
            );
            $st->execute([':e' => $idEmpleado, ':ap' => $corte['fecha_apertura']]);

            return $st->fetchAll();
        }, [], 'cobros del corte');

        foreach ($filas as $f) {
            $porMetodo[$f['metodo_pago']] = ['n' => (int) $f['n'], 'total' => (float) $f['total']];
        }

        $devEfectivo = (float) seguro(function () use ($pdo, $idEmpleado, $corte) {
            $st = $pdo->prepare(
                "SELECT COALESCE(SUM(monto), 0)
                   FROM devoluciones
                  WHERE id_empleado = :e AND metodo_reembolso = 'efectivo' AND fecha_hora >= :ap"
            );
            $st->execute([':e' => $idEmpleado, ':ap' => $corte['fecha_apertura']]);

            return $st->fetchColumn();
        }, 0, 'devoluciones del corte');
    }

    $historial = seguro(function () use ($pdo, $idEmpleado) {
        $st = $pdo->prepare(
            'SELECT id_corte_caja, fecha_apertura, fecha_cierre, fondo_inicial, total_ventas,
                    devoluciones_efectivo, efectivo_esperado, efectivo_contado, diferencia, observaciones
               FROM cortes_caja
              WHERE id_empleado = :e AND fecha_cierre IS NOT NULL
              ORDER BY fecha_apertura DESC
              LIMIT 15'
        );
        $st->execute([':e' => $idEmpleado]);

        return $st->fetchAll();
    }, [], 'historial de cortes');
}

$totalCobrado = $porMetodo['efectivo']['total'] + $porMetodo['tarjeta']['total'] + $porMetodo['transferencia']['total'];
$efectivoEsperado = $corte !== null
    ? max(0.0, (float) $corte['fondo_inicial'] + $porMetodo['efectivo']['total'] - $devEfectivo)
    : 0.0;

layoutInicio('Corte de caja', 'Abre tu caja, cobra y cuenta el efectivo al cerrar');
?>
<?php if ($corte === null): ?>
    <div class="mx-auto mb-8 max-w-lg">
        <div class="card p-6">
            <div class="mb-4 flex items-center gap-3">
                <span class="grid h-12 w-12 place-items-center rounded-xl bg-brand-50 text-2xl">🧮</span>
                <div>
                    <h2 class="text-base font-bold text-stone-900">Abrir corte de caja</h2>
                    <p class="text-xs text-stone-500">Cuenta el efectivo con el que arrancas la caja.</p>
                </div>
            </div>
            <form method="POST" class="space-y-3">
                <?= csrfCampo() ?>
                <input type="hidden" name="accion" value="abrir">
                <div>
                    <label class="label" for="fondo">Fondo inicial (efectivo)</label>
                    <input id="fondo" name="fondo" type="number" step="0.01" min="0" value="500.00" required class="input">
                </div>
                <button type="submit" class="btn btn-primary w-full">Abrir caja</button>
            </form>
        </div>
    </div>
<?php else: ?>
    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <?php
        ui_tarjeta('Fondo inicial', formatoMoneda($corte['fondo_inicial']), 'Desde ' . date('d/m H:i', strtotime((string) $corte['fecha_apertura'])), 'text-stone-900', '🧮');
        ui_tarjeta('Efectivo cobrado', formatoMoneda($porMetodo['efectivo']['total']), $porMetodo['efectivo']['n'] . ' cobros', 'text-emerald-700', '💵');
        ui_tarjeta('Devoluciones en efectivo', formatoMoneda($devEfectivo), 'Salieron del cajón', $devEfectivo > 0 ? 'text-rose-600' : 'text-stone-900', '↩️');
        ui_tarjeta('Efectivo esperado', formatoMoneda($efectivoEsperado), 'Fondo + efectivo − devoluciones', 'text-brand-700', '🎯');
        ?>
    </div>

    <div class="mb-8 grid gap-6 lg:grid-cols-2">
        <?php ui_seccion('Cobros desde la apertura', 'Total cobrado: ' . formatoMoneda($totalCobrado)); ?>
            <ul class="divide-y divide-stone-100 text-sm">
                <?php foreach ($porMetodo as $metodo => $d): ?>
                    <li class="flex items-center justify-between px-5 py-3">
                        <span class="flex items-center gap-2"><?= ui_badge_estado($metodo) ?> <span class="text-stone-400">(<?= (int) $d['n'] ?>)</span></span>
                        <span class="font-semibold"><?= e(formatoMoneda($d['total'])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php ui_seccion_fin(); ?>

        <?php ui_seccion('Cerrar corte', 'Cuenta el efectivo que hay en la caja'); ?>
            <form method="POST" class="space-y-3 p-5"
                  onsubmit="return confirm('¿Cerrar el corte de caja? Ya no podrás cobrar hasta abrir otro.');">
                <?= csrfCampo() ?>
                <input type="hidden" name="accion" value="cerrar">
                <div>
                    <label class="label" for="contado">Efectivo contado</label>
                    <input id="contado" name="contado" type="number" step="0.01" min="0" required class="input"
                           placeholder="<?= e(number_format($efectivoEsperado, 2, '.', '')) ?>">
                </div>
                <div>
                    <label class="label" for="observaciones">Observaciones (opcional)</label>
                    <textarea id="observaciones" name="observaciones" rows="2" maxlength="500" class="input"></textarea>
                </div>
                <button type="submit" class="btn btn-dark w-full">Cerrar corte</button>
            </form>
        <?php ui_seccion_fin(); ?>
    </div>
<?php endif; ?>

<?php ui_seccion('Mis últimos cortes', 'Los 15 más recientes'); ?>
<?php if ($historial === []): ?>
    <?php ui_vacio('Todavía no has cerrado cortes.', '🧮'); ?>
<?php else: ?>
    <div class="overflow-x-auto">
        <table class="tbl">
            <thead>
                <tr><th>Apertura</th><th>Cierre</th><th class="text-right">Fondo</th><th class="text-right">Cobrado</th>
                    <th class="text-right">Esperado</th><th class="text-right">Contado</th><th class="text-right">Diferencia</th></tr>
            </thead>
            <tbody>
            <?php foreach ($historial as $h):
                $dif = (float) $h['diferencia']; ?>
                <tr>
                    <td class="whitespace-nowrap text-xs"><?= e(date('d/m/Y H:i', strtotime((string) $h['fecha_apertura']))) ?></td>
                    <td class="whitespace-nowrap text-xs"><?= e(date('d/m/Y H:i', strtotime((string) $h['fecha_cierre']))) ?></td>
                    <td class="text-right"><?= e(formatoMoneda($h['fondo_inicial'])) ?></td>
                    <td class="text-right"><?= e(formatoMoneda($h['total_ventas'])) ?></td>
                    <td class="text-right"><?= e(formatoMoneda($h['efectivo_esperado'])) ?></td>
                    <td class="text-right"><?= e(formatoMoneda($h['efectivo_contado'])) ?></td>
                    <td class="text-right font-semibold <?= abs($dif) < 0.005 ? 'text-emerald-700' : ($dif < 0 ? 'text-rose-600' : 'text-amber-600') ?>">
                        <?= abs($dif) < 0.005 ? 'Cuadra' : ($dif < 0 ? 'Faltante ' : 'Sobrante ') . e(formatoMoneda(abs($dif))) ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php ui_seccion_fin(); ?>
<?php layoutFin(); ?>
