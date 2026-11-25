<?php
// includes/helpers.php

function e(?string $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $ruta): never
{
    header('Location: ' . $ruta);
    exit;
}

function setFlash(string $tipo, string $mensaje): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $_SESSION['flash'] = [
        'tipo'    => $tipo,
        'mensaje' => $mensaje,
    ];
}

function getFlash(): ?array
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return $flash;
}

function formatoMoneda(float|int|string $monto): string
{
    return '$' . number_format((float) $monto, 2, '.', ',');
}

/**
 * Ejecuta un CALL y devuelve sus filas. closeCursor() es obligatorio:
 * los procedimientos dejan un resultado extra y, sin cerrarlo, la
 * siguiente consulta de la misma conexión falla.
 */
function llamarSP(PDO $pdo, string $call, array $params = []): array
{
    $stmt = $pdo->prepare($call);
    $stmt->execute($params);
    $filas = $stmt->fetchAll();
    $stmt->closeCursor();

    return $filas;
}

/** Igual que el dashboard original: CALL con parámetros OUT. */
function resumenDashboard(PDO $pdo): array
{
    $pdo->exec('CALL sp_reporte_resumen_dashboard(@vh, @ih, @vm, @im, @oa, @sb, @tm)');
    $fila = $pdo->query(
        'SELECT @vh AS ventas_hoy, @ih AS ingreso_hoy, @vm AS ventas_mes,
                @im AS ingreso_mes, @oa AS ordenes_activas,
                @sb AS insumos_stock_bajo, @tm AS ticket_mes'
    )->fetch(PDO::FETCH_ASSOC);

    return is_array($fila) ? $fila : [];
}

/**
 * Ejecuta una sección del dashboard sin que un error tumbe toda la
 * página. El detalle técnico va al log, no a la pantalla.
 */
function seguro(callable $fn, mixed $porDefecto, string $etiqueta = ''): mixed
{
    try {
        return $fn();
    } catch (Throwable $e) {
        error_log('[taqueria] ' . $etiqueta . ': ' . $e->getMessage());
        erroresDashboard('No se pudo cargar: ' . ($etiqueta !== '' ? $etiqueta : 'una sección'));

        return $porDefecto;
    }
}

function erroresDashboard(?string $nuevo = null): array
{
    static $lista = [];

    if ($nuevo !== null && !in_array($nuevo, $lista, true)) {
        $lista[] = $nuevo;
    }

    return $lista;
}
