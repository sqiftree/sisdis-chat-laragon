<?php
// Salin menjadi backup-service/config/config.local.php di PC backup (jangan di-commit).
return [
    'mysqldump_path' => 'C:/laragon/bin/mysql/<versi>/bin/mysqldump.exe',
    'mysql_cli_path' => 'C:/laragon/bin/mysql/<versi>/bin/mysql.exe',
    'backup_dir'     => 'C:/laragon/backup-sisdis',          // di luar folder www
    'shared_secret'  => 'GANTI_DENGAN_RAHASIA_PANJANG',       // = backup_token di config app tiap laptop
    // Default sudah cocok untuk MySQL 8 client + TiDB Cloud. Kalau pakai mysqldump MariaDB,
    // hapus --column-statistics=0 dan --set-gtid-purged=OFF.
    'dump_options'   => '--single-transaction --skip-add-locks --no-tablespaces --column-statistics=0 --set-gtid-purged=OFF',
    'ssl_mode'       => 'REQUIRED',                          // kosongkan '' kalau DB lokal tanpa SSL
    'db' => [
        'host' => '', 'port' => 4000, 'name' => 'sisdis_dev',
        'user' => '', 'pass' => '', 'ssl_ca' => __DIR__ . '/certs/ca.pem',
    ],
];
