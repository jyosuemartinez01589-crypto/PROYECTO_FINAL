<?php
// index.php (raíz del proyecto)
//
// Punto de entrada del sistema:
//   - Si no hay sesión, manda al login.
//   - ?mod=nombre  -> carga modules/nombre/index.php (si existe y el rol tiene permiso).
//   - ?mod=dashboard (por defecto) -> modules/dashboard/index.php si existe;
//     si no, muestra el panel de inicio incluido aquí.

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';

// Cambia a 'modules/auth/login_gris.php' si quieres usar el login gris.
const INDEX_LOGIN_URL = 'modules/auth/login.php';

iniciarSesionSegura();
requerirLogin(INDEX_LOGIN_URL);

/* ------------------------------------------------------------------ */
/* Cerrar sesión (POST + CSRF)                                         */
/* ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'salir') {
    if (csrfValido($_POST['csrf'] ?? null)) {
        cerrarSesion();
        redirect(INDEX_LOGIN_URL);
    }
    setFlash('warning', 'La sesión del formulario expiró. Intenta de nuevo.');
    redirect('index.php?mod=dashboard');
}

/* ------------------------------------------------------------------ */
/* Localiza el archivo de un módulo                                    */
/* Acepta carpeta (modules/x/index.php) o archivo plano (modules/x.php) */
/* ------------------------------------------------------------------ */
function indexArchivoModulo(string $mod): ?string
{
    if ($mod === 'auth' || $mod === 'dashboards') {
        return null;
    }

    foreach ([
        __DIR__ . '/modules/' . $mod . '/index.php',
        __DIR__ . '/modules/' . $mod . '.php',
    ] as $ruta) {
        if (is_file($ruta)) {
            return $ruta;
        }
    }

    return null;
}

/* ------------------------------------------------------------------ */
/* Módulos disponibles para el rol actual (según includes/permisos.php) */
/* ------------------------------------------------------------------ */
function indexModulosVisibles(): array
{
    $lista = [];

    foreach (array_keys(MODULOS) as $nombre) {
        if ($nombre === 'dashboard') {
            continue;
        }
        if (indexArchivoModulo($nombre) === null || !puedeAcceder($nombre)) {
            continue;
        }

        $lista[] = $nombre;
    }

    return $lista;
}

/* ------------------------------------------------------------------ */
/* Router                                                              */
/* ------------------------------------------------------------------ */
$mod = strtolower((string) ($_GET['mod'] ?? 'dashboard'));

// Solo letras, números y guion bajo: evita rutas como ../../algo.
if (!preg_match('/^[a-z0-9_]+$/', $mod)) {
    $mod = 'dashboard';
}

$archivo = indexArchivoModulo($mod);

if ($mod !== 'dashboard' && ($archivo === null || !puedeAcceder($mod))) {
    setFlash('warning', 'No tienes permiso para abrir esa sección o no existe.');
    redirect('index.php?mod=dashboard');
}

if ($archivo !== null) {
    // El módulo se encarga de su propia vista.
    require $archivo;
    exit;
}

/* ------------------------------------------------------------------ */
/* Dashboard por defecto                                               */
/* ------------------------------------------------------------------ */
$flash   = getFlash();
$modulos = indexModulosVisibles();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Taquería — Panel</title>
    <style>
        :root {
            --fondo: #f4f4f5;
            --tarjeta: #ffffff;
            --texto: #18181b;
            --suave: #71717a;
            --borde: #e4e4e7;
            --acento: #c2410c;
            --exito-bg: #dcfce7;  --exito-tx: #166534;
            --aviso-bg: #fef3c7;  --aviso-tx: #92400e;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --fondo: #18181b;
                --tarjeta: #27272a;
                --texto: #fafafa;
                --suave: #a1a1aa;
                --borde: #3f3f46;
                --acento: #fb923c;
                --exito-bg: #14532d;  --exito-tx: #bbf7d0;
                --aviso-bg: #78350f;  --aviso-tx: #fde68a;
            }
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            background: var(--fondo);
            color: var(--texto);
        }
        header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding: 1rem 1.5rem;
            background: var(--tarjeta);
            border-bottom: 1px solid var(--borde);
        }
        header h1 { margin: 0; font-size: 1.25rem; }
        .usuario { display: flex; align-items: center; gap: .75rem; font-size: .9rem; color: var(--suave); }
        .usuario strong { color: var(--texto); }
        .btn-salir {
            padding: .45rem .9rem;
            border: 1px solid var(--borde);
            border-radius: 8px;
            background: transparent;
            color: var(--texto);
            font: inherit;
            cursor: pointer;
        }
        .btn-salir:hover { border-color: var(--acento); color: var(--acento); }
        main { max-width: 960px; margin: 0 auto; padding: 1.5rem; }
        .alerta { padding: .75rem 1rem; border-radius: 8px; margin-bottom: 1.25rem; font-size: .95rem; }
        .alerta-exito { background: var(--exito-bg); color: var(--exito-tx); }
        .alerta-aviso { background: var(--aviso-bg); color: var(--aviso-tx); }
        h2 { margin: 0 0 1rem; font-size: 1.1rem; }
        .modulos {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 1rem;
        }
        .modulo {
            display: block;
            padding: 1.25rem;
            background: var(--tarjeta);
            border: 1px solid var(--borde);
            border-radius: 12px;
            color: var(--texto);
            text-decoration: none;
            font-weight: 600;
        }
        .modulo:hover { border-color: var(--acento); color: var(--acento); }
        .vacio { color: var(--suave); }
    </style>
</head>
<body>
    <header>
        <h1>Taquería</h1>
        <div class="usuario">
            <span><strong><?= e(usuarioActual()) ?></strong> · <?= e(rolActual()) ?></span>
            <form method="POST" action="index.php">
                <?= csrfCampo() ?>
                <input type="hidden" name="accion" value="salir">
                <button type="submit" class="btn-salir">Cerrar sesión</button>
            </form>
        </div>
    </header>

    <main>
        <?php if ($flash): ?>
            <div class="alerta <?= $flash['tipo'] === 'success' ? 'alerta-exito' : 'alerta-aviso' ?>" role="status">
                <?= e($flash['mensaje']) ?>
            </div>
        <?php endif; ?>

        <h2>Módulos</h2>

        <?php if ($modulos): ?>
            <nav class="modulos" aria-label="Módulos del sistema">
                <?php foreach ($modulos as $m): ?>
                    <a class="modulo" href="index.php?mod=<?= e($m) ?>">
                        <?= e(ucfirst(str_replace('_', ' ', $m))) ?>
                    </a>
                <?php endforeach; ?>
            </nav>
        <?php else: ?>
            <p class="vacio">
                Todavía no hay módulos disponibles para tu rol. Crea una carpeta
                <code>modules/nombre/index.php</code> y dale permiso en <code>permisos.php</code>.
            </p>
        <?php endif; ?>
    </main>
</body>
</html>