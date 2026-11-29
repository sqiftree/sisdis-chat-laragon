<?php
// backup-service/restore.php — pulihkan Cloud DB dari file .sql di HDD PC backup
//   POST  header X-Backup-Token / X-Shared-Secret
//   body  {"filename":"backup_YYYYMMDD_HHMMSS.sql","requested_by":<user id admin>}
require __DIR__ . '/_lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    fail('Gunakan metode POST.', 405);
}
requireSecret();

$c = backupConfig();
$body = requestBody();
$fileName = basename((string)($body['filename'] ?? $body['file_name'] ?? ''));

if (!validBackupName($fileName)) {
    fail('Nama file backup tidak valid.', 422);
}
$fullPath = backupDir() . $fileName;
if (!is_file($fullPath)) {
    fail("File backup '{$fileName}' tidak ditemukan di PC backup.", 404);
}

$command = sprintf(
    '"%s" %s %s < %s 2>&1',
    $c['mysql_path'],
    mysqlArgs(),
    escapeshellarg((string)$c['db']['name']),
    escapeshellarg($fullPath)
);
exec($command, $output, $code);
$success = $code === 0;
$detail = trim(implode("\n", $output));

// Catat restore ke backup_logs (setelah data pulih). Waktu dari Cloud DB.
$requestedBy = (int)($body['requested_by'] ?? 0);
try {
    $pdo = cloudPdo();
    if ($requestedBy <= 0) {
        $requestedBy = (int)$pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn();
    }
    $pdo->prepare("INSERT INTO backup_logs (requested_by, type, filename, status, size_bytes, message)
                   VALUES (:u, 'restore', :f, :s, :sz, :m)")
        ->execute([
            ':u'  => $requestedBy,
            ':f'  => $fileName,
            ':s'  => $success ? 'success' : 'failed',
            ':sz' => filesize($fullPath),
            ':m'  => mb_substr($success ? 'Database dipulihkan dari PC backup' : 'Restore gagal: ' . $detail, 0, 255),
        ]);
} catch (Throwable $e) {
    // Log gagal dicatat tidak membatalkan hasil restore
}

if (!$success) {
    fail('Restore gagal: ' . mb_substr($detail, 0, 200), 500);
}
ok(['restored_from' => $fileName, 'message' => 'Restore Cloud Database berhasil.']);
