<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

$rolActual = $_SESSION['rol'] ?? 'admin';
$pdo = conectarSegunRol($rolActual);