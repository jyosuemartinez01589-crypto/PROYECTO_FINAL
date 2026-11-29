<?php
// modules/roles.php — Roles y actividades (admin)
// El admin da de alta roles y decide qué actividades puede hacer cada uno.
// Todo queda en la base de datos: roles, actividades y rol_actividades.
//
// El PERFIL de un rol define con qué cuenta de MySQL (app_<perfil>) trabaja y
// qué panel abre. Solo se pueden asignar las actividades compatibles con ese
// perfil (actividades.perfiles), porque la base solo permite lo que la cuenta
// del perfil puede hacer: es una segunda barrera además de la de la app.

require_once __DIR__ . '/../includes/layout.php';

requerirActividad('roles.gestionar');

// prefijo del código de la actividad => grupo en pantalla
const ROLES_GRUPOS = [
    'usuarios' => 'Administración', 'roles' => 'Administración', 'respaldos' => 'Administración',
    'auditoria' => 'Auditoría y finanzas', 'finanzas' => 'Auditoría y finanzas', 'ventas' => 'Auditoría y finanzas',
    'compras' => 'Compras y gastos', 'gastos' => 'Compras y gastos', 'nomina' => 'Compras y gastos',
    'cobros' => 'Caja', 'corte' => 'Caja', 'devoluciones' => 'Caja',
    'ordenes' => 'Sala y pedidos', 'mesas' => 'Sala y pedidos',
    'cocina' => 'Cocina',
];

const ROLES_PERFIL_INFO = [
    'admin'    => 'Administración: la cuenta de BD tiene TODOS los privilegios.',
    'auditor'  => 'Solo lectura de toda la base y los reportes.',
    'cajero'   => 'Cobros, pagos, ventas, cortes de caja y devoluciones.',
    'mesero'   => 'Toma de pedidos del local, mesas y cancelación de lo propio.',
    'cocinero' => 'Cocina: cambia el estado de los pedidos.',
];

$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');
$error = null;
$idEdicion = (int) ($_GET['rol'] ?? 0);
$formCrear = ['nombre' => '', 'descripcion' => '', 'nivel' => '3', 'perfil' => 'mesero'];

/** ¿La actividad es compatible con el perfil? (actividades.perfiles es un SET). */
function roles_compatible(array $actividad, string $perfil): bool
{
    return in_array($perfil, explode(',', (string) $actividad['perfiles']), true);
}

function roles_grupo(string $codigo): string
{
    $prefijo = explode('.', $codigo)[0];

    return ROLES_GRUPOS[$prefijo] ?? 'Otras';
}

/* ------------------------------------------------------------------ */
/* Acciones (POST + CSRF)                                              */
/* ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = (string) ($_POST['accion'] ?? '');

    try {
        if (!csrfValido($_POST['csrf'] ?? null)) {
            throw new RuntimeException('La sesión del formulario expiró. Intenta de nuevo.');
        }

        if (!$pdo instanceof PDO) {
            throw new RuntimeException('No hay conexión con la base de datos.');
        }

        if ($accion === 'crear') {
            $formCrear = [
                'nombre'      => strtolower(trim((string) ($_POST['nombre'] ?? ''))),
                'descripcion' => trim((string) ($_POST['descripcion'] ?? '')),
                'nivel'       => trim((string) ($_POST['nivel'] ?? '')),
                'perfil'      => (string) ($_POST['perfil'] ?? ''),
            ];

            if (!preg_match('/^[a-z][a-z0-9_]{2,29}$/', $formCrear['nombre'])) {
                throw new RuntimeException('El nombre debe tener de 3 a 30 caracteres: minúsculas, números y guion bajo, empezando con letra.');
            }

            if (mb_strlen($formCrear['descripcion']) > 200) {
                throw new RuntimeException('La descripción admite hasta 200 caracteres.');
            }

            $nivel = (int) $formCrear['nivel'];

            if ($nivel < 1 || $nivel > 10) {
                throw new RuntimeException('El nivel debe estar entre 1 y 10.');
            }

            if (!in_array($formCrear['perfil'], ROLES_STAFF, true)) {
                throw new RuntimeException('Elige un perfil válido.');
            }

            try {
                $pdo->prepare(
                    'INSERT INTO roles (nombre, descripcion, nivel_acceso, perfil_bd, activo)
                     VALUES (:n, :d, :nivel, :p, 1)'
                )->execute([
                    ':n'     => $formCrear['nombre'],
                    ':d'     => $formCrear['descripcion'] !== '' ? $formCrear['descripcion'] : null,
                    ':nivel' => $nivel,
                    ':p'     => $formCrear['perfil'],
                ]);
            } catch (PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    throw new RuntimeException('Ya existe un rol con ese nombre.');
                }
                throw $e;
            }

            $nuevoId = (int) $pdo->lastInsertId();
            setFlash('success', 'Rol "' . $formCrear['nombre'] . '" creado. Ahora asígnale sus actividades.');
            redirect('index.php?mod=roles&rol=' . $nuevoId);
        }

        if ($accion === 'guardar') {
            $idRol = (int) ($_POST['id_rol'] ?? 0);
            $idEdicion = $idRol;

            $st = $pdo->prepare('SELECT id_rol, nombre, perfil_bd FROM roles WHERE id_rol = :id');
            $st->execute([':id' => $idRol]);
            $rol = $st->fetch();

            if (!$rol) {
                throw new RuntimeException('El rol no existe.');
            }

            if ($rol['nombre'] === 'admin') {
                throw new RuntimeException('El rol admin siempre tiene todas las actividades y no se modifica.');
            }

            $descripcion = trim((string) ($_POST['descripcion'] ?? ''));
            $nivel = (int) ($_POST['nivel'] ?? 0);
            $perfil = (string) ($_POST['perfil'] ?? '');
            $activo = isset($_POST['activo']) ? 1 : 0;

            if (mb_strlen($descripcion) > 200) {
                throw new RuntimeException('La descripción admite hasta 200 caracteres.');
            }

            if ($nivel < 1 || $nivel > 10) {
                throw new RuntimeException('El nivel debe estar entre 1 y 10.');
            }

            if (!in_array($perfil, ROLES_STAFF, true)) {
                throw new RuntimeException('Elige un perfil válido.');
            }

            if ($activo === 0 && (int) ($_SESSION['id_rol'] ?? 0) === $idRol) {
                throw new RuntimeException('No puedes desactivar el rol con el que tú mismo trabajas.');
            }

            // Solo actividades que existen y son compatibles con el perfil elegido.
            $todas = $pdo->query('SELECT id_actividad, perfiles FROM actividades')->fetchAll();
            $compatibles = [];

            foreach ($todas as $a) {
                if (roles_compatible($a, $perfil)) {
                    $compatibles[(int) $a['id_actividad']] = true;
                }
            }

            $elegidas = [];

            foreach ((array) ($_POST['act'] ?? []) as $idAct) {
                $idAct = (int) $idAct;

                if (isset($compatibles[$idAct])) {
                    $elegidas[$idAct] = true;
                }
            }

            $pdo->beginTransaction();

            try {
                $pdo->prepare(
                    'UPDATE roles SET descripcion = :d, nivel_acceso = :n, perfil_bd = :p, activo = :a WHERE id_rol = :id'
                )->execute([
                    ':d'  => $descripcion !== '' ? $descripcion : null,
                    ':n'  => $nivel,
                    ':p'  => $perfil,
                    ':a'  => $activo,
                    ':id' => $idRol,
                ]);

                $pdo->prepare('DELETE FROM rol_actividades WHERE id_rol = :r')->execute([':r' => $idRol]);

                $ins = $pdo->prepare('INSERT INTO rol_actividades (id_rol, id_actividad) VALUES (:r, :a)');

                foreach (array_keys($elegidas) as $idAct) {
                    $ins->execute([':r' => $idRol, ':a' => $idAct]);
                }

                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }

            olvidarActividades();
            setFlash('success', 'Rol "' . $rol['nombre'] . '" guardado con ' . count($elegidas) . ' actividades.');
            redirect('index.php?mod=roles&rol=' . $idRol);
        }
    } catch (Throwable $e) {
        $error = ui_error_usuario($e, 'No se pudo guardar el rol.');
    }
}

/* ------------------------------------------------------------------ */
/* Datos                                                               */
/* ------------------------------------------------------------------ */
$roles = $actividades = [];
$rolEdicion = null;
$asignadas = [];

if ($pdo instanceof PDO) {
    $roles = seguro(fn() => $pdo->query(
        'SELECT r.id_rol, r.nombre, r.descripcion, r.nivel_acceso, r.perfil_bd, r.activo,
                (SELECT COUNT(*) FROM usuarios u WHERE u.id_rol = r.id_rol) AS usuarios,
                (SELECT COUNT(*) FROM rol_actividades ra WHERE ra.id_rol = r.id_rol) AS actividades
           FROM roles r
          ORDER BY r.nivel_acceso DESC, r.nombre'
    )->fetchAll(), [], 'roles');

    $actividades = seguro(fn() => $pdo->query(
        'SELECT id_actividad, codigo, nombre, descripcion, perfiles FROM actividades ORDER BY codigo'
    )->fetchAll(), [], 'actividades');

    if ($idEdicion > 0) {
        foreach ($roles as $r) {
            if ((int) $r['id_rol'] === $idEdicion) {
                $rolEdicion = $r;
                break;
            }
        }

        if ($rolEdicion === null && $_SERVER['REQUEST_METHOD'] !== 'POST') {
            setFlash('warning', 'Ese rol no existe.');
            redirect('index.php?mod=roles');
        }

        if ($rolEdicion !== null) {
            $asignadas = seguro(function () use ($pdo, $idEdicion) {
                $st = $pdo->prepare('SELECT id_actividad FROM rol_actividades WHERE id_rol = :r');
                $st->execute([':r' => $idEdicion]);

                return array_fill_keys(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)), true);
            }, [], 'actividades del rol');
        }
    }
}

$esAdmin = $rolEdicion !== null && $rolEdicion['nombre'] === 'admin';

// Si el guardado falló, se muestran los valores que la persona acababa de escribir.
if ($rolEdicion !== null && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'guardar') {
    $rolEdicion['descripcion'] = trim((string) ($_POST['descripcion'] ?? ''));
    $rolEdicion['nivel_acceso'] = (int) ($_POST['nivel'] ?? $rolEdicion['nivel_acceso']);
    $rolEdicion['perfil_bd'] = in_array($_POST['perfil'] ?? '', ROLES_STAFF, true) ? (string) $_POST['perfil'] : $rolEdicion['perfil_bd'];
    $rolEdicion['activo'] = isset($_POST['activo']) ? 1 : 0;
    $asignadas = array_fill_keys(array_map('intval', (array) ($_POST['act'] ?? [])), true);
}

$grupos = [];

foreach ($actividades as $a) {
    $grupos[roles_grupo($a['codigo'])][] = $a;
}

layoutInicio(
    $rolEdicion !== null ? 'Rol: ' . $rolEdicion['nombre'] : 'Roles y actividades',
    $rolEdicion !== null ? 'Define el perfil y las actividades de este rol' : 'Da de alta roles y asigna lo que puede hacer cada uno',
    $rolEdicion !== null ? '<a href="index.php?mod=roles" class="btn btn-ghost">← Todos los roles</a>' : ''
);
?>
<?php if ($error !== null): ?>
    <div class="mb-6 flex items-start gap-3 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700"><span>⛔</span><span><?= e($error) ?></span></div>
<?php endif; ?>

<?php if ($rolEdicion === null): ?>
    <div class="grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-1">
            <?php ui_seccion('Nuevo rol', 'Elige el perfil del que heredará sus permisos de base de datos'); ?>
                <form method="POST" class="space-y-3 p-5">
                    <?= csrfCampo() ?>
                    <input type="hidden" name="accion" value="crear">
                    <div>
                        <label class="label" for="nombre">Nombre *</label>
                        <input id="nombre" name="nombre" required minlength="3" maxlength="30" pattern="[a-z][a-z0-9_]{2,29}"
                               class="input" value="<?= e($formCrear['nombre']) ?>" placeholder="ej. supervisor_caja">
                        <p class="mt-1 text-[11px] text-stone-500">Minúsculas, números y guion bajo.</p>
                    </div>
                    <div>
                        <label class="label" for="descripcion">Descripción</label>
                        <input id="descripcion" name="descripcion" maxlength="200" class="input" value="<?= e($formCrear['descripcion']) ?>">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="label" for="nivel">Nivel (1-10)</label>
                            <input id="nivel" name="nivel" type="number" min="1" max="10" required class="input" value="<?= e($formCrear['nivel']) ?>">
                        </div>
                        <div>
                            <label class="label" for="perfil">Perfil *</label>
                            <select id="perfil" name="perfil" class="input">
                                <?php foreach (ROLES_STAFF as $p): ?>
                                    <option value="<?= e($p) ?>" <?= $formCrear['perfil'] === $p ? 'selected' : '' ?>><?= e(ucfirst($p)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <p class="rounded-xl bg-stone-50 p-3 text-xs text-stone-600" id="perfil-info"></p>
                    <button type="submit" class="btn btn-primary w-full">Crear rol</button>
                </form>
                <script>
                    (function () {
                        var info = <?= json_encode(ROLES_PERFIL_INFO, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
                        var sel = document.getElementById('perfil');
                        var out = document.getElementById('perfil-info');
                        if (!sel || !out) { return; }
                        function pintar() { out.textContent = info[sel.value] || ''; }
                        sel.addEventListener('change', pintar);
                        pintar();
                    })();
                </script>
            <?php ui_seccion_fin(); ?>
        </div>

        <div class="xl:col-span-2">
            <?php ui_seccion('Roles del sistema', count($roles) . ' roles'); ?>
                <?php if ($roles === []): ?>
                    <?php ui_vacio('No hay roles. Ejecuta sql/08_roles_seed.sql.', '🛡️'); ?>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="tbl">
                            <thead><tr><th>Rol</th><th>Perfil</th><th class="text-right">Nivel</th><th class="text-right">Usuarios</th><th class="text-right">Actividades</th><th>Estado</th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($roles as $r): ?>
                                <tr>
                                    <td class="font-semibold"><?= e($r['nombre']) ?>
                                        <?php if (!empty($r['descripcion'])): ?><span class="block text-xs font-normal text-stone-500"><?= e($r['descripcion']) ?></span><?php endif; ?>
                                    </td>
                                    <td><?= e(ucfirst($r['perfil_bd'])) ?></td>
                                    <td class="text-right"><?= (int) $r['nivel_acceso'] ?></td>
                                    <td class="text-right"><?= (int) $r['usuarios'] ?></td>
                                    <td class="text-right"><?= $r['nombre'] === 'admin' ? 'Todas' : (int) $r['actividades'] ?></td>
                                    <td><?= (int) $r['activo'] === 1
                                        ? '<span class="text-xs font-semibold text-emerald-700">Activo</span>'
                                        : '<span class="text-xs font-semibold text-stone-400">Inactivo</span>' ?></td>
                                    <td class="text-right"><a class="btn btn-ghost btn-sm" href="index.php?mod=roles&amp;rol=<?= (int) $r['id_rol'] ?>"><?= $r['nombre'] === 'admin' ? 'Ver' : 'Editar' ?></a></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            <?php ui_seccion_fin(); ?>
        </div>
    </div>
<?php else: ?>
    <form method="POST" action="index.php?mod=roles&amp;rol=<?= (int) $rolEdicion['id_rol'] ?>" class="grid gap-6 xl:grid-cols-3">
        <?= csrfCampo() ?>
        <input type="hidden" name="accion" value="guardar">
        <input type="hidden" name="id_rol" value="<?= (int) $rolEdicion['id_rol'] ?>">

        <div class="xl:col-span-1">
            <?php ui_seccion('Datos del rol'); ?>
                <div class="space-y-3 p-5">
                    <div>
                        <span class="label">Nombre</span>
                        <p class="text-base font-bold text-stone-900"><?= e($rolEdicion['nombre']) ?></p>
                    </div>
                    <div>
                        <label class="label" for="descripcion">Descripción</label>
                        <input id="descripcion" name="descripcion" maxlength="200" class="input" <?= $esAdmin ? 'disabled' : '' ?>
                               value="<?= e((string) ($rolEdicion['descripcion'] ?? '')) ?>">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="label" for="nivel">Nivel (1-10)</label>
                            <input id="nivel" name="nivel" type="number" min="1" max="10" class="input" <?= $esAdmin ? 'disabled' : 'required' ?>
                                   value="<?= (int) $rolEdicion['nivel_acceso'] ?>">
                        </div>
                        <div>
                            <label class="label" for="perfil">Perfil</label>
                            <select id="perfil" name="perfil" class="input" <?= $esAdmin ? 'disabled' : '' ?>>
                                <?php foreach (ROLES_STAFF as $p): ?>
                                    <option value="<?= e($p) ?>" <?= $rolEdicion['perfil_bd'] === $p ? 'selected' : '' ?>><?= e(ucfirst($p)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <p class="rounded-xl bg-stone-50 p-3 text-xs text-stone-600" id="perfil-info"></p>
                    <?php if (!$esAdmin): ?>
                        <p class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
                            El perfil decide con qué cuenta de MySQL se conectan las personas de este rol. El perfil <strong>admin</strong> otorga todos los privilegios de la base de datos.
                        </p>
                        <label class="flex items-center gap-2 text-sm font-medium text-stone-700">
                            <input type="checkbox" name="activo" value="1" class="rounded border-stone-300" <?= (int) $rolEdicion['activo'] === 1 ? 'checked' : '' ?>>
                            Rol activo (las personas con un rol inactivo no pueden iniciar sesión)
                        </label>
                        <button type="submit" class="btn btn-primary w-full">Guardar rol y actividades</button>
                    <?php else: ?>
                        <p class="rounded-xl border border-stone-200 bg-stone-50 p-3 text-xs text-stone-600">
                            El rol <strong>admin</strong> siempre tiene todas las actividades y no se puede modificar ni desactivar.
                        </p>
                    <?php endif; ?>
                </div>
            <?php ui_seccion_fin(); ?>
        </div>

        <div class="space-y-6 xl:col-span-2">
            <?php foreach ($grupos as $grupo => $lista): ?>
                <?php ui_seccion($grupo); ?>
                    <div class="grid gap-3 p-5 md:grid-cols-2">
                        <?php foreach ($lista as $a):
                            $idA = (int) $a['id_actividad'];
                            $marcada = $esAdmin || isset($asignadas[$idA]);
                            $compatible = roles_compatible($a, (string) $rolEdicion['perfil_bd']); ?>
                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-stone-200 p-3 transition hover:bg-stone-50 <?= $compatible || $esAdmin ? '' : 'opacity-50' ?>">
                                <input type="checkbox" name="act[]" value="<?= $idA ?>" data-perfiles="<?= e((string) $a['perfiles']) ?>"
                                       class="mt-1 rounded border-stone-300"
                                       <?= $marcada && ($compatible || $esAdmin) ? 'checked' : '' ?>
                                       <?= $esAdmin || !$compatible ? 'disabled' : '' ?>>
                                <span class="min-w-0">
                                    <span class="block text-sm font-bold text-stone-900"><?= e($a['nombre']) ?></span>
                                    <span class="block text-xs text-stone-500"><?= e((string) $a['descripcion']) ?></span>
                                    <code class="mt-1 inline-block rounded bg-stone-100 px-1.5 py-0.5 text-[11px] text-stone-600"><?= e($a['codigo']) ?></code>
                                    <span class="mt-1 block text-[11px] text-stone-400">Perfiles: <?= e(str_replace(',', ', ', (string) $a['perfiles'])) ?></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php ui_seccion_fin(); ?>
            <?php endforeach; ?>
        </div>
    </form>
    <script>
        (function () {
            var info = <?= json_encode(ROLES_PERFIL_INFO, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
            var sel = document.getElementById('perfil');
            var out = document.getElementById('perfil-info');
            var esAdmin = <?= $esAdmin ? 'true' : 'false' ?>;
            if (!sel) { return; }
            var cajas = document.querySelectorAll('input[data-perfiles]');
            function aplicar() {
                if (out) { out.textContent = info[sel.value] || ''; }
                if (esAdmin) { return; }
                Array.prototype.forEach.call(cajas, function (cb) {
                    var ok = cb.getAttribute('data-perfiles').split(',').indexOf(sel.value) >= 0;
                    cb.disabled = !ok;
                    if (!ok) { cb.checked = false; }
                    var l = cb.closest('label');
                    if (l) { l.classList.toggle('opacity-50', !ok); }
                });
            }
            sel.addEventListener('change', aplicar);
            aplicar();
        })();
    </script>
<?php endif; ?>
<?php layoutFin(); ?>
