<?php
// includes/layout.php
// Encabezado, menú por rol y pie compartidos por los módulos de index.php.

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/csrf.php';

function ui_tarjeta(string $titulo, string $valor, string $detalle = '', string $color = 'text-slate-900'): void
{
    ?>
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <p class="text-xs font-semibold uppercase tracking-wider text-slate-500"><?= e($titulo) ?></p>
        <p class="text-2xl font-bold <?= e($color) ?> mt-2"><?= e($valor) ?></p>
        <?php if ($detalle !== ''): ?>
            <p class="text-xs text-slate-500 mt-1"><?= e($detalle) ?></p>
        <?php endif; ?>
    </div>
    <?php
}

function ui_badge_estado(string $estado): string
{
    $colores = [
        'pendiente'  => 'bg-amber-100 text-amber-800',
        'preparando' => 'bg-sky-100 text-sky-800',
        'listo'      => 'bg-emerald-100 text-emerald-800',
        'entregado'  => 'bg-slate-100 text-slate-700',
        'cancelado'  => 'bg-rose-100 text-rose-700',
        'libre'      => 'bg-emerald-100 text-emerald-800',
        'ocupada'    => 'bg-rose-100 text-rose-700',
    ];
    $clase = $colores[$estado] ?? 'bg-slate-100 text-slate-700';

    return '<span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-medium ' . $clase . '">'
        . e(ucfirst($estado)) . '</span>';
}

function layoutInicio(string $titulo, string $subtitulo = ''): void
{
    $flash  = getFlash();
    $menu   = modulosMenu(rolActual());
    $actual = strtolower(trim((string) ($_GET['mod'] ?? $_GET['page'] ?? 'dashboard')));
    $nivel  = (int) ($_SESSION['nivel_acceso'] ?? 0);

    $coloresFlash = [
        'success' => 'bg-emerald-50 border-emerald-200 text-emerald-800',
        'warning' => 'bg-amber-50 border-amber-200 text-amber-800',
        'error'   => 'bg-rose-50 border-rose-200 text-rose-700',
    ];
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Taquería — <?= e($titulo) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-800">
    <header class="bg-white border-b border-slate-200">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3 flex flex-wrap items-center justify-between gap-3">
            <nav class="flex flex-wrap items-center gap-1">
                <span class="font-bold text-slate-900 mr-3">Taquería</span>
                <?php foreach ($menu as $clave => $etiqueta): ?>
                    <a href="index.php?mod=<?= e($clave) ?>"
                       class="rounded-lg px-3 py-1.5 text-sm font-medium <?= $clave === $actual ? 'bg-amber-100 text-amber-800' : 'text-slate-600 hover:bg-slate-100' ?>">
                        <?= e($etiqueta) ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            <div class="flex items-center gap-3 text-sm">
                <span class="text-slate-600">
                    <span class="font-medium text-slate-800"><?= e(usuarioActual()) ?></span>
                    · <?= e(ucfirst(rolActual())) ?><?= $nivel > 0 ? ' (nivel ' . $nivel . ')' : '' ?>
                </span>
                <a href="modules/auth/logout.php"
                   class="rounded-lg border border-slate-300 px-3 py-1.5 font-medium text-slate-700 hover:bg-slate-100">
                    Cerrar sesión
                </a>
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-slate-900 tracking-tight"><?= e($titulo) ?></h1>
            <?php if ($subtitulo !== ''): ?>
                <p class="text-sm text-slate-500 mt-1"><?= e($subtitulo) ?></p>
            <?php endif; ?>
        </div>

        <?php if ($flash): ?>
            <div class="mb-6 rounded-xl border p-4 text-sm <?= $coloresFlash[$flash['tipo']] ?? $coloresFlash['warning'] ?>">
                <?= e($flash['mensaje']) ?>
            </div>
        <?php endif; ?>

        <?php foreach (erroresDashboard() as $err): ?>
            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700">
                <?= e($err) ?>
            </div>
        <?php endforeach; ?>
    <?php
}

function layoutFin(): void
{
    ?>
    </main>
</body>
</html>
    <?php
}
