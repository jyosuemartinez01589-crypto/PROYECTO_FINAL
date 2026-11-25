<?php
// includes/helpers.php

function e(?string $valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function formatoMoneda(float|int|string $monto): string
{
    return '$' . number_format((float) $monto, 2);
}

function setFlash(string $tipo, string $mensaje): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['flash'] = [
        'tipo'    => $tipo, // 'success' | 'error' | 'warning' | 'info'
        'mensaje' => $mensaje,
    ];
}

function getFlash(): ?array
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}