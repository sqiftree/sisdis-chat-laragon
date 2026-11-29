<?php
// backup-service/list.php — daftar file .sql di HDD PC backup + 20 log terakhir dari Cloud DB
require __DIR__ . '/_lib.php';
requireSecret();

$dir = backupDir();
$files = glob($dir . 'backup_*.sql') ?: [];
usort($files, fn($a, $b) => filemtime($b) <=> filemtime($a));

$local = array_map(fn($f) => [
    'filename'     => basename($f),
    'size_bytes'   => filesize($f),
    'size_kb'      => round(filesize($f) / 1024, 2),
    'modified_utc' => gmdate('Y-m-d\TH:i:s\Z', filemtime($f)),
], $files);

$logs = [];
$dbStatus = 'online';
try {
    $logs = cloudPdo()->query(
        'SELECT id, requested_by, type, filename, status, size_bytes, message, created_at
         FROM backup_logs ORDER BY id DESC LIMIT 20'
    )->fetchAll();
} catch (Throwable $e) {
    $dbStatus = 'offline';
}

ok([
    'cloud_db_status' => $dbStatus,
    'total_files'     => count($local),
    'files'           => $local,
    'backup_logs'     => $logs,
]);
