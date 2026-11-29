<?php
// includes/layout.php
// Estructura visual compartida (barra lateral, cabecera, alertas) y los
// componentes de interfaz que usan todos los modulos y paneles.
// Estilos: Tailwind por CDN + clases de componentes definidas abajo
// (.card, .btn, .input, .tbl, ...).

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/csrf.php';

/* ------------------------------------------------------------------ */
/* Componentes                                                         */
/* ------------------------------------------------------------------ */

/** Tarjeta de indicador (compatible con el uso anterior; icono opcional). */
function ui_tarjeta(string $titulo, string $valor, string $detalle = '', string $color = 'text-stone-900', string $icono = ''): void
{
    ?>
    <div class="card p-5 relative overflow-hidden">
        <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-brand-500 to-amber-400"></div>
        <div class="flex items-start justify-between gap-3">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-stone-500"><?= e($titulo) ?></p>
            <?php if ($icono !== ''): ?>
                <span class="grid h-9 w-9 place-items-center rounded-xl bg-brand-50 text-lg"><?= $icono ?></span>
            <?php endif; ?>
        </div>
        <p class="mt-2 text-2xl font-bold tracking-tight <?= e($color) ?>"><?= e($valor) ?></p>
        <?php if ($detalle !== ''): ?>
            <p class="mt-1 text-xs text-stone-500"><?= e($detalle) ?></p>
        <?php endif; ?>
    </div>
    <?php
}

function ui_badge_estado(string $estado): string
{
    $colores = [
        'pendiente'     => 'bg-amber-100 text-amber-800 ring-amber-200',
        'preparando'    => 'bg-sky-100 text-sky-800 ring-sky-200',
        'listo'         => 'bg-emerald-100 text-emerald-800 ring-emerald-200',
        'entregado'     => 'bg-stone-100 text-stone-700 ring-stone-200',
        'cancelado'     => 'bg-rose-100 text-rose-700 ring-rose-200',
        'libre'         => 'bg-emerald-100 text-emerald-800 ring-emerald-200',
        'ocupada'       => 'bg-rose-100 text-rose-700 ring-rose-200',
        'recibida'      => 'bg-emerald-100 text-emerald-800 ring-emerald-200',
        'local'         => 'bg-stone-100 text-stone-700 ring-stone-200',
        'linea'         => 'bg-violet-100 text-violet-800 ring-violet-200',
        'efectivo'      => 'bg-emerald-100 text-emerald-800 ring-emerald-200',
        'tarjeta'       => 'bg-sky-100 text-sky-800 ring-sky-200',
        'transferencia' => 'bg-violet-100 text-violet-800 ring-violet-200',
    ];
    $clase = $colores[$estado] ?? 'bg-stone-100 text-stone-700 ring-stone-200';
    $texto = $estado === 'linea' ? 'En línea' : ucfirst($estado);

    return '<span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset '
        . $clase . '"><span class="h-1.5 w-1.5 rounded-full bg-current opacity-70"></span>' . e($texto) . '</span>';
}

/** Abre una tarjeta de seccion con titulo y acciones opcionales (HTML de confianza). */
function ui_seccion(string $titulo, string $subtitulo = '', string $acciones = ''): void
{
    ?>
    <section class="card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-100 px-5 py-4">
            <div>
                <h2 class="text-sm font-bold text-stone-900"><?= e($titulo) ?></h2>
                <?php if ($subtitulo !== ''): ?>
                    <p class="mt-0.5 text-xs text-stone-500"><?= e($subtitulo) ?></p>
                <?php endif; ?>
            </div>
            <?php if ($acciones !== ''): ?>
                <div class="flex flex-wrap items-center gap-2"><?= $acciones ?></div>
            <?php endif; ?>
        </div>
    <?php
}

function ui_seccion_fin(): void
{
    echo "</section>\n";
}

function ui_vacio(string $mensaje, string $icono = '🍽️'): void
{
    ?>
    <div class="px-5 py-10 text-center">
        <div class="text-3xl"><?= $icono ?></div>
        <p class="mt-2 text-sm text-stone-500"><?= e($mensaje) ?></p>
    </div>
    <?php
}

/** Acceso rapido (tarjeta enlace) para los paneles. */
function ui_acceso(string $mod, string $icono, string $titulo, string $texto = ''): void
{
    if (!puedeAcceder($mod)) {
        return;
    }
    ?>
    <a href="index.php?mod=<?= e($mod) ?>"
       class="card group flex items-start gap-3 p-4 transition hover:-translate-y-0.5 hover:border-brand-500/60 hover:shadow-md">
        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-brand-50 text-xl transition group-hover:bg-brand-100"><?= $icono ?></span>
        <span class="min-w-0">
            <span class="block text-sm font-bold text-stone-900"><?= e($titulo) ?></span>
            <?php if ($texto !== ''): ?>
                <span class="mt-0.5 block text-xs text-stone-500"><?= e($texto) ?></span>
            <?php endif; ?>
        </span>
    </a>
    <?php
}

/** Mensaje de un error de la BD: si es un SIGNAL de negocio (45000) lo muestra tal cual. */
function ui_mensaje_error(Throwable $e, string $generico = 'No se pudo completar la operación.'): string
{
    $info = $e instanceof PDOException ? $e->errorInfo : null;

    if (is_array($info) && ($info[0] ?? '') === '45000' && !empty($info[2])) {
        return (string) $info[2];
    }

    if (is_array($info) && (int) ($info[1] ?? 0) === 3819) {
        return 'Alguno de los datos no cumple las reglas de la base de datos.';
    }

    error_log('[taqueria] ' . $generico . ' ' . $e->getMessage());

    return $generico;
}

/**
 * Texto de un error para mostrarlo a la persona: si es un error de la BD usa
 * ui_mensaje_error() (los SIGNAL de negocio se muestran tal cual); si es un
 * RuntimeException de validacion de la app, su mensaje; si no, uno generico.
 * (PDOException hereda de RuntimeException, por eso se revisa primero.)
 */
function ui_error_usuario(Throwable $e, string $generico = 'No se pudo completar la operación.'): string
{
    if ($e instanceof PDOException) {
        return ui_mensaje_error($e, $generico);
    }

    if ($e instanceof RuntimeException) {
        return $e->getMessage();
    }

    error_log('[taqueria] ' . $generico . ' ' . $e->getMessage());

    return $generico;
}

/** Formulario GET de rango de fechas para el area de acciones de layoutInicio(). */
function ui_filtro_fechas(string $mod, string $desde, string $hasta): string
{
    return '<form method="GET" action="index.php" class="flex flex-wrap items-end gap-2">'
        . '<input type="hidden" name="mod" value="' . e($mod) . '">'
        . '<div><label class="label" for="f-desde">Desde</label>'
        . '<input id="f-desde" type="date" name="desde" value="' . e($desde) . '" class="input"></div>'
        . '<div><label class="label" for="f-hasta">Hasta</label>'
        . '<input id="f-hasta" type="date" name="hasta" value="' . e($hasta) . '" class="input"></div>'
        . '<button type="submit" class="btn btn-dark">Filtrar</button>'
        . '</form>';
}

/** Valida un monto en pesos (> 0, hasta 2 decimales). Devuelve "123.45" o null. */
function ui_monto(mixed $valor, float $max = 99999999.99): ?string
{
    $v = trim((string) $valor);

    if ($v === '' || !preg_match('/^\d+(\.\d{1,2})?$/', $v)) {
        return null;
    }

    $n = (float) $v;

    return ($n > 0 && $n <= $max) ? number_format($n, 2, '.', '') : null;
}

/** Rango de fechas ?desde=&hasta= (YYYY-MM-DD); por defecto, el mes actual. */
function ui_rango_fechas(): array
{
    $valida = static function (string $f): bool {
        $d = DateTime::createFromFormat('Y-m-d', $f);

        return $d !== false && $d->format('Y-m-d') === $f;
    };
    $desde = (string) ($_GET['desde'] ?? '');
    $hasta = (string) ($_GET['hasta'] ?? '');

    if (!$valida($desde)) {
        $desde = date('Y-m-01');
    }

    if (!$valida($hasta)) {
        $hasta = date('Y-m-d');
    }

    if ($desde > $hasta) {
        [$desde, $hasta] = [$hasta, $desde];
    }

    return [$desde, $hasta];
}

/* ------------------------------------------------------------------ */
/* Estructura de la pagina                                             */
/* ------------------------------------------------------------------ */

function layoutInicio(string $titulo, string $subtitulo = '', string $acciones = ''): void
{
    $flash  = getFlash();
    $menu   = modulosMenu();
    $actual = strtolower(trim((string) ($_GET['mod'] ?? $_GET['page'] ?? 'dashboard')));
    $padre  = MODULOS[$actual]['padre'] ?? null;
    $nivel  = (int) ($_SESSION['nivel_acceso'] ?? 0);
    $inicial = strtoupper(substr(usuarioActual() !== '' ? usuarioActual() : '?', 0, 1));

    $coloresFlash = [
        'success' => 'bg-emerald-50 border-emerald-200 text-emerald-800',
        'warning' => 'bg-amber-50 border-amber-200 text-amber-800',
        'error'   => 'bg-rose-50 border-rose-200 text-rose-700',
    ];
    $iconosFlash = ['success' => '✅', 'warning' => '⚠️', 'error' => '⛔'];
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Taquería — <?= e($titulo) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'ui-sans-serif', 'system-ui', 'Segoe UI', 'Roboto', 'sans-serif'] },
                    colors: {
                        brand: { 50: '#fff7ed', 100: '#ffedd5', 200: '#fed7aa', 500: '#f97316', 600: '#ea580c', 700: '#c2410c', 900: '#7c2d12' }
                    }
                }
            }
        };
    </script>
    <style type="text/tailwindcss">
        @layer base {
            body { @apply bg-stone-100 text-stone-800 antialiased; }
        }
        @layer components {
            .card { @apply rounded-2xl border border-stone-200 bg-white shadow-sm; }
            .btn { @apply inline-flex items-center justify-center gap-2 rounded-xl px-4 py-2 text-sm font-semibold transition focus:outline-none focus:ring-2 focus:ring-brand-500/40 disabled:cursor-not-allowed disabled:opacity-50; }
            .btn-primary { @apply bg-brand-600 text-white shadow-sm hover:bg-brand-700; }
            .btn-dark { @apply bg-stone-900 text-white hover:bg-stone-700; }
            .btn-ghost { @apply border border-stone-300 bg-white text-stone-700 hover:bg-stone-50; }
            .btn-danger { @apply bg-rose-600 text-white hover:bg-rose-700; }
            .btn-ok { @apply bg-emerald-600 text-white hover:bg-emerald-700; }
            .btn-sm { @apply px-3 py-1.5 text-xs; }
            .input { @apply w-full rounded-xl border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900 placeholder-stone-400 shadow-sm focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30; }
            .label { @apply mb-1 block text-xs font-semibold uppercase tracking-wide text-stone-500; }
            .tbl { @apply w-full text-sm; }
            .tbl thead th { @apply bg-stone-50 px-4 py-2.5 text-left text-[11px] font-semibold uppercase tracking-wider text-stone-500; }
            .tbl tbody td { @apply border-t border-stone-100 px-4 py-3 align-middle; }
            .tbl tbody tr:hover { @apply bg-stone-50/70; }
        }
    </style>
    <style>
        /* Mejora tambien las pantallas que aun usan clases sueltas de Tailwind. */
        main .rounded-xl.bg-white.border,
        main .rounded-2xl.bg-white.border {
            border-radius: 1rem;
            border-color: #e7e5e4;
            box-shadow: 0 1px 2px rgba(28, 25, 23, .04), 0 10px 24px -14px rgba(28, 25, 23, .18);
        }
        main table thead th { font-size: .7rem; letter-spacing: .05em; text-transform: uppercase; }
        main input:not([type=checkbox]):not([type=radio]):focus,
        main select:focus, main textarea:focus { outline: none; border-color: #f97316; box-shadow: 0 0 0 3px rgba(249, 115, 22, .25); }
    </style>
</head>
<body class="font-sans">
<div class="min-h-screen lg:flex">

    <!-- Fondo oscuro del menu en celular -->
    <div id="menu-fondo" class="fixed inset-0 z-30 hidden bg-stone-900/50 lg:hidden"></div>

    <!-- Barra lateral -->
    <aside id="menu"
           class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col bg-stone-900 text-stone-300 transition-transform lg:sticky lg:top-0 lg:h-screen lg:translate-x-0">
        <div class="flex items-center gap-3 px-5 py-5">
            <span class="grid h-10 w-10 place-items-center rounded-xl bg-brand-600 text-xl shadow-lg">🌮</span>
            <div>
                <p class="text-base font-bold leading-tight text-white">Taquería</p>
                <p class="text-[11px] uppercase tracking-widest text-stone-500">Sistema operativo</p>
            </div>
        </div>

        <nav class="flex-1 space-y-1 overflow-y-auto px-3 pb-4">
            <?php foreach ($menu as $clave => $m):
                $activo = $clave === $actual || $clave === $padre; ?>
                <a href="index.php?mod=<?= e($clave) ?>"
                   class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition <?= $activo ? 'bg-brand-600 text-white shadow' : 'text-stone-300 hover:bg-stone-800 hover:text-white' ?>">
                    <span class="w-5 text-center text-base"><?= $m['icon'] ?></span>
                    <span><?= e($m['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="border-t border-stone-800 p-4">
            <div class="flex items-center gap-3">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-stone-700 text-sm font-bold text-white"><?= e($inicial) ?></span>
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-white"><?= e(usuarioActual()) ?></p>
                    <p class="truncate text-xs text-stone-400">
                        <?= e(ucfirst(rolNombreActual())) ?><?= $nivel > 0 ? ' · nivel ' . $nivel : '' ?>
                    </p>
                </div>
            </div>
            <a href="modules/auth/logout.php"
               class="mt-3 flex w-full items-center justify-center gap-2 rounded-xl border border-stone-700 px-3 py-2 text-sm font-medium text-stone-200 transition hover:bg-stone-800">
                ⏻ Cerrar sesión
            </a>
        </div>
    </aside>

    <div class="min-w-0 flex-1">
        <!-- Barra superior en celular -->
        <header class="sticky top-0 z-20 flex items-center gap-3 border-b border-stone-200 bg-white/90 px-4 py-3 backdrop-blur lg:hidden">
            <button id="menu-boton" type="button" aria-label="Abrir menú"
                    class="grid h-10 w-10 place-items-center rounded-xl border border-stone-300 text-lg">☰</button>
            <span class="font-bold text-stone-900">🌮 Taquería</span>
        </header>

        <main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
            <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-stone-900"><?= e($titulo) ?></h1>
                    <?php if ($subtitulo !== ''): ?>
                        <p class="mt-1 text-sm text-stone-500"><?= e($subtitulo) ?></p>
                    <?php endif; ?>
                </div>
                <?php if ($acciones !== ''): ?>
                    <div class="flex flex-wrap items-center gap-2"><?= $acciones ?></div>
                <?php endif; ?>
            </div>

            <?php if ($flash): ?>
                <div class="mb-6 flex items-start gap-3 rounded-2xl border p-4 text-sm <?= $coloresFlash[$flash['tipo']] ?? $coloresFlash['warning'] ?>">
                    <span><?= $iconosFlash[$flash['tipo']] ?? '⚠️' ?></span>
                    <span><?= e($flash['mensaje']) ?></span>
                </div>
            <?php endif; ?>

            <?php foreach (erroresDashboard() as $err): ?>
                <div class="mb-4 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700">
                    <?= e($err) ?>
                </div>
            <?php endforeach; ?>
    <?php
}

function layoutFin(): void
{
    ?>
        </main>
    </div>
</div>
<script>
    (function () {
        var menu = document.getElementById('menu');
        var fondo = document.getElementById('menu-fondo');
        var boton = document.getElementById('menu-boton');
        function abrir(si) {
            if (!menu || !fondo) { return; }
            menu.classList.toggle('-translate-x-full', !si);
            fondo.classList.toggle('hidden', !si);
        }
        if (boton) { boton.addEventListener('click', function () { abrir(true); }); }
        if (fondo) { fondo.addEventListener('click', function () { abrir(false); }); }
    })();
</script>
</body>
</html>
    <?php
}
