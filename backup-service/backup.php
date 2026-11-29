<?php
declare(strict_types=1);

require_once __DIR__ . '/common.php';

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    backupJsonError('Metode HTTP tidak diizinkan. Gunakan POST.', 405);
}

$config = backupConfig();
$body = readBackupRequestBody();
requireBackupToken($config, $body);

$db = $config['db'];
$backupDir = rtrim($config['backup_dir'], '/\\') . DIRECTORY_SEPARATOR;
if (!is_dir($backupDir) && !mkdir($backupDir, 0750, true) && !is_dir($backupDir)) {
    backupJsonError('Gagal menyiapkan direktori backup lokal.', 500);
}

$timestamp = gmdate('Ymd_His');
$filename = "backup_{$timestamp}.sql";
$fullPath = $backupDir . $filename;

$args = [
    $config['mysqldump_path'],
    '--host=' . (string)($db['host'] ?? ''),
    '--port=' . (string)((int)($db['port'] ?? 3306)),
    '--user=' . (string)($db['user'] ?? ''),
    '--password=' . (string)($db['pass'] ?? ''),
    ...$config['dump_options'],
    // backup_logs tidak ikut di-dump: riwayat backup/restore tidak boleh ikut mundur saat restore.
    '--ignore-table=' . (string)($db['name'] ?? '') . '.backup_logs',
];

$sslCa = (string)($db['ssl_ca'] ?? '');
if (!isLocalDbHost((string)($db['host'] ?? '')) || $sslCa !== '') {
    if ($sslCa !== '' && is_readable($sslCa)) {
        $args[] = '--ssl-ca=' . $sslCa;
    } else {
        $args[] = '--ssl-mode=REQUIRED';
    }
}

$args[] = (string)($db['name'] ?? '');

$result = runBackupProcess($args, $fullPath, null);
$isSuccess = ($result['exit_code'] === 0 && is_file($fullPath) && filesize($fullPath) > 0);
$sizeBytes = $isSuccess ? (int)filesize($fullPath) : 0;

if (!$isSuccess && is_file($fullPath)) {
    @unlink($fullPath);
}

// Jika dipanggil langsung (tanpa log_id dari app/api/backup_request.php) dan requested_by valid (int),
// catat ke tabel backup_logs sesuai schema.sql. Jika log_id dikirim oleh app server, biarkan app server
// yang memperbarui baris pending agar tidak terjadi duplikasi log.
$logId = isset($body['log_id']) && is_numeric($body['log_id']) ? (int)$body['log_id'] : 0;
$requestedBy = isset($body['requested_by']) && is_numeric($body['requested_by']) ? (int)$body['requested_by'] : 0;

if ($logId === 0 && $requestedBy > 0) {
    try {
        $pdo = backupPdo($db);
        $stmt = $pdo->prepare(
            "INSERT INTO backup_logs (requested_by, type, filename, status, size_bytes, message)
             VALUES (:requested_by, 'backup', :filename, :status, :size_bytes, :message)"
        );
        $stmt->execute([
            ':requested_by' => $requestedBy,
            ':filename'     => $isSuccess ? $filename : null,
            ':status'       => $isSuccess ? 'success' : 'failed',
            ':size_bytes'   => $isSuccess ? $sizeBytes : null,
            ':message'      => mb_substr(
                $isSuccess ? 'Backup berhasil disimpan di PC backup.' : ($result['stderr'] !== '' ? $result['stderr'] : 'mysqldump gagal.'),
                0,
                255
            ),
        ]);
    } catch (Throwable $e) {
        // Jangan batalkan hasil dump fisik jika logging ke DB gagal
    }
}

if (!$isSuccess) {
    $detail = $result['stderr'] !== '' ? $result['stderr'] : 'Proses mysqldump gagal.';
    backupJsonError('Proses mysqldump gagal: ' . $detail, 500);
}

backupJsonOk([
    'filename'   => $filename,
    'size_bytes' => $sizeBytes,
    'size_kb'    => round($sizeBytes / 1024, 2),
    'message'    => 'Backup database berhasil disimpan ke HDD PC lokal.',
]);
