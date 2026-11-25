<?php
// includes/validacion.php

/**
 * Devuelve un mensaje de error si la contraseña no cumple la política,
 * o null si es válida.
 * bcrypt solo usa los primeros 72 bytes, por eso se fija ese máximo.
 */
function validarPassword(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'La contraseña debe tener al menos 8 caracteres.';
    }

    if (strlen($password) > 72) {
        return 'La contraseña no puede pasar de 72 caracteres.';
    }

    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        return 'La contraseña debe incluir al menos una letra y un número.';
    }

    return null;
}

function validarUsername(string $username): bool
{
    return (bool) preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username);
}

function validarTelefono(string $telefono): bool
{
    return (bool) preg_match('/^[0-9]{10,15}$/', $telefono);
}
