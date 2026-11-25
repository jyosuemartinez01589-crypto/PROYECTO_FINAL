<?php
// includes/permisos.php
// Qué módulos puede abrir cada rol. Los nombres de rol coinciden con
// roles.nombre en la base de datos (ver sql/08_roles_seed.sql).

const ROLES_STAFF = ['admin', 'auditor', 'cajero', 'mesero', 'cocinero'];

// 'modulo' => [etiqueta, roles permitidos, ¿aparece en el menú?]
const MODULOS = [
    'dashboard' => ['Dashboard', ['admin', 'auditor', 'cajero', 'mesero', 'cocinero', 'cliente'], true],
    'ventas'    => ['Ventas',    ['admin', 'cajero', 'auditor'], false], // pendiente de construir
    'usuarios'  => ['Usuarios',  ['admin'], true],
    'auditoria' => ['Auditoría', ['admin', 'auditor'], true],
    'backups'   => ['Respaldos', ['admin'], true],
];

function puedeAccederARol(string $modulo, string $rol): bool
{
    return isset(MODULOS[$modulo]) && in_array($rol, MODULOS[$modulo][1], true);
}

function modulosMenu(string $rol): array
{
    $menu = [];

    foreach (MODULOS as $clave => [$etiqueta, $roles, $enMenu]) {
        if ($enMenu && in_array($rol, $roles, true)) {
            $menu[$clave] = $etiqueta;
        }
    }

    return $menu;
}
