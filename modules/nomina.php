<?php
// modules/nomina.php — Pago de empleados (admin)
// Registra cada pago de nómina; alimenta el reporte de finanzas.

require_once __DIR__ . '/../includes/layout.php';

requerirActividad('nomina.registrar');

$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');
$error = null;
$empleados = $pagos = [];

if ($pdo instanceof PDO) {
    $empleados = seguro(fn() => $pdo->query(
        'SELECT id_empleado, nombre, puesto, salario FROM empleados WHERE activo = 1 ORDER BY nombre'
    )->fetchAll(), [], 'empleados');
}

$form = [
    'id_empleado'    => '',
    'periodo_inicio' => date('Y-m-01'),
    'periodo_fin'    => date('Y-m-15'),
    'monto'          => '',
    'fecha_pago'     => date('Y-m-d'),
    'observaciones'  => '',
];

/** Valida una fecha YYYY-MM-DD. */
function nomina_fecha(string $f): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $f);

    return $d !== false && $d->format('Y-m-d') === $f;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $k => $_) {
        $form[$k] = trim((string) ($_POST[$k] ?? ''));
    }

    try {
        if (!csrfValido($_POST['csrf'] ?? null)) {
            throw new RuntimeException('La sesión del formulario expiró. Intenta de nuevo.');
        }

        if (!$pdo instanceof PDO) {
            throw new RuntimeException('No hay conexión con la base de datos.');
        }

        $idEmp = (int) $form['id_empleado'];

        if (!in_array((string) $idEmp, array_map('strval', array_column($empleados, 'id_empleado')), true)) {
            throw new RuntimeException('Elige un empleado activo.');
        }

        foreach (['periodo_inicio', 'periodo_fin', 'fecha_pago'] as $campo) {
            if (!nomina_fecha($form[$campo])) {
                throw new RuntimeException('Revisa las fechas del pago.');
            }
        }

        if ($form['periodo_fin'] < $form['periodo_inicio']) {
            throw new RuntimeException('El fin del periodo no puede ser anterior al inicio.');
        }

        $monto = ui_monto($form['monto']);

        if ($monto === null) {
            throw new RuntimeException('El monto debe ser mayor que 0 (hasta 2 decimales).');
        }

        if (mb_strlen($form['observaciones']) > 200) {
            throw new RuntimeException('Las observaciones admiten hasta 200 caracteres.');
        }

        $pdo->prepare(
            'INSERT INTO pagos_nomina (id_empleado, periodo_inicio, periodo_fin, monto, fecha_pago, registrado_por, observaciones)
             VALUES (:emp, :ini, :fin, :monto, :pago, :reg, :obs)'
        )->execute([
            ':emp'   => $idEmp,
            ':ini'   => $form['periodo_inicio'],
            ':fin'   => $form['periodo_fin'],
            ':monto' => $monto,
            ':pago'  => $form['fecha_pago'],
            ':reg'   => idEmpleadoActual() > 0 ? idEmpleadoActual() : null,
            ':obs'   => $form['observaciones'] !== '' ? $form['observaciones'] : null,
        ]);

        setFlash('success', 'Pago de nómina registrado por ' . formatoMoneda((float) $monto) . '.');
        redirect('index.php?mod=nomina');
    } catch (Throwable $e) {
        $error = ui_error_usuario($e, 'No se pudo guardar el pago.');
    }
}

if ($pdo instanceof PDO) {
    $pagos = seguro(fn() => $pdo->query(
        'SELECT pn.fecha_pago, pn.periodo_inicio, pn.periodo_fin, pn.monto, pn.observaciones,
                e.nombre, e.puesto
           FROM pagos_nomina pn
           JOIN empleados e ON e.id_empleado = pn.id_empleado
          ORDER BY pn.fecha_pago DESC, pn.id_pago_nomina DESC
          LIMIT 50'
    )->fetchAll(), [], 'pagos de nómina');
}

layoutInicio('Pago de empleados', 'Registra los pagos de nómina del personal');
?>
<?php if ($error !== null): ?>
    <div class="mb-6 flex items-start gap-3 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700"><span>⛔</span><span><?= e($error) ?></span></div>
<?php endif; ?>

<div class="grid gap-6 xl:grid-cols-3">
    <div class="xl:col-span-1">
        <?php ui_seccion('Registrar pago'); ?>
            <form method="POST" class="space-y-3 p-5">
                <?= csrfCampo() ?>
                <div>
                    <label class="label" for="id_empleado">Empleado *</label>
                    <select id="id_empleado" name="id_empleado" required class="input">
                        <option value="">Elige un empleado…</option>
                        <?php foreach ($empleados as $emp): ?>
                            <option value="<?= (int) $emp['id_empleado'] ?>"
                                    data-salario="<?= $emp['salario'] !== null ? e(number_format((float) $emp['salario'], 2, '.', '')) : '' ?>"
                                    <?= (string) $form['id_empleado'] === (string) $emp['id_empleado'] ? 'selected' : '' ?>>
                                <?= e($emp['nombre']) ?> — <?= e((string) ($emp['puesto'] ?? '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label" for="periodo_inicio">Periodo del</label>
                        <input id="periodo_inicio" name="periodo_inicio" type="date" required class="input" value="<?= e($form['periodo_inicio']) ?>">
                    </div>
                    <div>
                        <label class="label" for="periodo_fin">al</label>
                        <input id="periodo_fin" name="periodo_fin" type="date" required class="input" value="<?= e($form['periodo_fin']) ?>">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label" for="monto">Monto *</label>
                        <input id="monto" name="monto" type="number" step="0.01" min="0.01" required class="input" value="<?= e($form['monto']) ?>">
                        <p class="mt-1 text-[11px] text-stone-500" id="sugerencia"></p>
                    </div>
                    <div>
                        <label class="label" for="fecha_pago">Fecha de pago *</label>
                        <input id="fecha_pago" name="fecha_pago" type="date" required class="input" value="<?= e($form['fecha_pago']) ?>">
                    </div>
                </div>
                <div>
                    <label class="label" for="observaciones">Observaciones</label>
                    <input id="observaciones" name="observaciones" maxlength="200" class="input" value="<?= e($form['observaciones']) ?>">
                </div>
                <button type="submit" class="btn btn-primary w-full">Registrar pago</button>
            </form>
            <script>
                (function () {
                    var sel = document.getElementById('id_empleado');
                    var monto = document.getElementById('monto');
                    var nota = document.getElementById('sugerencia');
                    if (!sel || !monto) { return; }
                    sel.addEventListener('change', function () {
                        var op = sel.options[sel.selectedIndex];
                        var sal = op ? parseFloat(op.getAttribute('data-salario')) : NaN;
                        if (!isNaN(sal) && sal > 0) {
                            var mitad = (sal / 2).toFixed(2);
                            if (monto.value === '') { monto.value = mitad; }
                            if (nota) { nota.textContent = 'Sugerido: pago quincenal (salario / 2) = $' + mitad; }
                        } else if (nota) { nota.textContent = ''; }
                    });
                })();
            </script>
        <?php ui_seccion_fin(); ?>
    </div>

    <div class="xl:col-span-2">
        <?php ui_seccion('Últimos pagos', 'Los 50 más recientes'); ?>
            <?php if ($pagos === []): ?>
                <?php ui_vacio('Todavía no hay pagos de nómina.', '👥'); ?>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="tbl">
                        <thead><tr><th>Pagado</th><th>Empleado</th><th>Periodo</th><th class="text-right">Monto</th></tr></thead>
                        <tbody>
                        <?php foreach ($pagos as $p): ?>
                            <tr>
                                <td class="whitespace-nowrap text-xs"><?= e(date('d/m/Y', strtotime((string) $p['fecha_pago']))) ?></td>
                                <td class="font-medium"><?= e($p['nombre']) ?> <span class="block text-xs font-normal text-stone-500"><?= e((string) ($p['puesto'] ?? '')) ?></span></td>
                                <td class="whitespace-nowrap text-xs text-stone-600">
                                    <?= e(date('d/m', strtotime((string) $p['periodo_inicio']))) ?> – <?= e(date('d/m/Y', strtotime((string) $p['periodo_fin']))) ?>
                                </td>
                                <td class="text-right font-semibold"><?= e(formatoMoneda($p['monto'])) ?></td>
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
