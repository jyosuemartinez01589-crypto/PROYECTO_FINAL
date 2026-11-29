<?php
// modules/portal.php — Pedir en línea (cliente del portal)
// Arma el pedido con los botones + / − (un solo clic por cantidad), muestra
// el MONTO TOTAL (platillos + envío) y deja elegir la opción de pago.
// El servidor vuelve a calcular todo: nunca confía en el total del navegador.

require_once __DIR__ . '/../includes/pedidos_lib.php';

requerirCliente();

const PORTAL_METODOS = [
    'efectivo'      => ['💵', 'Efectivo', 'Pagas al recibir tu pedido'],
    'tarjeta'       => ['💳', 'Tarjeta', 'Terminal al momento de la entrega'],
    'transferencia' => ['🏦', 'Transferencia', 'Transfieres al entregar'],
];

$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');
$catalogo = [];

if ($pdo instanceof PDO) {
    $catalogo = seguro(fn() => pedido_catalogo($pdo), [], 'menú disponible');
}

$error = null;
$direccion = trim((string) ($_POST['direccion'] ?? ''));
$metodo = (string) ($_POST['metodo_pago'] ?? 'efectivo');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!csrfValido($_POST['csrf'] ?? null)) {
            throw new RuntimeException('La sesión del formulario expiró. Intenta de nuevo.');
        }

        if (!$pdo instanceof PDO) {
            throw new RuntimeException('No hay conexión con la base de datos.');
        }

        if (mb_strlen($direccion) < 3 || mb_strlen($direccion) > 200) {
            throw new RuntimeException('Escribe tu dirección de entrega (de 3 a 200 caracteres).');
        }

        if (!isset(PORTAL_METODOS[$metodo])) {
            throw new RuntimeException('Elige una opción de pago.');
        }

        $carrito = pedido_leer_carrito((string) ($_POST['carrito'] ?? ''), $catalogo);
        $total = round($carrito['subtotal'] + PORTAL_COSTO_ENVIO, 2);

        $folio = pedido_crear(
            $pdo,
            $carrito['items'],
            $total,
            (int) $_SESSION['usuario_id'],
            null,
            ['tipo' => 'linea', 'direccion' => $direccion, 'metodo_pago' => $metodo, 'envio' => PORTAL_COSTO_ENVIO]
        );

        setFlash('success', 'Pedido ' . $folio . ' recibido. Total a pagar: ' . formatoMoneda($total) . ' (' . PORTAL_METODOS[$metodo][1] . ').');
        redirect('index.php?mod=mis_pedidos&ok=1');
    } catch (Throwable $e) {
        $error = ui_error_usuario($e, 'No se pudo enviar tu pedido. Inténtalo de nuevo.');
    }
}

layoutInicio('Pedir en línea', 'Elige tus platillos; el envío cuesta ' . formatoMoneda(PORTAL_COSTO_ENVIO));
?>
<?php if ($error !== null): ?>
    <div class="mb-6 flex items-start gap-3 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700"><span>⛔</span><span><?= e($error) ?></span></div>
<?php endif; ?>

<div id="pedido-app" data-storage="carrito_taqueria" data-envio="<?= e(number_format(PORTAL_COSTO_ENVIO, 2, '.', '')) ?>" class="grid gap-6 xl:grid-cols-3">
    <div class="xl:col-span-2">
        <?php ui_pedido_menu($catalogo); ?>
    </div>

    <form method="POST" action="index.php?mod=portal" class="card h-fit p-5 xl:sticky xl:top-6">
        <?= csrfCampo() ?>
        <input type="hidden" id="carrito-json" name="carrito" value="[]">

        <?php ui_pedido_resumen(true); ?>

        <div class="mt-4 space-y-4 border-t border-stone-200 pt-4">
            <div>
                <label class="label" for="direccion">Dirección de entrega *</label>
                <textarea id="direccion" name="direccion" rows="2" required minlength="3" maxlength="200" class="input"
                          placeholder="Calle, número, colonia y referencias"><?= e($direccion) ?></textarea>
            </div>

            <fieldset>
                <legend class="label">Opciones de pago *</legend>
                <div class="space-y-2">
                    <?php foreach (PORTAL_METODOS as $clave => [$icono, $nombre, $texto]): ?>
                        <label class="block cursor-pointer">
                            <input type="radio" name="metodo_pago" value="<?= e($clave) ?>" class="peer sr-only" <?= $metodo === $clave ? 'checked' : '' ?>>
                            <span class="flex items-center gap-3 rounded-xl border border-stone-300 p-3 transition hover:bg-stone-50 peer-checked:border-brand-500 peer-checked:bg-brand-50 peer-checked:ring-2 peer-checked:ring-brand-500/30 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500/50">
                                <span class="text-2xl"><?= $icono ?></span>
                                <span>
                                    <span class="block text-sm font-bold text-stone-900"><?= e($nombre) ?></span>
                                    <span class="block text-xs text-stone-500"><?= e($texto) ?></span>
                                </span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <button type="submit" data-enviar class="btn btn-primary w-full py-3 text-base" disabled>Hacer pedido</button>
            <p class="text-center text-[11px] text-stone-500">El pago se cobra al entregar; aquí solo eliges cómo.</p>
        </div>
    </form>
</div>

<script src="assets/js/pedido.js"></script>
<?php layoutFin(); ?>
