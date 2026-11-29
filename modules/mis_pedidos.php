<?php
// modules/mis_pedidos.php — Mis pedidos (cliente del portal)
// Solo ve SUS pedidos: sp_cliente_mis_pedidos(id) corre con los permisos de su
// creador y filtra por cliente; la cuenta del portal no puede leer ordenes.

require_once __DIR__ . '/../includes/layout.php';

requerirCliente();

$pdo = seguro(fn() => conexionApp(), null, 'conexión a la base de datos');
$pedidos = [];

if ($pdo instanceof PDO) {
    $pedidos = seguro(fn() => llamarSP($pdo, 'CALL sp_cliente_mis_pedidos(:id)', [':id' => (int) $_SESSION['usuario_id']]), [], 'tus pedidos');
}

$pasos = ['pendiente' => 'Recibido', 'preparando' => 'Preparando', 'listo' => 'Listo', 'entregado' => 'Entregado'];
$metodoTexto = ['efectivo' => '💵 Efectivo', 'tarjeta' => '💳 Tarjeta', 'transferencia' => '🏦 Transferencia'];

layoutInicio(
    'Mis pedidos',
    'Sigue el estado de tus pedidos',
    '<a href="index.php?mod=portal" class="btn btn-primary">🌮 Pedir en línea</a>'
);
?>
<?php if (($_GET['ok'] ?? '') === '1'): ?>
    <script>try { window.localStorage.removeItem('carrito_taqueria'); } catch (e) { /* sin almacenamiento */ }</script>
<?php endif; ?>

<?php if ($pedidos === []): ?>
    <div class="card">
        <?php ui_vacio('Todavía no has hecho pedidos.', '🛵'); ?>
        <div class="pb-8 text-center"><a href="index.php?mod=portal" class="btn btn-primary">Hacer mi primer pedido</a></div>
    </div>
<?php else: ?>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <?php foreach ($pedidos as $p):
            $estado = (string) $p['estado'];
            $indice = array_search($estado, array_keys($pasos), true); ?>
            <article class="card flex flex-col p-5">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold text-stone-900"><?= e($p['folio']) ?></h2>
                        <p class="text-xs text-stone-500"><?= e(date('d/m/Y H:i', strtotime((string) $p['fecha_hora']))) ?></p>
                    </div>
                    <?= ui_badge_estado($estado) ?>
                </div>

                <?php if ($estado !== 'cancelado' && $indice !== false): ?>
                    <ol class="mt-4 grid grid-cols-4 gap-1 text-center text-[10px] font-semibold uppercase tracking-wide">
                        <?php foreach (array_values($pasos) as $i => $texto): ?>
                            <li>
                                <div class="mb-1 h-1.5 rounded-full <?= $i <= $indice ? 'bg-brand-500' : 'bg-stone-200' ?>"></div>
                                <span class="<?= $i <= $indice ? 'text-brand-700' : 'text-stone-400' ?>"><?= e($texto) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>

                <p class="mt-4 flex-1 text-sm text-stone-700"><?= e((string) ($p['resumen'] ?? '—')) ?></p>

                <dl class="mt-3 space-y-1 border-t border-stone-100 pt-3 text-xs text-stone-500">
                    <?php if (!empty($p['direccion_envio'])): ?>
                        <div class="flex gap-2"><dt>📍</dt><dd><?= e($p['direccion_envio']) ?></dd></div>
                    <?php endif; ?>
                    <?php if (!empty($p['metodo_pago'])): ?>
                        <div class="flex gap-2"><dt>Pago:</dt><dd class="font-semibold text-stone-700"><?= e($metodoTexto[$p['metodo_pago']] ?? (string) $p['metodo_pago']) ?></dd></div>
                    <?php endif; ?>
                    <?php if ($p['costo_envio'] !== null): ?>
                        <div class="flex gap-2"><dt>Envío:</dt><dd><?= e(formatoMoneda($p['costo_envio'])) ?></dd></div>
                    <?php endif; ?>
                </dl>

                <p class="mt-3 flex items-baseline justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wide text-stone-500">Monto total</span>
                    <span class="text-xl font-extrabold text-brand-700"><?= e(formatoMoneda($p['total'])) ?></span>
                </p>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php layoutFin(); ?>
