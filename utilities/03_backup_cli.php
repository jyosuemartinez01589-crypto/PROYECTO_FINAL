<?php
// utilities/03_backup_cli.php
// Respaldo desde consola (lo usa la tarea programada de Windows).
//
// Uso:  php utilities\03_backup_cli.php [full|schema|data]

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo desde la línea de comandos.');
}

require_once __DIR__ . '/../includes/backup.php';

$tipo = $argv[1] ?? 'full';
$r = ejecutarBackup($tipo);

if ($r['ok']) {
    echo 'OK | ' . $r['archivo'] . ' | ' . backupFormatoTamano($r['tamano']) . ' | ' . $r['duracion'] . "s\n";
    exit(0);
}

fwrite(STDERR, 'ERROR | ' . $r['error'] . "\n");
exit(1);
