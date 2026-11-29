<?php
// includes/permisos.php
// Que modulos puede abrir cada persona.
//
// v2: el acceso ya no esta fijo por nombre de rol. Cada modulo exige una
// ACTIVIDAD (tabla `actividades`) y el rol de la persona tiene asignadas
// actividades en `rol_actividades`. El admin las cambia desde la app
// (modulo "Roles y actividades"). El rol llamado 'admin' siempre las tiene todas.
//
// ROLES_STAFF son los PERFILES DE CONEXION (cuentas de MySQL app_<perfil> y
// panel de inicio). Un rol nuevo elige uno de estos perfiles (roles.perfil_bd).

const ROLES_STAFF = ['admin', 'auditor', 'cajero', 'mesero', 'cocinero'];

// 'modulo' => etiqueta, actividad requerida, en menu, icono, modulo padre.
//   act: null = cualquiera con sesion | '@cliente' = solo clientes del portal
//        | 'codigo' = esa actividad.
const MODULOS = [
    'dashboard'    => ['label' => 'Inicio',            'act' => null,                     'menu' => true,  'icon' => '🏠'],
    // Mesero
    'pedidos'      => ['label' => 'Pedidos',           'act' => 'ordenes.crear',          'menu' => true,  'icon' => '🧾'],
    'pedidos_nuevo'=> ['label' => 'Nuevo pedido',      'act' => 'ordenes.crear',          'menu' => false, 'icon' => '➕', 'padre' => 'pedidos'],
    // Cajero
    'cobros'       => ['label' => 'Cobros',            'act' => 'cobros.registrar',       'menu' => true,  'icon' => '💵'],
    'corte_caja'   => ['label' => 'Corte de caja',     'act' => 'corte.hacer',            'menu' => true,  'icon' => '🧮'],
    'devoluciones' => ['label' => 'Devoluciones',      'act' => 'devoluciones.registrar', 'menu' => true,  'icon' => '↩️'],
    'ventas'       => ['label' => 'Ventas',            'act' => 'ventas.ver',             'menu' => true,  'icon' => '📈'],
    // Auditor y administracion
    'finanzas'     => ['label' => 'Finanzas',          'act' => 'finanzas.ver',           'menu' => true,  'icon' => '💰'],
    'compras'      => ['label' => 'Compras',           'act' => 'compras.gestionar',      'menu' => true,  'icon' => '📦'],
    'gastos'       => ['label' => 'Gastos generales',  'act' => 'gastos.registrar',       'menu' => true,  'icon' => '💸'],
    'nomina'       => ['label' => 'Pago de empleados', 'act' => 'nomina.registrar',       'menu' => true,  'icon' => '👥'],
    'usuarios'     => ['label' => 'Usuarios',          'act' => 'usuarios.gestionar',     'menu' => true,  'icon' => '👤'],
    'roles'        => ['label' => 'Roles',             'act' => 'roles.gestionar',        'menu' => true,  'icon' => '🛡️'],
    'auditoria'    => ['label' => 'Auditoría',         'act' => 'auditoria.ver',          'menu' => true,  'icon' => '🔎'],
    'backups'      => ['label' => 'Respaldos',         'act' => 'respaldos.gestionar',    'menu' => true,  'icon' => '💾'],
    // Cliente del portal
    'portal'       => ['label' => 'Pedir en línea',    'act' => '@cliente',               'menu' => true,  'icon' => '🌮'],
    'mis_pedidos'  => ['label' => 'Mis pedidos',       'act' => '@cliente',               'menu' => true,  'icon' => '🛵'],
];

/** Compatibilidad con el codigo anterior (ya no depende del nombre del rol). */
function puedeAccederARol(string $modulo, string $rol): bool
{
    return puedeAccederModulo($modulo);
}

function puedeAccederModulo(string $modulo): bool
{
    if (!isset(MODULOS[$modulo]) || !estaLogueado()) {
        return false;
    }

    $act = MODULOS[$modulo]['act'];

    if ($act === null) {
        return true;
    }

    if ($act === '@cliente') {
        return esCliente();
    }

    return puede($act);
}

/** Menu lateral: [clave => ['label' => ..., 'icon' => ...]] solo lo permitido. */
function modulosMenu(): array
{
    $menu = [];

    foreach (MODULOS as $clave => $m) {
        if ($m['menu'] && puedeAccederModulo($clave)) {
            $menu[$clave] = ['label' => $m['label'], 'icon' => $m['icon']];
        }
    }

    return $menu;
}
