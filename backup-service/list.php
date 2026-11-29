<?php
declare(strict_types=1);

require_once __DIR__ . '/common.php';

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    backupJsonError('Metode HTTP tidak diizinkan. Gunakan GET.', 405);
}

$config = backupConfig();
requireBackupToken($config);

$backupDir = rtrim($config['backup_dir'], '/\\') . DIRECTORY_SEPARATOR;
$localFiles = [];

if (is_dir($backupDir)) {
    $files = glob($backupDir . '*.sql') ?: [];
    usort($files, static fn(string $a, string $b): int => (int)filemtime($b) <=> (int)filemtime($a));

    foreach ($files as $file) {
        $sizeBytes = (int)filesize($file);
        $localFiles[] = [
            'filename'        => basename($file),
            'size_bytes'      => $sizeBytes,
            'size_kb'         => round($sizeBytes / 1024, 2),
            'modified_at_utc' => gmdate('Y-m-d\TH:i:s\Z', (int)filemtime($file)),
        ];
    }
}

$logs = [];
$dbStatus = 'online';
try {
    $pdo = backupPdo($config['db']);
    $stmt = $pdo->query(
        'SELECT id, requested_by, type, filename, status, size_bytes, message, created_at
         FROM backup_logs
         ORDER BY id DESC
         LIMIT 20'
    );
    $logs = $stmt->fetchAll();
} catch (Throwable $e) {
    $dbStatus = 'offline';
}

backupJsonOk([
    'cloud_db_status' => $dbStatus,
    'total_files'     => count($localFiles),
    'local_files'     => $localFiles,
    'backup_logs'     => $logs,
]);
