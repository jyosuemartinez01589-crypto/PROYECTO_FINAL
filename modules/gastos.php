<?php
// modules/gastos.php — Gastos generales (admin): renta, servicios, mantenimiento…
// Alimentan el reporte de finanzas y la ganancia neta.

require_once __DIR__ . '/../includes/layout.php';

requerirActividad('gastos.registrar');

const GASTOS_CATEGORIAS = ['renta', 'servicios', 'mantenimiento', 'publicidad', 'impuestos', 'otros'];

$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');
$error = null;
$form = ['concepto' => '', 'categoria' => 'otros', 'monto' => '', 'fecha' => date('Y-m-d'), 'observaciones' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = [
        'concepto'      => trim((string) ($_POST['concepto'] ?? '')),
        'categoria'     => (string) ($_POST['categoria'] ?? ''),
        'monto'         => trim((string) ($_POST['monto'] ?? '')),
        'fecha'         => trim((string) ($_POST['fecha'] ?? '')),
        'observaciones' => trim((string) ($_POST['observaciones'] ?? '')),
    ];

    try {
        if (!csrfValido($_POST['csrf'] ?? null)) {
            throw new RuntimeException('La sesión del formulario expiró. Intenta de nuevo.');
        }

        if (!$pdo instanceof PDO) {
            throw new RuntimeException('No hay conexión con la base de datos.');
        }

        $concepto = $form['concepto'];

        if (mb_strlen($concepto) < 3 || mb_strlen($concepto) > 120) {
            throw new RuntimeException('El concepto debe tener entre 3 y 120 caracteres.');
        }

        if (!in_array($form['categoria'], GASTOS_CATEGORIAS, true)) {
            throw new RuntimeException('Elige una categoría válida.');
        }

        $monto = ui_monto($form['monto']);

        if ($monto === null) {
            throw new RuntimeException('El monto debe ser mayor que 0 (hasta 2 decimales).');
        }

        $f = DateTime::createFromFormat('Y-m-d', $form['fecha']);

        if ($f === false || $f->format('Y-m-d') !== $form['fecha']) {
            throw new RuntimeException('La fecha no es válida.');
        }

        if (mb_strlen($form['observaciones']) > 200) {
            throw new RuntimeException('Las observaciones admiten hasta 200 caracteres.');
        }

        $pdo->prepare(
            'INSERT INTO gastos (concepto, categoria, monto, fecha, id_empleado, observaciones)
             VALUES (:concepto, :categoria, :monto, :fecha, :emp, :obs)'
        )->execute([
            ':concepto'  => $concepto,
            ':categoria' => $form['categoria'],
            ':monto'     => $monto,
            ':fecha'     => $form['fecha'],
            ':emp'       => idEmpleadoActual() > 0 ? idEmpleadoActual() : null,
            ':obs'       => $form['observaciones'] !== '' ? $form['observaciones'] : null,
        ]);

        setFlash('success', 'Gasto registrado: ' . $concepto . ' por ' . formatoMoneda((float) $monto) . '.');
        redirect('index.php?mod=gastos');
    } catch (Throwable $e) {
        $error = ui_error_usuario($e, 'No se pudo guardar el gasto.');
    }
}

$gastos = $meses = [];

if ($pdo instanceof PDO) {
    $gastos = seguro(fn() => $pdo->query(
        'SELECT g.fecha, g.concepto, g.categoria, g.monto, g.observaciones, e.nombre AS registro
           FROM gastos g
           LEFT JOIN empleados e ON e.id_empleado = g.id_empleado
          ORDER BY g.fecha DESC, g.id_gasto DESC
          LIMIT 50'
    )->fetchAll(), [], 'gastos');

    $meses = seguro(fn() => $pdo->query(
        "SELECT DATE_FORMAT(fecha, '%Y-%m') AS mes, COUNT(*) AS n, SUM(monto) AS total
           FROM gastos
          GROUP BY DATE_FORMAT(fecha, '%Y-%m')
          ORDER BY DATE_FORMAT(fecha, '%Y-%m') DESC
          LIMIT 12"
    )->fetchAll(), [], 'gastos por mes');
}

layoutInicio('Gastos generales', 'Renta, servicios, mantenimiento y demás gastos del negocio');
?>
<?php if ($error !== null): ?>
    <div class="mb-6 flex items-start gap-3 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700"><span>⛔</span><span><?= e($error) ?></span></div>
<?php endif; ?>

<div class="grid gap-6 xl:grid-cols-3">
    <div class="space-y-6 xl:col-span-1">
        <?php ui_seccion('Registrar gasto'); ?>
            <form method="POST" class="space-y-3 p-5">
                <?= csrfCampo() ?>
                <div>
                    <label class="label" for="concepto">Concepto *</label>
                    <input id="concepto" name="concepto" required minlength="3" maxlength="120" class="input"
                           value="<?= e($form['concepto']) ?>" placeholder="Ej. Recibo de luz noviembre">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label" for="categoria">Categoría *</label>
                        <select id="categoria" name="categoria" class="input">
                            <?php foreach (GASTOS_CATEGORIAS as $c): ?>
                                <option value="<?= e($c) ?>" <?= $form['categoria'] === $c ? 'selected' : '' ?>><?= e(ucfirst($c)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="label" for="monto">Monto *</label>
                        <input id="monto" name="monto" type="number" step="0.01" min="0.01" required class="input" value="<?= e($form['monto']) ?>">
                    </div>
                </div>
                <div>
                    <label class="label" for="fecha">Fecha *</label>
                    <input id="fecha" name="fecha" type="date" required class="input" value="<?= e($form['fecha']) ?>">
                </div>
                <div>
                    <label class="label" for="observaciones">Observaciones</label>
                    <input id="observaciones" name="observaciones" maxlength="200" class="input" value="<?= e($form['observaciones']) ?>">
                </div>
                <button type="submit" class="btn btn-primary w-full">Guardar gasto</button>
            </form>
        <?php ui_seccion_fin(); ?>

        <?php ui_seccion('Total por mes', 'Los últimos 12 meses con gastos'); ?>
            <?php if ($meses === []): ?>
                <?php ui_vacio('Aún no hay gastos.', '💸'); ?>
            <?php else: ?>
                <ul class="divide-y divide-stone-100 text-sm">
                    <?php foreach ($meses as $m): ?>
                        <li class="flex items-center justify-between px-5 py-3">
                            <span><?= e($m['mes']) ?> <span class="text-xs text-stone-400">(<?= (int) $m['n'] ?>)</span></span>
                            <span class="font-semibold"><?= e(formatoMoneda($m['total'])) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        <?php ui_seccion_fin(); ?>
    </div>

    <div class="xl:col-span-2">
        <?php ui_seccion('Últimos gastos', 'Los 50 más recientes'); ?>
            <?php if ($gastos === []): ?>
                <?php ui_vacio('Todavía no hay gastos registrados.', '🧾'); ?>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="tbl">
                        <thead><tr><th>Fecha</th><th>Concepto</th><th>Categoría</th><th>Registró</th><th class="text-right">Monto</th></tr></thead>
                        <tbody>
                        <?php foreach ($gastos as $g): ?>
                            <tr>
                                <td class="whitespace-nowrap text-xs"><?= e(date('d/m/Y', strtotime((string) $g['fecha']))) ?></td>
                                <td><?= e($g['concepto']) ?>
                                    <?php if (!empty($g['observaciones'])): ?><span class="block text-xs text-stone-500"><?= e($g['observaciones']) ?></span><?php endif; ?>
                                </td>
                                <td><?= e(ucfirst($g['categoria'])) ?></td>
                                <td class="text-stone-600"><?= e((string) ($g['registro'] ?? '—')) ?></td>
                                <td class="text-right font-semibold"><?= e(formatoMoneda($g['monto'])) ?></td>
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
