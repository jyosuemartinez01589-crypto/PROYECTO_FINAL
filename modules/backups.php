<?php
// modules/backups.php — Respaldos de la base de datos (solo admin)

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/backup.php';

requerirActividad('respaldos.gestionar');

// ---- Descarga (GET) ------------------------------------------------
if (isset($_GET['descargar'])) {
    $ruta = backupRutaSegura((string) $_GET['descargar']);

    if ($ruta === null) {
        setFlash('warning', 'El archivo solicitado no existe.');
        redirect('index.php?mod=backups');
    }

    backupLog('INFO', 'Descarga de ' . basename($ruta) . ' por ' . usuarioActual());
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="' . basename($ruta) . '"');
    header('Content-Length: ' . filesize($ruta));
    header('X-Content-Type-Options: nosniff');
    readfile($ruta);
    exit;
}

// ---- Crear respaldo (POST) -----------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValido($_POST['csrf'] ?? null)) {
        setFlash('warning', 'La sesión del formulario expiró. Intenta de nuevo.');
        redirect('index.php?mod=backups');
    }

    $tipo = (string) ($_POST['tipo'] ?? 'full');
    set_time_limit(300);
    $r = ejecutarBackup($tipo);

    // Deja huella en la bitácora de auditoría de la base de datos.
    seguro(function () use ($r, $tipo) {
        conexionApp()->prepare(
            "INSERT INTO auditoria (usuario, tabla, accion, detalles)
             VALUES (:u, 'backups', :a, :d)"
        )->execute([
            ':u' => mb_substr(usuarioActual() . ' (web)', 0, 100),
            ':a' => $r['ok'] ? 'BACKUP' : 'BACKUP_FALLIDO',
            ':d' => $r['ok'] ? "tipo=$tipo | archivo={$r['archivo']} | " . backupFormatoTamano($r['tamano']) : "tipo=$tipo | {$r['error']}",
        ]);
    }, null, 'registro en auditoría');

    if ($r['ok']) {
        setFlash('success', 'Respaldo creado: ' . $r['archivo'] . ' (' . backupFormatoTamano($r['tamano']) . ').');
    } else {
        setFlash('error', 'No se pudo crear el respaldo: ' . $r['error']);
    }
    redirect('index.php?mod=backups');
}

// ---- Vista ----------------------------------------------------------
$respaldos  = listarBackups();
$cfg        = backupConfig();
$mysqldump  = localizarMysqldump();
$cnfOk      = is_file($cfg['cnf']);
$logLineas  = backupUltimasLineasLog(12);

layoutInicio('Respaldos de la base de datos', 'Copias comprimidas (.sql.gz) de la base "' . $cfg['db'] . '"');
?>
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
    <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm lg:col-span-2">
        <h2 class="font-semibold text-slate-900 mb-3">Crear respaldo ahora</h2>
        <form method="POST" class="flex flex-wrap items-end gap-3">
            <?= csrfCampo() ?>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1" for="tipo">Tipo</label>
                <select id="tipo" name="tipo" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="full">Completo (estructura + datos + rutinas + triggers)</option>
                    <option value="schema">Solo estructura</option>
                    <option value="data">Solo datos</option>
                </select>
            </div>
            <button type="submit" <?= (!$cnfOk || $mysqldump === null) ? 'disabled' : '' ?>
                    class="rounded-lg bg-amber-600 hover:bg-amber-700 disabled:bg-slate-300 text-white text-sm font-medium px-4 py-2.5">
                Crear respaldo
            </button>
        </form>
        <p class="text-xs text-slate-500 mt-3">
            Retención: <?= (int) $cfg['retencion_dias'] ?> días (siempre se conservan los <?= (int) $cfg['min_conservar'] ?> más recientes).
            Los respaldos contienen hashes de contraseñas: guárdalos en un lugar protegido.
        </p>
    </section>

    <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <h2 class="font-semibold text-slate-900 mb-3">Estado</h2>
        <ul class="text-sm space-y-1.5">
            <li class="<?= $mysqldump !== null ? 'text-emerald-700' : 'text-rose-600' ?>">
                <?= $mysqldump !== null ? '✔ mysqldump encontrado' : '✘ mysqldump no encontrado (ajusta config/backup.php)' ?>
            </li>
            <li class="<?= $cnfOk ? 'text-emerald-700' : 'text-rose-600' ?>">
                <?= $cnfOk ? '✔ Credenciales de respaldo configuradas' : '✘ Falta config/mysql-backup.cnf' ?>
            </li>
            <li class="<?= is_writable($cfg['dir']) ? 'text-emerald-700' : 'text-rose-600' ?>">
                <?= is_writable($cfg['dir']) ? '✔ Carpeta Backups/ con escritura' : '✘ Backups/ sin permisos de escritura' ?>
            </li>
        </ul>
    </section>
</div>

<section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm mb-6">
    <h2 class="font-semibold text-slate-900 mb-3">Respaldos disponibles (<?= count($respaldos) ?>)</h2>
    <?php if ($respaldos === []): ?>
        <p class="text-sm text-slate-500">Todavía no hay respaldos.</p>
    <?php else: ?>
        <table class="w-full text-sm">
            <thead><tr class="text-left text-slate-500 border-b"><th class="py-1.5">Archivo</th><th>Tipo</th><th>Fecha</th><th class="text-right">Tamaño</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($respaldos as $b): ?>
                <tr class="border-b border-slate-100">
                    <td class="py-1.5 font-mono text-xs"><?= e($b['nombre']) ?></td>
                    <td><?= e(ucfirst($b['tipo'])) ?></td>
                    <td class="whitespace-nowrap"><?= e(date('d/m/Y H:i', $b['fecha_ts'])) ?></td>
                    <td class="text-right"><?= e($b['tamano_legible']) ?></td>
                    <td class="text-right">
                        <a class="text-amber-700 hover:underline" href="index.php?mod=backups&descargar=<?= e(rawurlencode($b['nombre'])) ?>">Descargar</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
    <h2 class="font-semibold text-slate-900 mb-3">Bitácora de respaldos</h2>
    <?php if ($logLineas === []): ?>
        <p class="text-sm text-slate-500">Sin registros.</p>
    <?php else: ?>
        <pre class="text-xs bg-slate-50 rounded-lg p-3 overflow-x-auto"><?= e(implode("\n", $logLineas)) ?></pre>
    <?php endif; ?>
</section>
<?php layoutFin();
