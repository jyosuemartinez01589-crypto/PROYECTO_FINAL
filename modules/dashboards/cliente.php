<?php
// modules/dashboards/cliente.php — Portal del cliente (perfil: cliente)
// app_portal_cliente solo ve la vista pública del catálogo y, por medio de
// sp_cliente_mis_pedidos, únicamente sus propios pedidos.

require_once __DIR__ . '/../../includes/pedidos_lib.php';

$idCliente = (int) ($_SESSION['usuario_id'] ?? 0);
$disponibles = $pedidos = [];

$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');

if ($pdo instanceof PDO) {
    $disponibles = seguro(fn() => $pdo->query(
        'SELECT nombre, precio, porciones_disponibles
           FROM v_catalogo_online
          WHERE porciones_disponibles > 0
          ORDER BY nombre'
    )->fetchAll(), [], 'platillos disponibles');

    $pedidos = array_slice(seguro(fn() => llamarSP(
        $pdo,
        'CALL sp_cliente_mis_pedidos(:id)',
        [':id' => $idCliente]
    ), [], 'tus pedidos'), 0, 5);
}

layoutInicio('Hola, ' . usuarioActual(), 'Tu portal de cliente');
?>
<div class="mb-8 grid grid-cols-1 gap-4 sm:grid-cols-2">
    <a href="index.php?mod=portal" class="card group flex items-center gap-4 bg-gradient-to-br from-brand-600 to-brand-500 p-6 text-white transition hover:-translate-y-0.5 hover:shadow-lg">
        <span class="grid h-14 w-14 place-items-center rounded-2xl bg-white/20 text-3xl">🌮</span>
        <span>
            <span class="block text-lg font-extrabold">Pedir en línea</span>
            <span class="block text-sm text-white/90">Elige tus platillos y paga al recibir</span>
        </span>
    </a>
    <a href="index.php?mod=mis_pedidos" class="card group flex items-center gap-4 p-6 transition hover:-translate-y-0.5 hover:shadow-lg">
        <span class="grid h-14 w-14 place-items-center rounded-2xl bg-brand-50 text-3xl">🛵</span>
        <span>
            <span class="block text-lg font-extrabold text-stone-900">Mis pedidos</span>
            <span class="block text-sm text-stone-500">Sigue el estado de lo que pediste</span>
        </span>
    </a>
</div>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
    <?php ui_seccion('Mis últimos pedidos', '', '<a href="index.php?mod=mis_pedidos" class="text-xs font-semibold text-brand-700 hover:underline">Ver todos →</a>'); ?>
        <?php if ($pedidos === []): ?>
            <?php ui_vacio('Todavía no tienes pedidos.', '🛵'); ?>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="tbl">
                    <thead><tr><th>Folio</th><th>Estado</th><th>Fecha</th><th class="text-right">Total</th></tr></thead>
                    <tbody>
                    <?php foreach ($pedidos as $o): ?>
                        <tr>
                            <td class="font-semibold"><?= e($o['folio']) ?></td>
                            <td><?= ui_badge_estado($o['estado']) ?></td>
                            <td class="text-xs"><?= e(date('d/m H:i', strtotime((string) $o['fecha_hora']))) ?></td>
                            <td class="text-right"><?= e(formatoMoneda($o['total'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    <?php ui_seccion_fin(); ?>

    <?php ui_seccion('✅ Disponibles ahora', 'Platillos que se pueden pedir en este momento', '<a href="index.php?mod=portal" class="text-xs font-semibold text-brand-700 hover:underline">Pedir →</a>'); ?>
        <?php if ($disponibles === []): ?>
            <?php ui_vacio('Por ahora no hay platillos disponibles.', '😴'); ?>
        <?php else: ?>
            <ul class="divide-y divide-stone-100 text-sm">
                <?php foreach ($disponibles as $p): ?>
                    <li class="flex items-center justify-between gap-3 px-5 py-2.5">
                        <span class="flex items-center gap-2"><span class="text-lg"><?= pedido_emoji((string) $p['nombre']) ?></span><?= e($p['nombre']) ?></span>
                        <span class="font-semibold"><?= e(formatoMoneda($p['precio'])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    <?php ui_seccion_fin(); ?>
</div>
<?php layoutFin(); ?>
