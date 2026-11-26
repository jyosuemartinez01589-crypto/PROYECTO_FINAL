<?php
// modules/dashboards/admin.php — Panel de administración (rol: admin)

require_once __DIR__ . '/../../includes/backup.php';

$resumen = [
    'ventas_hoy' => 0, 'ingreso_hoy' => 0, 'ventas_mes' => 0, 'ingreso_mes' => 0,
    'ordenes_activas' => 0, 'insumos_stock_bajo' => 0, 'ticket_mes' => 0,
];
$topPlatillos = $stockBajo = $usuariosPorRol = $auditoria = $empleadosRecientes = [];
$loginsFallidos = 0;
$mensajeEmpleado = null;
$errorEmpleado = null;

$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');

if ($pdo instanceof PDO) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'agregar_empleado') {
        $nombreEmpleado = trim((string) ($_POST['nombre'] ?? ''));
        $telefonoEmpleado = trim((string) ($_POST['telefono'] ?? ''));
        $puestoEmpleado = trim((string) ($_POST['puesto'] ?? ''));
        $horaEntrada = trim((string) ($_POST['hora_entrada'] ?? ''));
        $horaSalida = trim((string) ($_POST['hora_salida'] ?? ''));
        $salarioRaw = trim((string) ($_POST['salario'] ?? ''));
        $activoEmpleado = isset($_POST['activo']) ? 1 : 0;

        $salarioEmpleado = null;
        if ($salarioRaw !== '') {
            if (!is_numeric($salarioRaw) || (float) $salarioRaw < 0) {
                $errorEmpleado = 'El salario debe ser un número mayor o igual a 0.';
            } else {
                $salarioEmpleado = number_format((float) $salarioRaw, 2, '.', '');
            }
        }

        if (!csrfValido($_POST['csrf'] ?? null)) {
            $errorEmpleado = 'La sesión del formulario expiró. Intenta de nuevo.';
        } elseif ($errorEmpleado === null && ($nombreEmpleado === '' || $puestoEmpleado === '')) {
            $errorEmpleado = 'Ingresa el nombre y el puesto del empleado.';
        } elseif ($errorEmpleado === null) {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO empleados (nombre, telefono, puesto, hora_entrada, hora_salida, salario, activo)
                     VALUES (:nombre, :telefono, :puesto, :hora_entrada, :hora_salida, :salario, :activo)'
                );
                $stmt->execute([
                    ':nombre'       => $nombreEmpleado,
                    ':telefono'     => $telefonoEmpleado !== '' ? $telefonoEmpleado : null,
                    ':puesto'       => $puestoEmpleado,
                    ':hora_entrada' => $horaEntrada !== '' ? $horaEntrada : null,
                    ':hora_salida'  => $horaSalida !== '' ? $horaSalida : null,
                    ':salario'      => $salarioEmpleado,
                    ':activo'       => $activoEmpleado,
                ]);
                $mensajeEmpleado = "Empleado '{$nombreEmpleado}' agregado correctamente.";
            } catch (PDOException $e) {
                error_log('[taqueria] dashboard agregar_empleado: ' . $e->getMessage());
                $errorEmpleado = 'No se pudo guardar el empleado. Revisa los datos ingresados.';
            }
        }
    }

    $resumen = array_merge($resumen, seguro(fn() => resumenDashboard($pdo), [], 'resumen operativo'));

    $topPlatillos = seguro(fn() => llamarSP(
        $pdo,
        'CALL sp_reporte_top_platillos(:d, :h, :l)',
        [':d' => date('Y-m-01'), ':h' => date('Y-m-d'), ':l' => 5]
    ), [], 'top de platillos');

    $stockBajo = seguro(fn() => llamarSP($pdo, 'CALL sp_reporte_stock_bajo()'), [], 'stock bajo');

    $usuariosPorRol = seguro(fn() => $pdo->query(
        'SELECT r.nombre AS rol, r.nivel_acceso,
                COUNT(u.id_usuario) AS total,
                COALESCE(SUM(u.activo = 1), 0) AS activos
           FROM roles r
           LEFT JOIN usuarios u ON u.id_rol = r.id_rol
          GROUP BY r.id_rol, r.nombre, r.nivel_acceso
          ORDER BY r.nivel_acceso DESC'
    )->fetchAll(), [], 'usuarios por rol');

    $empleadosRecientes = seguro(fn() => $pdo->query(
        'SELECT id_empleado, nombre, telefono, puesto, hora_entrada, hora_salida, salario, activo
           FROM empleados
          ORDER BY id_empleado DESC
          LIMIT 6'
    )->fetchAll(), [], 'empleados recientes');

    $auditoria = seguro(fn() => $pdo->query(
        'SELECT fecha_hora, usuario, tabla, accion
           FROM auditoria ORDER BY id_auditoria DESC LIMIT 8'
    )->fetchAll(), [], 'bitácora de auditoría');

    $loginsFallidos = (int) seguro(fn() => $pdo->query(
        'SELECT COUNT(*) FROM login_intentos
          WHERE exito = 0 AND fecha_hora >= (NOW() - INTERVAL 24 HOUR)'
    )->fetchColumn(), 0, 'intentos de acceso');
}

$respaldos = seguro(fn() => listarBackups(), [], 'respaldos');
$ultimoRespaldo = $respaldos[0] ?? null;
$respaldoViejo = $ultimoRespaldo === null || (time() - $ultimoRespaldo['fecha_ts']) > 86400;

layoutInicio('Dashboard de administración', 'Control total del sistema — datos operativos, seguridad y respaldos');
?>
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <?php
    ui_tarjeta('Ingreso hoy', formatoMoneda($resumen['ingreso_hoy']), (int) $resumen['ventas_hoy'] . ' ventas cerradas');
    ui_tarjeta('Ingreso del mes', formatoMoneda($resumen['ingreso_mes']), (int) $resumen['ventas_mes'] . ' ventas', 'text-emerald-700');
    ui_tarjeta('Órdenes activas', (string) (int) $resumen['ordenes_activas'], 'Pendientes, preparando o listas', 'text-amber-600');
    ui_tarjeta('Ticket promedio (mes)', formatoMoneda($resumen['ticket_mes']));
    ?>
</div>

<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-8">
    <?php
    ui_tarjeta('Insumos con stock bajo', (string) (int) $resumen['insumos_stock_bajo'], 'Por debajo de su mínimo', (int) $resumen['insumos_stock_bajo'] > 0 ? 'text-rose-600' : 'text-slate-900');
    ui_tarjeta('Accesos fallidos (24 h)', (string) $loginsFallidos, 'Intentos de login rechazados', $loginsFallidos >= 10 ? 'text-rose-600' : 'text-slate-900');
    ui_tarjeta(
        'Último respaldo',
        $ultimoRespaldo ? date('d/m/Y H:i', $ultimoRespaldo['fecha_ts']) : 'Nunca',
        $respaldoViejo ? 'Hace más de 24 h: crea uno en Respaldos' : $ultimoRespaldo['tamano_legible'],
        $respaldoViejo ? 'text-rose-600' : 'text-emerald-700'
    );
    ?>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-semibold text-slate-900">Agregar empleado</h2>
            <a href="index.php?mod=usuarios" class="text-sm text-amber-700 hover:underline">Asignar usuario</a>
        </div>

        <?php if ($mensajeEmpleado !== null): ?>
            <div class="mb-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">
                <?= e($mensajeEmpleado) ?>
            </div>
        <?php endif; ?>

        <?php if ($errorEmpleado !== null): ?>
            <div class="mb-3 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700">
                <?= e($errorEmpleado) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="" class="space-y-3">
            <?= csrfCampo() ?>
            <input type="hidden" name="accion" value="agregar_empleado">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="emp_nombre" class="block text-sm font-medium text-slate-700 mb-1">Nombre completo *</label>
                    <input
                        id="emp_nombre"
                        name="nombre"
                        type="text"
                        required
                        maxlength="120"
                        placeholder="Ej. Luis Mora Ruiz"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-amber-600 focus:outline-none"
                    >
                </div>

                <div>
                    <label for="emp_puesto" class="block text-sm font-medium text-slate-700 mb-1">Puesto *</label>
                    <input
                        id="emp_puesto"
                        name="puesto"
                        type="text"
                        required
                        maxlength="80"
                        placeholder="Ej. Mesero, Cajero, Cocinero"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-amber-600 focus:outline-none"
                    >
                </div>

                <div>
                    <label for="emp_telefono" class="block text-sm font-medium text-slate-700 mb-1">Teléfono</label>
                    <input
                        id="emp_telefono"
                        name="telefono"
                        type="text"
                        maxlength="20"
                        placeholder="Ej. 4491130010"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-amber-600 focus:outline-none"
                    >
                </div>

                <div>
                    <label for="emp_salario" class="block text-sm font-medium text-slate-700 mb-1">Salario</label>
                    <input
                        id="emp_salario"
                        name="salario"
                        type="number"
                        step="0.01"
                        min="0"
                        placeholder="Ej. 6500.00"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-amber-600 focus:outline-none"
                    >
                </div>

                <div>
                    <label for="emp_entrada" class="block text-sm font-medium text-slate-700 mb-1">Hora entrada</label>
                    <input
                        id="emp_entrada"
                        name="hora_entrada"
                        type="time"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-amber-600 focus:outline-none"
                    >
                </div>

                <div>
                    <label for="emp_salida" class="block text-sm font-medium text-slate-700 mb-1">Hora salida</label>
                    <input
                        id="emp_salida"
                        name="hora_salida"
                        type="time"
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-amber-600 focus:outline-none"
                    >
                </div>
            </div>

            <div class="flex items-center justify-between pt-1">
                <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                    <input type="checkbox" name="activo" value="1" checked class="rounded border-slate-300">
                    Activo
                </label>

                <button
                    type="submit"
                    class="rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-sm font-medium px-4 py-2 transition-colors"
                >
                    Guardar empleado
                </button>
            </div>
        </form>
    </section>

    <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm overflow-x-auto">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-semibold text-slate-900">Empleados recientes</h2>
            <a href="index.php?mod=usuarios" class="text-sm text-amber-700 hover:underline">Ir a usuarios</a>
        </div>

        <?php if ($empleadosRecientes === []): ?>
            <p class="text-sm text-slate-500">Sin empleados registrados todavía.</p>
        <?php else: ?>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-slate-500 border-b">
                        <th class="py-1.5">ID</th>
                        <th class="py-1.5">Nombre</th>
                        <th class="py-1.5">Puesto</th>
                        <th class="py-1.5">Salario</th>
                        <th class="text-right">Estado</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($empleadosRecientes as $emp): ?>
                    <tr class="border-b border-slate-100">
                        <td class="py-1.5 text-slate-500">#<?= (int) $emp['id_empleado'] ?></td>
                        <td class="py-1.5 font-medium text-slate-900"><?= e((string) $emp['nombre']) ?></td>
                        <td class="py-1.5"><?= e((string) ($emp['puesto'] ?? '—')) ?></td>
                        <td class="py-1.5"><?= $emp['salario'] !== null ? formatoMoneda($emp['salario']) : '—' ?></td>
                        <td class="text-right">
                            <?= (int) ($emp['activo'] ?? 1) === 1
                                ? '<span class="text-emerald-700">Activo</span>'
                                : '<span class="text-slate-400">Inactivo</span>' ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <h2 class="font-semibold text-slate-900 mb-3">Top platillos del mes</h2>
        <?php if ($topPlatillos === []): ?>
            <p class="text-sm text-slate-500">Sin ventas entregadas este mes.</p>
        <?php else: ?>
            <table class="w-full text-sm">
                <thead><tr class="text-left text-slate-500 border-b"><th class="py-1.5">Platillo</th><th class="text-right">Piezas</th><th class="text-right">Ingreso</th></tr></thead>
                <tbody>
                <?php foreach ($topPlatillos as $p): ?>
                    <tr class="border-b border-slate-100">
                        <td class="py-1.5"><?= e($p['nombre']) ?></td>
                        <td class="text-right"><?= (int) $p['unidades_vendidas'] ?></td>
                        <td class="text-right"><?= formatoMoneda($p['ingreso']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <h2 class="font-semibold text-slate-900 mb-3">Insumos por reponer</h2>
        <?php if ($stockBajo === []): ?>
            <p class="text-sm text-slate-500">Todo el inventario está por encima de su mínimo.</p>
        <?php else: ?>
            <table class="w-full text-sm">
                <thead><tr class="text-left text-slate-500 border-b"><th class="py-1.5">Insumo</th><th class="text-right">Stock</th><th class="text-right">Mínimo</th><th class="text-right">Inversión</th></tr></thead>
                <tbody>
                <?php foreach ($stockBajo as $s): ?>
                    <tr class="border-b border-slate-100">
                        <td class="py-1.5"><?= e($s['insumo']) ?></td>
                        <td class="text-right text-rose-600"><?= e((string) $s['stock']) ?> <?= e($s['unidad_medida']) ?></td>
                        <td class="text-right"><?= e((string) $s['stock_minimo']) ?></td>
                        <td class="text-right"><?= formatoMoneda($s['inversion_reposicion']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-semibold text-slate-900">Usuarios por rol</h2>
            <a href="index.php?mod=usuarios" class="text-sm text-amber-700 hover:underline">Crear usuario</a>
        </div>
        <table class="w-full text-sm">
            <thead><tr class="text-left text-slate-500 border-b"><th class="py-1.5">Rol</th><th class="text-right">Nivel</th><th class="text-right">Activos / total</th></tr></thead>
            <tbody>
            <?php foreach ($usuariosPorRol as $r): ?>
                <tr class="border-b border-slate-100">
                    <td class="py-1.5"><?= e(ucfirst($r['rol'])) ?></td>
                    <td class="text-right"><?= (int) $r['nivel_acceso'] ?></td>
                    <td class="text-right"><?= (int) $r['activos'] ?> / <?= (int) $r['total'] ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <div class="flex items-center justify-between mb-3">
            <h2 class="font-semibold text-slate-900">Últimos movimientos</h2>
            <a href="index.php?mod=auditoria" class="text-sm text-amber-700 hover:underline">Ver bitácora</a>
        </div>
        <?php if ($auditoria === []): ?>
            <p class="text-sm text-slate-500">Sin movimientos registrados.</p>
        <?php else: ?>
            <ul class="text-sm divide-y divide-slate-100">
                <?php foreach ($auditoria as $a): ?>
                    <li class="py-1.5 flex justify-between gap-3">
                        <span><span class="font-medium"><?= e($a['accion']) ?></span> en <?= e($a['tabla']) ?></span>
                        <span class="text-slate-500 text-xs whitespace-nowrap"><?= e($a['fecha_hora']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
<?php layoutFin(); ?>