<?php
// includes/backup.php
// Respaldos de la base de datos con mysqldump (comprimidos en .sql.gz).
// Sin dependencias de sesión: lo usan el módulo web y el script CLI
// programado (utilities/03_backup_cli.php).

const BACKUP_TIPOS = ['full', 'schema', 'data'];
const BACKUP_PATRON = '/^taqueria_(full|schema|data)_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}\.sql\.gz$/';

function backupConfig(): array
{
    static $cfg = null;

    if ($cfg === null) {
        $cfg = require __DIR__ . '/../config/backup.php';
        $dir = $cfg['dir'];
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $real = realpath($dir);
        $cfg['dir'] = $real !== false ? $real : $dir;
    }

    return $cfg;
}

function backupLog(string $nivel, string $mensaje): void
{
    $dirLogs = backupConfig()['dir'] . DIRECTORY_SEPARATOR . 'logs';
    if (!is_dir($dirLogs)) {
        @mkdir($dirLogs, 0775, true);
    }
    @file_put_contents(
        $dirLogs . DIRECTORY_SEPARATOR . 'backup.log',
        '[' . date('Y-m-d H:i:s') . '] [' . $nivel . '] ' . $mensaje . PHP_EOL,
        FILE_APPEND | LOCK_EX
    );
}

function backupUltimasLineasLog(int $n = 12): array
{
    $ruta = backupConfig()['dir'] . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'backup.log';
    if (!is_file($ruta)) {
        return [];
    }
    $lineas = @file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

    return array_slice($lineas, -$n);
}

function localizarMysqldump(): ?string
{
    $cfg = backupConfig();

    if ($cfg['mysqldump'] !== '' && is_file($cfg['mysqldump'])) {
        return $cfg['mysqldump'];
    }

    // Laragon en Windows: C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqldump.exe
    $candidatos = glob('C:/laragon/bin/mysql/*/bin/mysqldump.exe') ?: [];
    rsort($candidatos);
    if ($candidatos !== []) {
        return $candidatos[0];
    }

    // PATH del sistema
    $buscar = stripos(PHP_OS_FAMILY, 'Windows') === 0 ? 'where mysqldump 2>NUL' : 'command -v mysqldump 2>/dev/null';
    $salida = [];
    @exec($buscar, $salida);
    foreach ($salida as $linea) {
        $linea = trim($linea);
        if ($linea !== '' && is_file($linea)) {
            return $linea;
        }
    }

    return null;
}

function backupFormatoTamano(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }

    return number_format($bytes / 1024, 1) . ' KB';
}

/** Verifica que el .gz se pueda leer completo y que termine con la marca de mysqldump. */
function backupVerificarArchivo(string $ruta): ?string
{
    $tam = @filesize($ruta);
    if ($tam === false || $tam < 1024) {
        return 'El archivo es demasiado pequeño (' . (int) $tam . ' bytes).';
    }

    $gz = @gzopen($ruta, 'rb');
    if ($gz === false) {
        return 'No se pudo abrir el archivo comprimido.';
    }

    $cola = '';
    $tieneEstructura = false;
    while (!gzeof($gz)) {
        $bloque = gzread($gz, 65536);
        if ($bloque === false) {
            gzclose($gz);

            return 'El archivo .gz está corrupto.';
        }
        if (!$tieneEstructura && stripos($bloque, 'CREATE TABLE') !== false) {
            $tieneEstructura = true;
        }
        $cola = substr($cola . $bloque, -512);
    }
    gzclose($gz);

    if (stripos($cola, 'Dump completed') === false) {
        return 'El volcado está incompleto (no termina con "Dump completed").';
    }

    return null;
}

/**
 * Crea un respaldo. Devuelve:
 * ['ok'=>bool, 'archivo'=>string|null, 'tamano'=>int, 'duracion'=>int, 'error'=>string|null, 'borrados'=>int]
 */
function ejecutarBackup(string $tipo = 'full'): array
{
    $fallo = static function (string $msg): array {
        backupLog('ERROR', $msg);

        return ['ok' => false, 'archivo' => null, 'tamano' => 0, 'duracion' => 0, 'error' => $msg, 'borrados' => 0];
    };

    if (!in_array($tipo, BACKUP_TIPOS, true)) {
        return $fallo("Tipo de respaldo inválido: $tipo");
    }

    $cfg = backupConfig();

    if (!is_dir($cfg['dir']) || !is_writable($cfg['dir'])) {
        return $fallo('La carpeta de respaldos no existe o no tiene permisos de escritura.');
    }

    if (!is_file($cfg['cnf'])) {
        return $fallo('Falta config/mysql-backup.cnf (copia mysql-backup.cnf.example).');
    }

    $mysqldump = localizarMysqldump();
    if ($mysqldump === null) {
        return $fallo('No se encontró mysqldump. Indica su ruta en config/backup.php.');
    }

    $opciones = match ($tipo) {
        'full'   => ['--routines', '--triggers', '--events'],
        'schema' => ['--no-data', '--routines', '--triggers', '--events'],
        'data'   => ['--no-create-info', '--skip-triggers'],
    };

    $marca   = date('Y-m-d_H-i-s');
    $nombre  = $cfg['db'] . '_' . $tipo . '_' . $marca . '.sql.gz';
    $destino = $cfg['dir'] . DIRECTORY_SEPARATOR . $nombre;
    $parcial = $destino . '.part';
    $errFile = $destino . '.err';

    $comando = array_merge(
        [$mysqldump, '--defaults-extra-file=' . $cfg['cnf']], // debe ir primero
        [
            '--single-transaction', '--quick', '--no-tablespaces', '--hex-blob',
            '--set-gtid-purged=OFF', '--default-character-set=utf8mb4',
        ],
        $opciones,
        [$cfg['db']]
    );

    backupLog('INFO', "Iniciando respaldo '$tipo' -> $nombre");
    $inicio = time();

    $proc = @proc_open(
        $comando,
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $errFile, 'w']],
        $pipes
    );

    if (!is_resource($proc)) {
        return $fallo('No se pudo ejecutar mysqldump.');
    }

    fclose($pipes[0]);
    $gz = gzopen($parcial, 'wb9');
    if ($gz === false) {
        fclose($pipes[1]);
        proc_close($proc);
        @unlink($errFile);

        return $fallo('No se pudo crear el archivo de respaldo.');
    }

    while (!feof($pipes[1])) {
        $bloque = fread($pipes[1], 65536);
        if ($bloque === false || $bloque === '') {
            continue;
        }
        gzwrite($gz, $bloque);
    }
    fclose($pipes[1]);
    gzclose($gz);
    $codigo = proc_close($proc);

    $detalleError = is_file($errFile) ? trim((string) file_get_contents($errFile)) : '';
    @unlink($errFile);

    if ($codigo !== 0) {
        @unlink($parcial);

        return $fallo('mysqldump terminó con error: ' . mb_substr($detalleError !== '' ? $detalleError : "código $codigo", 0, 400));
    }

    $problema = backupVerificarArchivo($parcial);
    if ($problema !== null) {
        @unlink($parcial);

        return $fallo($problema);
    }

    if (!@rename($parcial, $destino)) {
        @unlink($parcial);

        return $fallo('No se pudo guardar el archivo final.');
    }

    $tamano   = (int) filesize($destino);
    $duracion = time() - $inicio;
    $borrados = backupLimpiarAntiguos();

    backupLog('INFO', 'Respaldo verificado: ' . backupFormatoTamano($tamano) . ", {$duracion}s, $borrados antiguos eliminados");

    return ['ok' => true, 'archivo' => $nombre, 'tamano' => $tamano, 'duracion' => $duracion, 'error' => null, 'borrados' => $borrados];
}

function listarBackups(): array
{
    $cfg = backupConfig();
    $res = [];

    foreach (glob($cfg['dir'] . DIRECTORY_SEPARATOR . '*.sql.gz') ?: [] as $ruta) {
        $nombre = basename($ruta);
        if (!preg_match(BACKUP_PATRON, $nombre, $m)) {
            continue;
        }
        $tam = (int) filesize($ruta);
        $res[] = [
            'nombre'         => $nombre,
            'tipo'           => $m[1],
            'tamano'         => $tam,
            'tamano_legible' => backupFormatoTamano($tam),
            'fecha_ts'       => (int) filemtime($ruta),
        ];
    }

    usort($res, fn($a, $b) => $b['fecha_ts'] <=> $a['fecha_ts']);

    return $res;
}

/** Borra respaldos de más de N días, conservando siempre los más recientes. */
function backupLimpiarAntiguos(): int
{
    $cfg = backupConfig();
    $lista = listarBackups();
    $limite = time() - ((int) $cfg['retencion_dias'] * 86400);
    $borrados = 0;

    foreach ($lista as $i => $b) {
        if ($i < (int) $cfg['min_conservar']) {
            continue;
        }
        if ($b['fecha_ts'] < $limite && @unlink($cfg['dir'] . DIRECTORY_SEPARATOR . $b['nombre'])) {
            $borrados++;
        }
    }

    return $borrados;
}

/** Ruta absoluta de un respaldo existente, o null si el nombre no es válido. */
function backupRutaSegura(string $nombre): ?string
{
    if (!preg_match(BACKUP_PATRON, $nombre)) {
        return null;
    }

    $cfg  = backupConfig();
    $ruta = realpath($cfg['dir'] . DIRECTORY_SEPARATOR . $nombre);

    if ($ruta === false || dirname($ruta) !== $cfg['dir'] || !is_file($ruta)) {
        return null;
    }

    return $ruta;
}
