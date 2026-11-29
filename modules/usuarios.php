<?php
// modules/usuarios.php — Usuarios y empleados (solo admin)
//   - Lista las cuentas de la tabla `usuarios` con su empleado y rol.
//   - Permite desactivar / reactivar cuentas.
//   - Permite dar de baja / reactivar empleados (la baja también desactiva su cuenta).
//   - Mantiene el formulario para crear usuarios nuevos.
// No se borra nada: la baja es lógica (activo = 0) para conservar ventas y auditoría.

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/validacion.php';
require_once __DIR__ . '/../includes/layout.php';

requerirActividad('usuarios.gestionar');

const USUARIOS_URL = 'index.php?mod=usuarios';

$pdo          = conexionApp();   // app_admin + @usuario_app para la auditoría
$miIdUsuario  = (int) ($_SESSION['usuario_id'] ?? 0);
$miIdEmpleado = (int) ($_SESSION['id_empleado'] ?? 0);

/* ------------------------------------------------------------------ */
/* Acciones (POST + CSRF)                                              */
/* ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = (string) ($_POST['accion'] ?? '');

    if (!csrfValido($_POST['csrf'] ?? null)) {
        setFlash('warning', 'La sesión del formulario expiró. Intenta de nuevo.');
        redirect(USUARIOS_URL);
    }

    try {
        switch ($accion) {
            case 'crear':
                $username   = trim((string) ($_POST['username'] ?? ''));
                $password   = (string) ($_POST['password'] ?? '');
                $idEmpleado = (int) ($_POST['id_empleado'] ?? 0);
                $idRol      = (int) ($_POST['id_rol'] ?? 0);
                $errorPass  = validarPassword($password);

                if ($username === '' || $idEmpleado <= 0 || $idRol <= 0) {
                    setFlash('error', 'Completa todos los campos.');
                } elseif (!validarUsername($username)) {
                    setFlash('error', 'El usuario debe tener de 3 a 50 caracteres: letras, números, punto, guion o guion bajo.');
                } elseif ($errorPass !== null) {
                    setFlash('error', $errorPass);
                } else {
                    $pdo->prepare(
                        'INSERT INTO usuarios (username, password_hash, id_empleado, id_rol, activo)
                         VALUES (:u, :h, :e, :r, 1)'
                    )->execute([
                        ':u' => $username,
                        ':h' => password_hash($password, PASSWORD_DEFAULT),
                        ':e' => $idEmpleado,
                        ':r' => $idRol,
                    ]);
                    setFlash('success', "Usuario '$username' creado correctamente.");
                }
                break;

            case 'baja_empleado':
                $id = (int) ($_POST['id_empleado'] ?? 0);

                if ($id <= 0) {
                    setFlash('error', 'Empleado no válido.');
                } elseif ($id === $miIdEmpleado) {
                    setFlash('warning', 'No puedes dar de baja tu propio empleado.');
                } else {
                    $pdo->beginTransaction();
                    $pdo->prepare('UPDATE empleados SET activo = 0 WHERE id_empleado = :id')
                        ->execute([':id' => $id]);
                    $pdo->prepare('UPDATE usuarios SET activo = 0 WHERE id_empleado = :id')
                        ->execute([':id' => $id]);
                    $pdo->commit();
                    setFlash('success', 'Empleado dado de baja. Su cuenta (si tenía) quedó desactivada.');
                }
                break;

            case 'reactivar_empleado':
                $id = (int) ($_POST['id_empleado'] ?? 0);

                if ($id <= 0) {
                    setFlash('error', 'Empleado no válido.');
                } else {
                    $pdo->prepare('UPDATE empleados SET activo = 1 WHERE id_empleado = :id')
                        ->execute([':id' => $id]);
                    setFlash('success', 'Empleado reactivado. Si tiene cuenta, actívala en la tabla de usuarios.');
                }
                break;

            case 'desactivar_usuario':
                $id = (int) ($_POST['id_usuario'] ?? 0);

                if ($id <= 0) {
                    setFlash('error', 'Usuario no válido.');
                } elseif ($id === $miIdUsuario) {
                    setFlash('warning', 'No puedes desactivar tu propia cuenta.');
                } else {
                    $pdo->prepare('UPDATE usuarios SET activo = 0 WHERE id_usuario = :id')
                        ->execute([':id' => $id]);
                    setFlash('success', 'Cuenta desactivada: ya no podrá iniciar sesión.');
                }
                break;

            case 'activar_usuario':
                $id = (int) ($_POST['id_usuario'] ?? 0);

                // Solo si su empleado sigue activo.
                $stmt = $pdo->prepare(
                    'UPDATE usuarios u
                       JOIN empleados e ON e.id_empleado = u.id_empleado
                        SET u.activo = 1
                      WHERE u.id_usuario = :id AND e.activo = 1'
                );
                $stmt->execute([':id' => $id]);

                if ($stmt->rowCount() > 0) {
                    setFlash('success', 'Cuenta activada.');
                } else {
                    setFlash('warning', 'No se activó: reactiva primero al empleado o la cuenta ya estaba activa.');
                }
                break;

            default:
                setFlash('warning', 'Acción no reconocida.');
        }
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('error', 'No se pudo completar la operación (verifica que el usuario o el empleado no estén repetidos).');
    }

    redirect(USUARIOS_URL);
}

/* ------------------------------------------------------------------ */
/* Datos para las tablas                                               */
/* ------------------------------------------------------------------ */
$usuarios = $pdo->query(
    'SELECT u.id_usuario, u.username, u.activo, u.fecha_creacion,
            e.nombre AS empleado, e.puesto, e.activo AS empleado_activo,
            r.nombre AS rol
       FROM usuarios u
       JOIN empleados e ON e.id_empleado = u.id_empleado
       JOIN roles r     ON r.id_rol = u.id_rol
      ORDER BY u.activo DESC, r.nivel_acceso DESC, u.username'
)->fetchAll();

$empleados = $pdo->query(
    'SELECT e.id_empleado, e.nombre, e.puesto, e.telefono, e.activo,
            u.username
       FROM empleados e
       LEFT JOIN usuarios u ON u.id_empleado = e.id_empleado
      ORDER BY e.activo DESC, e.nombre'
)->fetchAll();

$empleadosDisponibles = $pdo->query(
    'SELECT e.id_empleado, e.nombre, e.puesto
       FROM empleados e
       LEFT JOIN usuarios u ON u.id_empleado = e.id_empleado
      WHERE e.activo = 1 AND u.id_usuario IS NULL
      ORDER BY e.nombre'
)->fetchAll();

$roles = $pdo->query(
    'SELECT id_rol, nombre FROM roles WHERE activo = 1 ORDER BY nivel_acceso DESC'
)->fetchAll();

$badgeOn  = 'bg-emerald-100 text-emerald-800';
$badgeOff = 'bg-rose-100 text-rose-700';

layoutInicio('Usuarios y empleados', 'Cuentas del sistema y personal del negocio');
?>

<section class="mb-10">
    <h2 class="text-lg font-semibold text-slate-900 mb-3">Usuarios del sistema (<?= count($usuarios) ?>)</h2>
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
                <tr>
                    <th class="px-4 py-3">Usuario</th>
                    <th class="px-4 py-3">Empleado</th>
                    <th class="px-4 py-3">Rol</th>
                    <th class="px-4 py-3">Estado</th>
                    <th class="px-4 py-3">Creado</th>
                    <th class="px-4 py-3 text-right">Acción</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($usuarios as $u): ?>
                    <tr>
                        <td class="px-4 py-3 font-medium text-slate-900">
                            <?= e($u['username']) ?>
                            <?php if ((int) $u['id_usuario'] === $miIdUsuario): ?>
                                <span class="ml-1 text-xs text-slate-400">(tú)</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3">
                            <?= e($u['empleado']) ?>
                            <span class="text-slate-400">· <?= e($u['puesto']) ?></span>
                            <?php if ((int) $u['empleado_activo'] !== 1): ?>
                                <span class="ml-1 rounded-full px-2 py-0.5 text-xs <?= $badgeOff ?>">empleado de baja</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3"><?= e(ucfirst($u['rol'])) ?></td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-medium <?= (int) $u['activo'] === 1 ? $badgeOn : $badgeOff ?>">
                                <?= (int) $u['activo'] === 1 ? 'Activo' : 'Inactivo' ?>
                            </span>
                        </td>
                        <td class="px-4 py-3 text-slate-500"><?= e(substr((string) $u['fecha_creacion'], 0, 10)) ?></td>
                        <td class="px-4 py-3 text-right">
                            <?php if ((int) $u['id_usuario'] !== $miIdUsuario): ?>
                                <form method="POST" action="<?= USUARIOS_URL ?>" class="inline"
                                      <?php if ((int) $u['activo'] === 1): ?>onsubmit="return confirm('¿Desactivar la cuenta de <?= e($u['username']) ?>?');"<?php endif; ?>>
                                    <?= csrfCampo() ?>
                                    <input type="hidden" name="id_usuario" value="<?= (int) $u['id_usuario'] ?>">
                                    <?php if ((int) $u['activo'] === 1): ?>
                                        <input type="hidden" name="accion" value="desactivar_usuario">
                                        <button class="text-rose-700 hover:underline">Desactivar</button>
                                    <?php else: ?>
                                        <input type="hidden" name="accion" value="activar_usuario">
                                        <button class="text-emerald-700 hover:underline">Activar</button>
                                    <?php endif; ?>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$usuarios): ?>
                    <tr><td colspan="6" class="px-4 py-6 text-center text-slate-500">No hay usuarios registrados.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="mb-10">
    <h2 class="text-lg font-semibold text-slate-900 mb-1">Empleados (<?= count($empleados) ?>)</h2>
    <p class="text-sm text-slate-500 mb-3">
        Dar de baja a un empleado lo marca como inactivo y desactiva su cuenta. No se borra nada, así que sus ventas y la auditoría se conservan.
    </p>
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
                <tr>
                    <th class="px-4 py-3">Nombre</th>
                    <th class="px-4 py-3">Puesto</th>
                    <th class="px-4 py-3">Teléfono</th>
                    <th class="px-4 py-3">Cuenta</th>
                    <th class="px-4 py-3">Estado</th>
                    <th class="px-4 py-3 text-right">Acción</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($empleados as $emp): ?>
                    <tr>
                        <td class="px-4 py-3 font-medium text-slate-900"><?= e($emp['nombre']) ?></td>
                        <td class="px-4 py-3"><?= e($emp['puesto']) ?></td>
                        <td class="px-4 py-3 text-slate-500"><?= e($emp['telefono']) ?></td>
                        <td class="px-4 py-3"><?= $emp['username'] !== null ? e($emp['username']) : '<span class="text-slate-400">sin cuenta</span>' ?></td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-medium <?= (int) $emp['activo'] === 1 ? $badgeOn : $badgeOff ?>">
                                <?= (int) $emp['activo'] === 1 ? 'Activo' : 'De baja' ?>
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <?php if ((int) $emp['id_empleado'] !== $miIdEmpleado): ?>
                                <form method="POST" action="<?= USUARIOS_URL ?>" class="inline"
                                      <?php if ((int) $emp['activo'] === 1): ?>onsubmit="return confirm('¿Dar de baja a <?= e($emp['nombre']) ?>? También se desactivará su cuenta.');"<?php endif; ?>>
                                    <?= csrfCampo() ?>
                                    <input type="hidden" name="id_empleado" value="<?= (int) $emp['id_empleado'] ?>">
                                    <?php if ((int) $emp['activo'] === 1): ?>
                                        <input type="hidden" name="accion" value="baja_empleado">
                                        <button class="text-rose-700 hover:underline">Dar de baja</button>
                                    <?php else: ?>
                                        <input type="hidden" name="accion" value="reactivar_empleado">
                                        <button class="text-emerald-700 hover:underline">Reactivar</button>
                                    <?php endif; ?>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$empleados): ?>
                    <tr><td colspan="6" class="px-4 py-6 text-center text-slate-500">No hay empleados registrados.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="max-w-lg">
    <h2 class="text-lg font-semibold text-slate-900 mb-3">Crear usuario</h2>
    <form method="POST" action="<?= USUARIOS_URL ?>" class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-4">
        <?= csrfCampo() ?>
        <input type="hidden" name="accion" value="crear">

        <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Empleado (activo, sin cuenta)</label>
            <select name="id_empleado" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">Selecciona un empleado...</option>
                <?php foreach ($empleadosDisponibles as $emp): ?>
                    <option value="<?= (int) $emp['id_empleado'] ?>"><?= e($emp['nombre']) ?> (<?= e($emp['puesto']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Rol</label>
            <select name="id_rol" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <option value="">Selecciona un rol...</option>
                <?php foreach ($roles as $rol): ?>
                    <option value="<?= (int) $rol['id_rol'] ?>"><?= e($rol['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Nombre de usuario (login)</label>
            <input type="text" name="username" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Contraseña</label>
            <input type="password" name="password" required minlength="8" maxlength="72" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
        </div>

        <button type="submit" class="w-full rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-sm font-medium py-2.5">
            Guardar usuario
        </button>
    </form>
</section>

<?php layoutFin();