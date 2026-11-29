<?php
// modules/auditoria.php — Bitácora de auditoría (admin y auditor, solo lectura)

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/layout.php';

requerirActividad('auditoria.ver');

const AUDITORIA_POR_PAGINA = 50;

$tablaFiltro  = trim((string) ($_GET['tabla'] ?? ''));
$accionFiltro = trim((string) ($_GET['accion'] ?? ''));
$pagina       = max(1, (int) ($_GET['p'] ?? 1));

$registros = $tablas = [];
$hayMas = false;

$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');

if ($pdo instanceof PDO) {
    $tablas = seguro(fn() => $pdo->query('SELECT DISTINCT tabla FROM auditoria ORDER BY tabla')->fetchAll(PDO::FETCH_COLUMN), [], 'tablas auditadas');

    $registros = seguro(function () use ($pdo, $tablaFiltro, $accionFiltro, $pagina) {
        $where = [];
        $params = [];

        if ($tablaFiltro !== '') {
            $where[] = 'tabla = :tabla';
            $params[':tabla'] = $tablaFiltro;
        }
        if ($accionFiltro !== '') {
            $where[] = 'accion LIKE :accion';
            $params[':accion'] = $accionFiltro . '%';
        }

        $sql = 'SELECT id_auditoria, fecha_hora, usuario, tabla, accion, LEFT(detalles, 400) AS detalles
                  FROM auditoria'
             . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . ' ORDER BY id_auditoria DESC LIMIT :limite OFFSET :offset';

        $st = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $st->bindValue($k, $v);
        }
        // Se pide una fila extra para saber si existe una página siguiente.
        $st->bindValue(':limite', AUDITORIA_POR_PAGINA + 1, PDO::PARAM_INT);
        $st->bindValue(':offset', ($pagina - 1) * AUDITORIA_POR_PAGINA, PDO::PARAM_INT);
        $st->execute();

        return $st->fetchAll();
    }, [], 'bitácora');

    if (count($registros) > AUDITORIA_POR_PAGINA) {
        $hayMas = true;
        array_pop($registros);
    }
}

$consulta = static fn(array $extra): string => 'index.php?' . http_build_query(array_filter(
    array_merge(['mod' => 'auditoria', 'tabla' => $tablaFiltro, 'accion' => $accionFiltro], $extra),
    fn($v) => $v !== '' && $v !== null
));

layoutInicio('Bitácora de auditoría', 'Cambios registrados por los triggers de la base de datos (solo lectura)');
?>
<form method="GET" class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm mb-6 flex flex-wrap items-end gap-3">
    <input type="hidden" name="mod" value="auditoria">
    <div>
        <label class="block text-sm font-medium text-slate-700 mb-1" for="tabla">Tabla</label>
        <select id="tabla" name="tabla" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
            <option value="">Todas</option>
            <?php foreach ($tablas as $t): ?>
                <option value="<?= e($t) ?>" <?= $t === $tablaFiltro ? 'selected' : '' ?>><?= e($t) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="block text-sm font-medium text-slate-700 mb-1" for="accion">Acción empieza con</label>
        <input id="accion" name="accion" type="text" maxlength="30" value="<?= e($accionFiltro) ?>"
               placeholder="INSERT, UPDATE, DELETE…"
               class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
    </div>
    <button type="submit" class="rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-sm font-medium px-4 py-2.5">Filtrar</button>
</form>

<section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
    <?php if ($registros === []): ?>
        <p class="text-sm text-slate-500">No hay registros con esos filtros.</p>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-slate-500 border-b"><th class="py-1.5">Fecha</th><th>Usuario</th><th>Tabla</th><th>Acción</th><th>Detalles</th></tr></thead>
                <tbody>
                <?php foreach ($registros as $r): ?>
                    <tr class="border-b border-slate-100 align-top">
                        <td class="py-1.5 whitespace-nowrap text-xs"><?= e($r['fecha_hora']) ?></td>
                        <td class="text-xs"><?= e($r['usuario']) ?></td>
                        <td><?= e($r['tabla']) ?></td>
                        <td><?= e($r['accion']) ?></td>
                        <td class="text-xs text-slate-600 break-words max-w-md"><?= e((string) $r['detalles']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="flex justify-between mt-4 text-sm">
            <?php if ($pagina > 1): ?>
                <a class="text-amber-700 hover:underline" href="<?= e($consulta(['p' => $pagina - 1])) ?>">← Más recientes</a>
            <?php else: ?><span></span><?php endif; ?>
            <span class="text-slate-500">Página <?= (int) $pagina ?></span>
            <?php if ($hayMas): ?>
                <a class="text-amber-700 hover:underline" href="<?= e($consulta(['p' => $pagina + 1])) ?>">Más antiguos →</a>
            <?php else: ?><span></span><?php endif; ?>
        </div>
    <?php endif; ?>
</section>
<?php layoutFin();
