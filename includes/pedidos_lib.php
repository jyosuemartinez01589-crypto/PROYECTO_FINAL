<?php
// includes/pedidos_lib.php
// Funciones compartidas por el mesero (pedidos_nuevo.php) y el portal del
// cliente (portal.php): catalogo, carrito, folio y creacion del pedido.

require_once __DIR__ . '/layout.php';

const PEDIDO_MAX_POR_PLATILLO = 20;
const PORTAL_COSTO_ENVIO = 25.00;

/** Catalogo de platillos disponibles (vista v_catalogo_online): [id => datos]. */
function pedido_catalogo(PDO $pdo): array
{
    $filas = $pdo->query(
        'SELECT id_platillo, nombre, precio, porciones_disponibles
           FROM v_catalogo_online
          ORDER BY nombre'
    )->fetchAll();

    $catalogo = [];

    foreach ($filas as $f) {
        $porciones = (int) $f['porciones_disponibles'];
        $catalogo[(int) $f['id_platillo']] = [
            'id'        => (int) $f['id_platillo'],
            'nombre'    => (string) $f['nombre'],
            'precio'    => (float) $f['precio'],
            'porciones' => $porciones,
            'max'       => max(0, min($porciones, PEDIDO_MAX_POR_PLATILLO)),
        ];
    }

    return $catalogo;
}

function pedido_emoji(string $nombre): string
{
    $n = mb_strtolower($nombre, 'UTF-8');

    return match (true) {
        str_contains($n, 'taco')                                  => '🌮',
        str_contains($n, 'burrito')                               => '🌯',
        str_contains($n, 'quesadilla'), str_contains($n, 'gringa') => '🧀',
        str_contains($n, 'refresco')                              => '🥤',
        str_contains($n, 'agua')                                  => '🍹',
        default                                                   => '🍽️',
    };
}

/**
 * Menu con botones + / -. Separa lo disponible (apartado "Disponibles ahora")
 * de lo agotado. Debe ir dentro de un contenedor con id="pedido-app".
 */
function ui_pedido_menu(array $catalogo): void
{
    $disponibles = array_filter($catalogo, static fn(array $p): bool => $p['max'] > 0);
    $agotados    = array_filter($catalogo, static fn(array $p): bool => $p['max'] <= 0);
    ?>
    <div class="mb-3 flex items-center justify-between">
        <h2 class="text-sm font-bold text-stone-900">✅ Disponibles ahora
            <span class="ml-1 rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800"><?= count($disponibles) ?></span>
        </h2>
        <p class="text-xs text-stone-500">Toca + o − para cambiar la cantidad</p>
    </div>

    <?php if (!$disponibles): ?>
        <div class="card"><?php ui_vacio('Por ahora no hay platillos disponibles.', '😴'); ?></div>
    <?php else: ?>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            <?php foreach ($disponibles as $p): ?>
                <article data-item data-id="<?= (int) $p['id'] ?>" data-nombre="<?= e($p['nombre']) ?>"
                         data-precio="<?= e(number_format($p['precio'], 2, '.', '')) ?>" data-max="<?= (int) $p['max'] ?>"
                         class="card flex flex-col p-4 transition">
                    <div class="flex items-start gap-3">
                        <span class="grid h-12 w-12 shrink-0 place-items-center rounded-xl bg-brand-50 text-2xl"><?= pedido_emoji($p['nombre']) ?></span>
                        <div class="min-w-0">
                            <h3 class="truncate text-sm font-bold text-stone-900"><?= e($p['nombre']) ?></h3>
                            <p class="text-base font-bold text-brand-700"><?= e(formatoMoneda($p['precio'])) ?></p>
                        </div>
                    </div>
                    <p class="mt-2 text-xs <?= $p['porciones'] <= 5 ? 'text-amber-700' : 'text-stone-500' ?>">
                        <?= $p['porciones'] <= 5 ? '⚠️ Quedan pocas: ' : '' ?><?= (int) $p['porciones'] ?> porciones
                    </p>
                    <div class="mt-3 inline-flex items-center justify-between rounded-xl border border-stone-300 bg-stone-50 p-1">
                        <button type="button" data-accion="menos" data-id="<?= (int) $p['id'] ?>" aria-label="Quitar uno"
                                class="grid h-9 w-9 place-items-center rounded-lg bg-white text-lg font-bold shadow-sm hover:bg-stone-100">−</button>
                        <span data-qty="<?= (int) $p['id'] ?>" class="w-10 text-center text-base font-bold">0</span>
                        <button type="button" data-accion="mas" data-id="<?= (int) $p['id'] ?>" aria-label="Agregar uno"
                                class="grid h-9 w-9 place-items-center rounded-lg bg-brand-600 text-lg font-bold text-white shadow-sm hover:bg-brand-700">+</button>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($agotados): ?>
        <h2 class="mb-3 mt-8 text-sm font-bold text-stone-500">⛔ Agotados por ahora</h2>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            <?php foreach ($agotados as $p): ?>
                <div class="card flex items-center gap-3 p-4 opacity-60">
                    <span class="grid h-12 w-12 shrink-0 place-items-center rounded-xl bg-stone-100 text-2xl grayscale"><?= pedido_emoji($p['nombre']) ?></span>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-bold text-stone-700"><?= e($p['nombre']) ?></p>
                        <p class="text-xs text-stone-500">Sin existencias</p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php
}

/** Resumen del pedido: lista con +/- por renglon, subtotal, envio y MONTO TOTAL. */
function ui_pedido_resumen(bool $conEnvio): void
{
    ?>
    <div class="flex items-center justify-between">
        <h2 class="text-sm font-bold text-stone-900">🧺 Tu pedido <span class="ml-1 rounded-full bg-brand-100 px-2 py-0.5 text-xs font-semibold text-brand-700" data-count>0</span></h2>
        <button type="button" data-accion="vaciar" class="text-xs font-semibold text-stone-500 hover:text-rose-600">Vaciar</button>
    </div>
    <p data-vacio class="mt-4 rounded-xl bg-stone-50 p-4 text-center text-sm text-stone-500">Aún no agregas nada.</p>
    <ul data-lista class="mt-2 divide-y divide-stone-100"></ul>
    <dl class="mt-3 space-y-1 border-t border-stone-200 pt-3 text-sm">
        <div class="flex justify-between"><dt class="text-stone-500">Subtotal</dt><dd class="font-semibold" data-subtotal>$0.00</dd></div>
        <?php if ($conEnvio): ?>
            <div class="flex justify-between"><dt class="text-stone-500">Envío</dt><dd class="font-semibold" data-envio>$0.00</dd></div>
        <?php endif; ?>
        <div class="flex items-baseline justify-between pt-1">
            <dt class="text-sm font-bold text-stone-900">Monto total</dt>
            <dd class="text-2xl font-extrabold text-brand-700" data-total>$0.00</dd>
        </div>
    </dl>
    <?php
}

/**
 * Convierte el JSON del carrito en renglones validados contra el catalogo.
 * Devuelve ['items' => [...], 'subtotal' => float]. Lanza RuntimeException
 * con un mensaje para el usuario si algo no es valido.
 */
function pedido_leer_carrito(string $json, array $catalogo): array
{
    $datos = json_decode($json, true);

    if (!is_array($datos) || !$datos) {
        throw new RuntimeException('Agrega al menos un platillo al pedido.');
    }

    $items = [];
    $subtotal = 0.0;

    foreach ($datos as $fila) {
        $id = (int) ($fila['id'] ?? 0);
        $cantidad = (int) ($fila['cantidad'] ?? 0);

        if ($id <= 0 || $cantidad <= 0 || isset($items[$id])) {
            throw new RuntimeException('El pedido tiene datos no válidos. Vuelve a armarlo.');
        }

        if (!isset($catalogo[$id])) {
            throw new RuntimeException('Un platillo del pedido ya no está disponible.');
        }

        $p = $catalogo[$id];

        if ($cantidad > $p['max']) {
            throw new RuntimeException('No hay suficientes porciones de ' . $p['nombre'] . ' (máximo ' . $p['max'] . ').');
        }

        $sub = round($p['precio'] * $cantidad, 2);
        $items[$id] = [
            'id'       => $id,
            'nombre'   => $p['nombre'],
            'precio'   => $p['precio'],
            'cantidad' => $cantidad,
            'subtotal' => $sub,
        ];
        $subtotal += $sub;
    }

    return ['items' => array_values($items), 'subtotal' => round($subtotal, 2)];
}

/** Siguiente folio O-AAAA-NNNN (procedimiento sp_siguiente_folio_orden). */
function pedido_siguiente_folio(PDO $pdo): string
{
    $pdo->exec('CALL sp_siguiente_folio_orden(@folio_orden)');
    $folio = $pdo->query('SELECT @folio_orden')->fetchColumn();

    if (!is_string($folio) || $folio === '') {
        throw new RuntimeException('No se pudo generar el folio del pedido.');
    }

    return $folio;
}

/**
 * Crea una orden completa en UNA transaccion: orden + datos del canal
 * (pedidos_locales o pedidos_en_linea) + detalle. El trigger de la BD
 * valida y descuenta stock; si algo falla se hace ROLLBACK de todo.
 * $canal: ['tipo' => 'local', 'id_mesa' => n] o
 *         ['tipo' => 'linea', 'direccion' => '...', 'metodo_pago' => '...', 'envio' => 25.0]
 * Devuelve el folio. Reintenta si el folio se repite (carrera entre dos pedidos).
 */
function pedido_crear(PDO $pdo, array $items, float $total, ?int $idCliente, ?int $idEmpleado, array $canal): string
{
    $ultimo = null;

    for ($intento = 1; $intento <= 3; $intento++) {
        try {
            $pdo->beginTransaction();

            $folio = pedido_siguiente_folio($pdo);

            $pdo->prepare(
                'INSERT INTO ordenes (folio, id_cliente, id_empleado, tipo_orden, estado, total)
                 VALUES (:folio, :cliente, :empleado, :tipo, \'pendiente\', :total)'
            )->execute([
                ':folio'    => $folio,
                ':cliente'  => $idCliente,
                ':empleado' => $idEmpleado,
                ':tipo'     => $canal['tipo'],
                ':total'    => number_format($total, 2, '.', ''),
            ]);
            $idOrden = (int) $pdo->lastInsertId();

            if ($canal['tipo'] === 'local') {
                $pdo->prepare('INSERT INTO pedidos_locales (id_orden, id_mesa) VALUES (:o, :m)')
                    ->execute([':o' => $idOrden, ':m' => (int) $canal['id_mesa']]);
                $pdo->prepare('UPDATE mesas SET estado = \'ocupada\' WHERE id_mesa = :m')
                    ->execute([':m' => (int) $canal['id_mesa']]);
            } else {
                $pdo->prepare(
                    'INSERT INTO pedidos_en_linea (id_orden, costo_envio, direccion_envio, metodo_pago)
                     VALUES (:o, :envio, :dir, :metodo)'
                )->execute([
                    ':o'      => $idOrden,
                    ':envio'  => number_format((float) $canal['envio'], 2, '.', ''),
                    ':dir'    => $canal['direccion'],
                    ':metodo' => $canal['metodo_pago'],
                ]);
            }

            $det = $pdo->prepare(
                'INSERT INTO detalle_ordenes (id_orden, id_platillo, cantidad, precio_unitario, subtotal)
                 VALUES (:o, :p, :c, :pu, :s)'
            );

            foreach ($items as $it) {
                $det->execute([
                    ':o'  => $idOrden,
                    ':p'  => $it['id'],
                    ':c'  => $it['cantidad'],
                    ':pu' => number_format($it['precio'], 2, '.', ''),
                    ':s'  => number_format($it['subtotal'], 2, '.', ''),
                ]);
            }

            $pdo->commit();

            return $folio;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $ultimo = $e;
            $dup = $e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1062;

            if (!$dup) {
                throw $e;
            }
        }
    }

    throw $ultimo ?? new RuntimeException('No se pudo crear el pedido.');
}
