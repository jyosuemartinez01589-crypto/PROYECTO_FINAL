<?php
// modules/dashboards/admin.php — Panel de administración (perfil: admin)
// Conserva la lógica del panel original (alta de empleados, resumen, stock,
// usuarios por rol, auditoría, respaldos) y suma la ganancia neta del mes y
// los accesos rápidos a roles, gastos, nómina y compras.

require_once __DIR__ . '/../../includes/backup.php';

$resumen = [
    'ventas_hoy' => 0, 'ingreso_hoy' => 0, 'ventas_mes' => 0, 'ingreso_mes' => 0,
    'ordenes_activas' => 0, 'insumos_stock_bajo' => 0, 'ticket_mes' => 0,
];
$topPlatillos = $stockBajo = $usuariosPorRol = $auditoria = $empleadosRecientes = [];
$loginsFallidos = 0;
$ganancia = null;
$errorEmpleado = null;

$verFinanzas  = puede('finanzas.ver');
$verAuditoria = puede('auditoria.ver');
$verUsuarios  = puede('usuarios.gestionar');
$verRespaldos = puede('respaldos.gestionar');

$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');

if ($pdo instanceof PDO) {
    if ($verUsuarios && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'agregar_empleado') {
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
                setFlash('success', "Empleado '{$nombreEmpleado}' agregado correctamente.");
                redirect('index.php?mod=dashboard');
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

    if ($verFinanzas) {
        $ganancia = seguro(
            fn() => llamarSP($pdo, 'CALL sp_reporte_ganancia_neta(:d, :h)', [':d' => date('Y-m-01'), ':h' => date('Y-m-d')])[0] ?? null,
            null,
            'ganancia neta del mes'
        );
    }

    if ($verUsuarios) {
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
    }

    if ($verAuditoria) {
        $auditoria = seguro(fn() => $pdo->query(
            'SELECT fecha_hora, usuario, tabla, accion
               FROM auditoria ORDER BY id_auditoria DESC LIMIT 8'
        )->fetchAll(), [], 'bitácora de auditoría');

        $loginsFallidos = (int) seguro(fn() => $pdo->query(
            'SELECT COUNT(*) FROM login_intentos
              WHERE exito = 0 AND fecha_hora >= (NOW() - INTERVAL 24 HOUR)'
        )->fetchColumn(), 0, 'intentos de acceso');
    }
}

$respaldos = $verRespaldos ? seguro(fn() => listarBackups(), [], 'respaldos') : [];
$ultimoRespaldo = $respaldos[0] ?? null;
$respaldoViejo = $ultimoRespaldo === null || (time() - $ultimoRespaldo['fecha_ts']) > 86400;

layoutInicio('Panel de administración', 'Control total del sistema: operación, finanzas, seguridad y respaldos');
?>
<div class="mb-4 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <?php
    ui_tarjeta('Ingreso hoy', formatoMoneda($resumen['ingreso_hoy']), (int) $resumen['ventas_hoy'] . ' ventas cerradas', 'text-stone-900', '💵');
    ui_tarjeta('Ingreso del mes', formatoMoneda($resumen['ingreso_mes']), (int) $resumen['ventas_mes'] . ' ventas', 'text-emerald-700', '📅');
    ui_tarjeta('Órdenes activas', (string) (int) $resumen['ordenes_activas'], 'Pendientes, preparando o listas', 'text-amber-600', '🔥');
    if ($verFinanzas) {
        $gn = $ganancia !== null ? (float) $ganancia['ganancia_neta'] : 0.0;
        ui_tarjeta(
            'Ganancia neta del mes',
            formatoMoneda($gn),
            $ganancia !== null && $ganancia['margen_pct'] !== null ? 'Margen ' . number_format((float) $ganancia['margen_pct'], 1) . ' %' : 'Ventas − devoluciones − egresos',
            $gn >= 0 ? 'text-emerald-700' : 'text-rose-600',
            '📈'
        );
    } else {
        ui_tarjeta('Ticket promedio (mes)', formatoMoneda($resumen['ticket_mes']), '', 'text-stone-900', '🧾');
    }
    ?>
</div>

<div class="mb-8 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <?php
    if ($verFinanzas) {
        ui_tarjeta('Ticket promedio (mes)', formatoMoneda($resumen['ticket_mes']), '', 'text-stone-900', '🧾');
    }
    ui_tarjeta('Insumos con stock bajo', (string) (int) $resumen['insumos_stock_bajo'], 'Por debajo de su mínimo', (int) $resumen['insumos_stock_bajo'] > 0 ? 'text-rose-600' : 'text-stone-900', '🥬');
    if ($verAuditoria) {
        ui_tarjeta('Accesos fallidos (24 h)', (string) $loginsFallidos, 'Intentos de login rechazados', $loginsFallidos >= 10 ? 'text-rose-600' : 'text-stone-900', '🔐');
    }
    if ($verRespaldos) {
        ui_tarjeta(
            'Último respaldo',
            $ultimoRespaldo ? date('d/m/Y H:i', $ultimoRespaldo['fecha_ts']) : 'Nunca',
            $respaldoViejo ? 'Hace más de 24 h: crea uno en Respaldos' : $ultimoRespaldo['tamano_legible'],
            $respaldoViejo ? 'text-rose-600' : 'text-emerald-700',
            '💾'
        );
    }
    ?>
</div>

<h2 class="mb-3 text-sm font-bold uppercase tracking-wider text-stone-500">Accesos rápidos</h2>
<div class="mb-8 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <?php
    ui_acceso('roles', '🛡️', 'Roles y actividades', 'Da de alta roles y asigna lo que pueden hacer');
    ui_acceso('usuarios', '👤', 'Usuarios', 'Cuentas del personal');
    ui_acceso('finanzas', '💰', 'Finanzas', 'Inversión, nómina, gastos y ganancia');
    ui_acceso('compras', '📦', 'Compras', 'Pedidos a proveedores e inventario');
    ui_acceso('gastos', '💸', 'Gastos generales', 'Renta, servicios, mantenimiento');
    ui_acceso('nomina', '👥', 'Pago de empleados', 'Registrar nómina');
    ui_acceso('auditoria', '🔎', 'Auditoría', 'Quién hizo qué');
    ui_acceso('backups', '💾', 'Respaldos', 'Crear y descargar respaldos');
    ?>
</div>

<?php if ($verUsuarios): ?>
<div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
    <?php ui_seccion('Agregar empleado', 'Después asígnale un usuario y un rol', '<a href="index.php?mod=usuarios" class="text-xs font-semibold text-brand-700 hover:underline">Asignar usuario →</a>'); ?>
        <form method="POST" action="index.php?mod=dashboard" class="space-y-3 p-5">
            <?php if ($errorEmpleado !== null): ?>
                <div class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700"><?= e($errorEmpleado) ?></div>
            <?php endif; ?>
            <?= csrfCampo() ?>
            <input type="hidden" name="accion" value="agregar_empleado">

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                    <label for="emp_nombre" class="label">Nombre completo *</label>
                    <input id="emp_nombre" name="nombre" type="text" required maxlength="120" placeholder="Ej. Luis Mora Ruiz" class="input">
                </div>
                <div>
                    <label for="emp_puesto" class="label">Puesto *</label>
                    <input id="emp_puesto" name="puesto" type="text" required maxlength="80" placeholder="Ej. Mesero, Cajero, Cocinero" class="input">
                </div>
                <div>
                    <label for="emp_telefono" class="label">Teléfono</label>
                    <input id="emp_telefono" name="telefono" type="text" maxlength="20" placeholder="Ej. 4491130010" class="input">
                </div>
                <div>
                    <label for="emp_salario" class="label">Salario mensual</label>
                    <input id="emp_salario" name="salario" type="number" step="0.01" min="0" placeholder="Ej. 6500.00" class="input">
                </div>
                <div>
                    <label for="emp_entrada" class="label">Hora entrada</label>
                    <input id="emp_entrada" name="hora_entrada" type="time" class="input">
                </div>
                <div>
                    <label for="emp_salida" class="label">Hora salida</label>
                    <input id="emp_salida" name="hora_salida" type="time" class="input">
                </div>
            </div>

            <div class="flex items-center justify-between pt-1">
                <label class="inline-flex items-center gap-2 text-sm text-stone-700">
                    <input type="checkbox" name="activo" value="1" checked class="rounded border-stone-300"> Activo
                </label>
                <button type="submit" class="btn btn-primary">Guardar empleado</button>
            </div>
        </form>
    <?php ui_seccion_fin(); ?>

    <?php ui_seccion('Empleados recientes', '', '<a href="index.php?mod=usuarios" class="text-xs font-semibold text-brand-700 hover:underline">Ir a usuarios →</a>'); ?>
        <?php if ($empleadosRecientes === []): ?>
            <?php ui_vacio('Sin empleados registrados todavía.', '👥'); ?>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="tbl">
                    <thead><tr><th>ID</th><th>Nombre</th><th>Puesto</th><th>Salario</th><th class="text-right">Estado</th></tr></thead>
                    <tbody>
                    <?php foreach ($empleadosRecientes as $emp): ?>
                        <tr>
                            <td class="text-stone-500">#<?= (int) $emp['id_empleado'] ?></td>
                            <td class="font-medium"><?= e((string) $emp['nombre']) ?></td>
                            <td><?= e((string) ($emp['puesto'] ?? '—')) ?></td>
                            <td><?= $emp['salario'] !== null ? e(formatoMoneda($emp['salario'])) : '—' ?></td>
                            <td class="text-right"><?= (int) ($emp['activo'] ?? 1) === 1
                                ? '<span class="text-xs font-semibold text-emerald-700">Activo</span>'
                                : '<span class="text-xs font-semibold text-stone-400">Inactivo</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php ui_seccion_fin(); ?>
</div>
<?php endif; ?>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
    <?php ui_seccion('Top platillos del mes'); ?>
        <?php if ($topPlatillos === []): ?>
            <?php ui_vacio('Sin ventas entregadas este mes.', '🌮'); ?>
        <?php else: ?>
            <table class="tbl">
                <thead><tr><th>Platillo</th><th class="text-right">Piezas</th><th class="text-right">Ingreso</th></tr></thead>
                <tbody>
                <?php foreach ($topPlatillos as $p): ?>
                    <tr>
                        <td><?= e($p['nombre']) ?></td>
                        <td class="text-right"><?= (int) $p['unidades_vendidas'] ?></td>
                        <td class="text-right font-semibold"><?= e(formatoMoneda($p['ingreso'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    <?php ui_seccion_fin(); ?>

    <?php ui_seccion('Insumos por reponer', '', puedeAcceder('compras') ? '<a href="index.php?mod=compras" class="text-xs font-semibold text-brand-700 hover:underline">Hacer compra →</a>' : ''); ?>
        <?php if ($stockBajo === []): ?>
            <?php ui_vacio('Todo el inventario está por encima de su mínimo.', '✅'); ?>
        <?php else: ?>
            <table class="tbl">
                <thead><tr><th>Insumo</th><th class="text-right">Stock</th><th class="text-right">Mínimo</th><th class="text-right">Inversión</th></tr></thead>
                <tbody>
                <?php foreach ($stockBajo as $s): ?>
                    <tr>
                        <td><?= e($s['insumo']) ?></td>
                        <td class="text-right font-semibold text-rose-600"><?= e((string) $s['stock']) ?> <?= e($s['unidad_medida']) ?></td>
                        <td class="text-right"><?= e((string) $s['stock_minimo']) ?></td>
                        <td class="text-right"><?= e(formatoMoneda($s['inversion_reposicion'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    <?php ui_seccion_fin(); ?>

    <?php if ($verUsuarios): ?>
        <?php ui_seccion('Usuarios por rol', '', '<a href="index.php?mod=roles" class="text-xs font-semibold text-brand-700 hover:underline">Administrar roles →</a>'); ?>
            <table class="tbl">
                <thead><tr><th>Rol</th><th class="text-right">Nivel</th><th class="text-right">Activos / total</th></tr></thead>
                <tbody>
                <?php foreach ($usuariosPorRol as $r): ?>
                    <tr>
                        <td class="font-medium"><?= e(ucfirst($r['rol'])) ?></td>
                        <td class="text-right"><?= (int) $r['nivel_acceso'] ?></td>
                        <td class="text-right"><?= (int) $r['activos'] ?> / <?= (int) $r['total'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php ui_seccion_fin(); ?>
    <?php endif; ?>

    <?php if ($verAuditoria): ?>
        <?php ui_seccion('Últimos movimientos', '', '<a href="index.php?mod=auditoria" class="text-xs font-semibold text-brand-700 hover:underline">Ver bitácora →</a>'); ?>
            <?php if ($auditoria === []): ?>
                <?php ui_vacio('Sin movimientos registrados.', '📋'); ?>
            <?php else: ?>
                <ul class="divide-y divide-stone-100 text-sm">
                    <?php foreach ($auditoria as $a): ?>
                        <li class="flex justify-between gap-3 px-5 py-2.5">
                            <span><span class="font-semibold"><?= e($a['accion']) ?></span> en <?= e($a['tabla']) ?></span>
                            <span class="whitespace-nowrap text-xs text-stone-500"><?= e($a['fecha_hora']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        <?php ui_seccion_fin(); ?>
    <?php endif; ?>
</div>
<?php layoutFin(); ?>
