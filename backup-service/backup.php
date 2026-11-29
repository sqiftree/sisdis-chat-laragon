<?php
// backup-service/backup.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, X-Shared-Secret');

$config = require __DIR__ . '/config.local.php';

// 1. Validasi Shared Secret (bisa lewat Header X-Shared-Secret atau POST/GET)
$headers = function_exists('getallheaders') ? getallheaders() : [];
$clientSecret = $headers['X-Shared-Secret'] 
    ?? $headers['x-shared-secret'] 
    ?? $_POST['shared_secret'] 
    ?? $_GET['shared_secret'] 
    ?? '';

if (!hash_equals($config['shared_secret'], $clientSecret)) {
    http_response_code(401);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Unauthorized: shared_secret tidak valid.'
    ]);
    exit;
}

// 2. Koneksi PDO ke Cloud Database untuk logging
$db = $config['db'];
try {
    $dsn = "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4";
    $pdo = new PDO($dsn, $db['user'], $db['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::MYSQL_ATTR_SSL_CA => 'C:/laragon/etc/ssl/cacert.pem',
    PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Gagal terhubung ke Cloud DB: ' . $e->getMessage()
    ]);
    exit;
}

// 3. Siapkan direktori HDD lokal & nama file backup
$backupDir = rtrim($config['storage']['backup_dir'], '/\\') . DIRECTORY_SEPARATOR;
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0777, true);
}

$triggeredBy = $_POST['user'] ?? $_GET['user'] ?? 'admin_client';
$timestamp   = date('Ymd_His');
$fileName    = "backup_{$db['name']}_{$timestamp}.sql";
$fullPath    = $backupDir . $fileName;

// 4. Eksekusi perintah mysqldump
$mysqldump = $config['storage']['mysqldump_path'];
$command = sprintf(
    '"%s" --host=%s --port=%s --user=%s --password=%s --ssl-mode=REQUIRED --single-transaction --set-gtid-purged=OFF %s > "%s" 2>&1',
    $mysqldump,
    escapeshellarg($db['host']),
    escapeshellarg($db['port']),
    escapeshellarg($db['user']),
    escapeshellarg($db['pass']),
    escapeshellarg($db['name']),
    $fullPath
);

exec($command, $output, $returnVar);

// 5. Verifikasi hasil dump & catat ke backup_logs
$isSuccess = ($returnVar === 0 && file_exists($fullPath) && filesize($fullPath) > 0);
$fileSizeKb = $isSuccess ? round(filesize($fullPath) / 1024, 2) : 0;
$statusStr  = $isSuccess ? 'SUCCESS' : 'FAILED';
$notes      = $isSuccess ? 'Backup berhasil disimpan ke HDD lokal.' : implode("\n", $output);

if (!$isSuccess && file_exists($fullPath)) {
    unlink($fullPath); // Hapus file corrupt/kosong jika gagal
}

$stmt = $pdo->prepare("
    INSERT INTO backup_logs (file_name, file_path, file_size_kb, action_type, status, triggered_by, notes)
    VALUES (:file_name, :file_path, :file_size_kb, 'BACKUP', :status, :triggered_by, :notes)
");
$stmt->execute([
    ':file_name'    => $fileName,
    ':file_path'    => $fullPath,
    ':file_size_kb' => $fileSizeKb,
    ':status'       => $statusStr,
    ':triggered_by' => $triggeredBy,
    ':notes'        => $notes
]);

if ($isSuccess) {
    echo json_encode([
        'status'    => 'success',
        'message'   => 'Backup database berhasil disimpan ke HDD PC lokal.',
        'file_name' => $fileName,
        'size_kb'   => $fileSizeKb,
        'path'      => $fullPath
    ]);
} else {
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Proses mysqldump gagal.',
        'detail'  => $notes
    ]);
}