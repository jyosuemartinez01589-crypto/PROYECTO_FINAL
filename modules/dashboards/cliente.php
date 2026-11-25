<?php
// modules/dashboards/cliente.php — Portal del cliente (rol: cliente)
// app_portal_cliente solo ve la vista pública del catálogo y, por medio
// de sp_cliente_mis_ordenes, únicamente sus propias órdenes.

$idCliente = (int) ($_SESSION['usuario_id'] ?? 0);
$catalogo = $misOrdenes = [];

$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');

if ($pdo instanceof PDO) {
    $catalogo = seguro(fn() => $pdo->query(
        'SELECT nombre, precio FROM v_catalogo_online ORDER BY nombre'
    )->fetchAll(), [], 'catálogo');

    $misOrdenes = seguro(fn() => llamarSP(
        $pdo,
        'CALL sp_cliente_mis_ordenes(:id)',
        [':id' => $idCliente]
    ), [], 'tus órdenes');
}

layoutInicio('Hola, ' . usuarioActual(), 'Tu portal de cliente');
?>
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <h2 class="font-semibold text-slate-900 mb-3">Mis últimas órdenes</h2>
        <?php if ($misOrdenes === []): ?>
            <p class="text-sm text-slate-500">Todavía no tienes órdenes.</p>
        <?php else: ?>
            <table class="w-full text-sm">
                <thead><tr class="text-left text-slate-500 border-b"><th class="py-1.5">Folio</th><th>Estado</th><th>Fecha</th><th class="text-right">Total</th></tr></thead>
                <tbody>
                <?php foreach ($misOrdenes as $o): ?>
                    <tr class="border-b border-slate-100">
                        <td class="py-1.5 font-medium"><?= e($o['folio']) ?></td>
                        <td><?= ui_badge_estado($o['estado']) ?></td>
                        <td class="text-xs"><?= e($o['fecha_hora']) ?></td>
                        <td class="text-right"><?= formatoMoneda($o['total']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <h2 class="font-semibold text-slate-900 mb-3">Menú disponible</h2>
        <?php if ($catalogo === []): ?>
            <p class="text-sm text-slate-500">El menú no está disponible por ahora.</p>
        <?php else: ?>
            <ul class="text-sm divide-y divide-slate-100">
                <?php foreach ($catalogo as $p): ?>
                    <li class="py-2 flex justify-between">
                        <span><?= e($p['nombre']) ?></span>
                        <span class="font-medium"><?= formatoMoneda($p['precio']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
<?php layoutFin();
