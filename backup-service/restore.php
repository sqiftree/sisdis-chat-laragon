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

$requestedFile = (string)($body['filename'] ?? $body['file_name'] ?? '');
$filename = basename($requestedFile);

if ($filename === '' || !preg_match('/^backup_\d{8}_\d{6}\.sql$/', $filename)) {
    backupJsonError('Nama file backup tidak valid. Format wajib: backup_YYYYMMDD_HHMMSS.sql', 400);
}

$backupDir = rtrim($config['backup_dir'], '/\\') . DIRECTORY_SEPARATOR;
$fullPath = $backupDir . $filename;

if (!is_file($fullPath)) {
    backupJsonError("File backup '{$filename}' tidak ditemukan di penyimpanan lokal.", 404);
}

$db = $config['db'];
$args = [
    $config['mysql_cli_path'],
    '--host=' . (string)($db['host'] ?? ''),
    '--port=' . (string)((int)($db['port'] ?? 3306)),
    '--user=' . (string)($db['user'] ?? ''),
    '--password=' . (string)($db['pass'] ?? ''),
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

$result = runBackupProcess($args, null, $fullPath);
$isSuccess = ($result['exit_code'] === 0);
$sizeBytes = (int)filesize($fullPath);
$notes = $isSuccess
    ? "Database dipulihkan dari {$filename}"
    : ($result['stderr'] !== '' ? $result['stderr'] : 'Proses mysql import gagal.');

$requestedBy = isset($body['requested_by']) && is_numeric($body['requested_by']) ? (int)$body['requested_by'] : 0;
if ($requestedBy > 0) {
    try {
        $pdo = backupPdo($db);
        $stmt = $pdo->prepare(
            "INSERT INTO backup_logs (requested_by, type, filename, status, size_bytes, message)
             VALUES (:requested_by, 'restore', :filename, :status, :size_bytes, :message)"
        );
        $stmt->execute([
            ':requested_by' => $requestedBy,
            ':filename'     => $filename,
            ':status'       => $isSuccess ? 'success' : 'failed',
            ':size_bytes'   => $sizeBytes,
            ':message'      => mb_substr($notes, 0, 255),
        ]);
    } catch (Throwable $e) {
        // Tetap kembalikan response JSON meskipun logging gagal
    }
}

if (!$isSuccess) {
    backupJsonError('Proses restore gagal: ' . $notes, 500);
}

backupJsonOk([
    'restored_from' => $filename,
    'size_bytes'    => $sizeBytes,
    'message'       => 'Restore Cloud Database berhasil dilakukan.',
]);
