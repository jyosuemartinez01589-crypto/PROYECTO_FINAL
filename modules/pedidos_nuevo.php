<?php
// modules/pedidos_nuevo.php — Dar de alta un pedido del local (mesero)
// El carrito vive en el navegador (assets/js/pedido.js, botones + / -); el
// servidor recalcula precios, disponibilidad y total antes de guardar y crea
// la orden completa en UNA transacción (includes/pedidos_lib.php).

require_once __DIR__ . '/../includes/pedidos_lib.php';

requerirActividad('ordenes.crear');

$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');

$catalogo = $mesas = $clientes = [];

if ($pdo instanceof PDO) {
    $catalogo = seguro(fn() => pedido_catalogo($pdo), [], 'menú disponible');
    $mesas    = seguro(fn() => $pdo->query('SELECT id_mesa, numero, estado FROM mesas ORDER BY numero')->fetchAll(), [], 'mesas');
    $clientes = seguro(fn() => $pdo->query('SELECT id_cliente, nombre FROM clientes ORDER BY nombre LIMIT 300')->fetchAll(), [], 'clientes');
}

$error = null;
$mesaElegida = (int) ($_POST['id_mesa'] ?? 0);
$clienteElegido = (int) ($_POST['id_cliente'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!csrfValido($_POST['csrf'] ?? null)) {
            throw new RuntimeException('La sesión del formulario expiró. Intenta de nuevo.');
        }

        if (!$pdo instanceof PDO) {
            throw new RuntimeException('No hay conexión con la base de datos.');
        }

        $mesasValidas = array_column($mesas, 'id_mesa');

        if ($mesaElegida <= 0 || !in_array((string) $mesaElegida, array_map('strval', $mesasValidas), true)) {
            throw new RuntimeException('Elige la mesa del pedido.');
        }

        $idCliente = null;

        if ($clienteElegido > 0) {
            if (!in_array((string) $clienteElegido, array_map('strval', array_column($clientes, 'id_cliente')), true)) {
                throw new RuntimeException('El cliente elegido no existe.');
            }
            $idCliente = $clienteElegido;
        }

        $carrito = pedido_leer_carrito((string) ($_POST['carrito'] ?? ''), $catalogo);

        $folio = pedido_crear(
            $pdo,
            $carrito['items'],
            $carrito['subtotal'],
            $idCliente,
            idEmpleadoActual(),
            ['tipo' => 'local', 'id_mesa' => $mesaElegida]
        );

        setFlash('success', 'Pedido ' . $folio . ' enviado a cocina. Total: ' . formatoMoneda($carrito['subtotal']) . '.');
        redirect('index.php?mod=pedidos&ok=1');
    } catch (Throwable $e) {
        // Un error de stock del trigger llega aquí con su mensaje legible.
        $error = ui_error_usuario($e, 'No se pudo guardar el pedido.');
    }
}

layoutInicio('Nuevo pedido', 'Arma el pedido con los botones + y −; el total se calcula solo');
?>
<?php if ($error !== null): ?>
    <div class="mb-6 flex items-start gap-3 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700">
        <span>⛔</span><span><?= e($error) ?></span>
    </div>
<?php endif; ?>

<div id="pedido-app" data-storage="carrito_mesero" data-envio="0" class="grid gap-6 xl:grid-cols-3">
    <div class="xl:col-span-2">
        <?php ui_pedido_menu($catalogo); ?>
    </div>

    <form method="POST" action="index.php?mod=pedidos_nuevo" class="card h-fit p-5 xl:sticky xl:top-6">
        <?= csrfCampo() ?>
        <input type="hidden" id="carrito-json" name="carrito" value="[]">

        <?php ui_pedido_resumen(false); ?>

        <div class="mt-4 space-y-3 border-t border-stone-200 pt-4">
            <div>
                <label class="label" for="id_mesa">Mesa *</label>
                <select id="id_mesa" name="id_mesa" required class="input">
                    <option value="">Elige una mesa…</option>
                    <?php foreach ($mesas as $m): ?>
                        <option value="<?= (int) $m['id_mesa'] ?>" <?= $mesaElegida === (int) $m['id_mesa'] ? 'selected' : '' ?>>
                            Mesa <?= (int) $m['numero'] ?> — <?= $m['estado'] === 'libre' ? 'libre' : 'ocupada' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="label" for="id_cliente">Cliente (opcional)</label>
                <select id="id_cliente" name="id_cliente" class="input">
                    <option value="">Público general</option>
                    <?php foreach ($clientes as $c): ?>
                        <option value="<?= (int) $c['id_cliente'] ?>" <?= $clienteElegido === (int) $c['id_cliente'] ? 'selected' : '' ?>>
                            <?= e($c['nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="submit" data-enviar class="btn btn-primary w-full py-3 text-base" disabled>Enviar a cocina</button>
        </div>
    </form>
</div>

<script src="assets/js/pedido.js"></script>
<?php layoutFin(); ?>
