<?php
// config/backup.php
// Ajustes de los respaldos. Las credenciales NO van aquí: están en
// config/mysql-backup.cnf (copia de mysql-backup.cnf.example, fuera de git).

return [
    'db'             => 'taqueria',
    'dir'            => __DIR__ . '/../Backups',
    'cnf'            => __DIR__ . '/mysql-backup.cnf',
    'retencion_dias' => 30,   // se borran respaldos más viejos que esto...
    'min_conservar'  => 5,    // ...pero siempre se conservan los N más recientes
    // Ruta completa a mysqldump si no está en el PATH. Vacío = autodetectar
    // (PATH y carpeta de Laragon).
    'mysqldump'      => '',
];
