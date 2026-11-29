<?php
// includes/auth.php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/permisos.php';

const LOGIN_MAX_INTENTOS = 5;   // fallos permitidos...
const LOGIN_VENTANA_MIN  = 15;  // ...dentro de esta ventana (minutos)

function estaLogueado(): bool
{
    return !empty($_SESSION['usuario_id']) && !empty($_SESSION['rol']);
}

function usuarioActual(): string
{
    return (string) ($_SESSION['username'] ?? '');
}

function rolActual(): string
{
    return (string) ($_SESSION['rol'] ?? '');
}

function esCliente(): bool
{
    return ($_SESSION['tipo'] ?? '') === 'cliente';
}

function requerirLogin(string $loginUrl = 'modules/auth/login.php'): void
{
    if (!estaLogueado()) {
        redirect($loginUrl);
    }
}

/** Exige que el rol de la sesión esté en la lista; si no, regresa al dashboard. */
function requerirRol(array|string $roles): void
{
    requerirLogin();

    if (!in_array(rolActual(), (array) $roles, true)) {
        setFlash('warning', 'No tienes permiso para abrir esa sección.');
        redirect('index.php?mod=dashboard');
    }
}

function puedeAcceder(string $modulo): bool
{
    return estaLogueado() && puedeAccederModulo($modulo);
}

/** Nombre real del rol (roles.nombre); rolActual() es el perfil de conexion. */
function rolNombreActual(): string
{
    return (string) ($_SESSION['rol_nombre'] ?? $_SESSION['rol'] ?? '');
}

function idEmpleadoActual(): int
{
    return (int) ($_SESSION['id_empleado'] ?? 0);
}

/**
 * Actividades del rol de la sesion: ['codigo' => true]. Se consulta a la BD
 * (rol_actividades) y se guarda 60 s en sesion para no repetir la consulta.
 */
function actividadesDelRol(): array
{
    static $cache = null;

    if ($cache !== null) {
        return $cache;
    }

    if (!estaLogueado() || esCliente()) {
        return $cache = [];
    }

    $idRol = (int) ($_SESSION['id_rol'] ?? 0);
    $guardado = $_SESSION['act_cache'] ?? null;

    if (is_array($guardado) && (int) ($guardado['id_rol'] ?? -1) === $idRol
        && (time() - (int) ($guardado['t'] ?? 0)) < 60 && is_array($guardado['a'] ?? null)) {
        return $cache = $guardado['a'];
    }

    try {
        $pdo = conectarSegunRol(rolActual());
        $st = $pdo->prepare(
            'SELECT a.codigo
               FROM rol_actividades ra
               JOIN actividades a ON a.id_actividad = ra.id_actividad
              WHERE ra.id_rol = :r'
        );
        $st->execute([':r' => $idRol]);
        $lista = array_fill_keys($st->fetchAll(PDO::FETCH_COLUMN), true);
    } catch (Throwable $e) {
        error_log('[taqueria] actividades del rol: ' . $e->getMessage());
        $lista = [];
    }

    $_SESSION['act_cache'] = ['t' => time(), 'id_rol' => $idRol, 'a' => $lista];

    return $cache = $lista;
}

/** ¿El rol de la sesion tiene esta actividad? El rol 'admin' siempre. */
function puede(string $actividad): bool
{
    if (!estaLogueado() || esCliente()) {
        return false;
    }

    if (rolNombreActual() === 'admin') {
        return true;
    }

    return isset(actividadesDelRol()[$actividad]);
}

/** Olvida la copia de actividades (se llama al editar roles). */
function olvidarActividades(): void
{
    unset($_SESSION['act_cache']);
}

/** Exige una actividad; si no la tiene, regresa al inicio con un aviso. */
function requerirActividad(string $actividad): void
{
    requerirLogin();

    if (!puede($actividad)) {
        setFlash('warning', 'No tienes permiso para abrir esa sección.');
        redirect('index.php?mod=dashboard');
    }
}

/** Exige ser cliente del portal. */
function requerirCliente(): void
{
    requerirLogin();

    if (!esCliente()) {
        setFlash('warning', 'Esa sección es solo para clientes.');
        redirect('index.php?mod=dashboard');
    }
}

/**
 * Conexión MySQL con el usuario que corresponde al rol de la sesión
 * (principio de mínimo privilegio) y con @usuario_app para la auditoría.
 */
function conexionApp(): PDO
{
    $pdo = conectarSegunRol(rolActual());

    if (!esCliente() && usuarioActual() !== '') {
        $pdo->prepare('SET @usuario_app = :u')->execute([':u' => usuarioActual()]);
    }

    return $pdo;
}

function ipCliente(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/** Hash de relleno para que el tiempo de respuesta no delate si el usuario existe. */
function hashSenuelo(): string
{
    static $hash = null;

    return $hash ??= password_hash('senuelo-sin-uso', PASSWORD_DEFAULT);
}

function loginBloqueado(PDO $pdo, string $ident, string $ip): bool
{
    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM login_intentos
              WHERE identificador = :i AND ip = :ip AND exito = 0
                AND fecha_hora >= (NOW() - INTERVAL ' . LOGIN_VENTANA_MIN . ' MINUTE)'
        );
        $stmt->execute([':i' => $ident, ':ip' => $ip]);

        return (int) $stmt->fetchColumn() >= LOGIN_MAX_INTENTOS;
    } catch (PDOException $e) {
        // 42S02 = la tabla aún no existe (falta ejecutar sql/09_*.sql).
        if ($e->getCode() === '42S02') {
            return false;
        }
        throw $e;
    }
}

function registrarIntentoLogin(PDO $pdo, string $ident, string $ip, bool $exito): void
{
    try {
        $pdo->prepare('INSERT INTO login_intentos (identificador, ip, exito) VALUES (:i, :ip, :e)')
            ->execute([':i' => $ident, ':ip' => $ip, ':e' => $exito ? 1 : 0]);

        if ($exito) {
            // Un acceso correcto borra los fallos previos y limpia lo viejo.
            $pdo->prepare('DELETE FROM login_intentos WHERE identificador = :i AND ip = :ip AND exito = 0')
                ->execute([':i' => $ident, ':ip' => $ip]);
            $pdo->exec('DELETE FROM login_intentos WHERE fecha_hora < (NOW() - INTERVAL 30 DAY)');
        }
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') {
            throw $e;
        }
    }
}

function buscarStaff(PDO $pdo, string $username): ?array
{
    $stmt = $pdo->prepare(
        'SELECT u.id_usuario, u.username, u.password_hash, u.id_empleado,
                u.activo AS usuario_activo,
                r.id_rol, r.nombre AS rol, r.perfil_bd, r.nivel_acceso, r.activo AS rol_activo
           FROM usuarios u
           JOIN roles r ON r.id_rol = u.id_rol
          WHERE u.username = :username
          LIMIT 1'
    );
    $stmt->execute([':username' => $username]);
    $fila = $stmt->fetch();

    return $fila ?: null;
}

function buscarCliente(PDO $pdo, string $email): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id_cliente, nombre, email, password_hash
           FROM clientes
          WHERE email = :e
          LIMIT 1'
    );
    $stmt->execute([':e' => $email]);
    $fila = $stmt->fetch();

    return $fila ?: null;
}

/**
 * Inicia sesión. Si el identificador contiene "@" se trata de un cliente
 * del portal (tabla clientes); si no, de personal (tabla usuarios).
 */
function intentarLogin(string $identificador, string $password): array
{
    $ident = mb_substr(mb_strtolower(trim($identificador)), 0, 120);

    if ($ident === '' || $password === '') {
        return ['ok' => false, 'error' => 'Ingresa tu usuario y contraseña.'];
    }

    $generico = ['ok' => false, 'error' => 'Usuario o contraseña incorrectos.'];

    if (strlen($password) > 1024) {
        return $generico;
    }

    $pdo = getLoginDB();
    $ip  = ipCliente();

    if (loginBloqueado($pdo, $ident, $ip)) {
        return [
            'ok'    => false,
            'error' => 'Demasiados intentos fallidos. Espera ' . LOGIN_VENTANA_MIN . ' minutos e inténtalo de nuevo.',
        ];
    }

    $cliente  = str_contains($ident, '@');
    $registro = $cliente ? buscarCliente($pdo, $ident) : buscarStaff($pdo, $ident);

    $hashReal = is_array($registro)
        && is_string($registro['password_hash'] ?? null)
        && $registro['password_hash'] !== '';

    $passOk = password_verify($password, $hashReal ? $registro['password_hash'] : hashSenuelo());

    if (!$hashReal || !$passOk) {
        registrarIntentoLogin($pdo, $ident, $ip, false);

        return $generico;
    }

    if ($cliente) {
        $datos = [
            'usuario_id'   => (int) $registro['id_cliente'],
            'username'     => (string) $registro['nombre'],
            'id_empleado'  => 0,
            'rol'          => 'cliente',
            'rol_nombre'   => 'cliente',
            'id_rol'       => 0,
            'nivel_acceso' => 0,
            'tipo'         => 'cliente',
        ];
    } else {
        if ((int) $registro['usuario_activo'] !== 1 || (int) $registro['rol_activo'] !== 1) {
            return ['ok' => false, 'error' => 'Tu cuenta o rol se encuentra inactivo.'];
        }

        $rolNombre = strtolower(trim((string) $registro['rol']));
        $rol = strtolower(trim((string) ($registro['perfil_bd'] ?? $registro['rol'])));

        if (!in_array($rol, ROLES_STAFF, true)) {
            return ['ok' => false, 'error' => 'Tu rol no tiene un panel configurado. Contacta al administrador.'];
        }

        $datos = [
            'usuario_id'   => (int) $registro['id_usuario'],
            'username'     => (string) $registro['username'],
            'id_empleado'  => (int) $registro['id_empleado'],
            'rol'          => $rol,          // perfil de conexion/panel (app_<perfil>)
            'rol_nombre'   => $rolNombre,    // nombre real del rol (para las actividades)
            'id_rol'       => (int) $registro['id_rol'],
            'nivel_acceso' => (int) $registro['nivel_acceso'],
            'tipo'         => 'staff',
        ];
    }

    registrarIntentoLogin($pdo, $ident, $ip, true);

    session_regenerate_id(true);
    unset($_SESSION['csrf']);

    foreach ($datos as $clave => $valor) {
        $_SESSION[$clave] = $valor;
    }

    return ['ok' => true, 'error' => null];
}

function cerrarSesion(): void
{
    iniciarSesionSegura();

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }

    session_destroy();
}