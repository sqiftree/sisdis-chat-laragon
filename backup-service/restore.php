<?php
// backup-service/restore.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, X-Shared-Secret');

$config = require __DIR__ . '/config.local.php';

// 1. Validasi Shared Secret
$headers = function_exists('getallheaders') ? getallheaders() : [];
$clientSecret = $headers['X-Shared-Secret'] 
    ?? $headers['x-shared-secret'] 
    ?? $_POST['shared_secret'] 
    ?? $_GET['shared_secret'] 
    ?? '';

if (!hash_equals($config['shared_secret'], $clientSecret)) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized: shared_secret tidak valid.']);
    exit;
}

// 2. Ambil nama file backup yang ingin di-restore (gunakan basename untuk cegah Path Traversal)
$inputData = json_decode(file_get_contents('php://input'), true) ?? [];
$requestedFile = $_POST['file_name'] ?? $inputData['file_name'] ?? $_GET['file_name'] ?? '';
$fileName = basename($requestedFile);

if (empty($fileName)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Parameter file_name wajib diisi.']);
    exit;
}

$backupDir = rtrim($config['storage']['backup_dir'], '/\\') . DIRECTORY_SEPARATOR;
$fullPath  = $backupDir . $fileName;

if (!file_exists($fullPath)) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => "File backup '{$fileName}' tidak ditemukan di HDD lokal."]);
    exit;
}

// 3. Jalankan perintah mysql import ke Cloud Database
$db = $config['db'];
$mysqlBin = $config['storage']['mysql_path'];
$command = sprintf(
    '"%s" --host=%s --port=%s --user=%s --password=%s --ssl-mode=REQUIRED %s < "%s" 2>&1',
    $mysqlBin,
    escapeshellarg($db['host']),
    escapeshellarg($db['port']),
    escapeshellarg($db['user']),
    escapeshellarg($db['pass']),
    escapeshellarg($db['name']),
    $fullPath
);

exec($command, $output, $returnVar);

$isSuccess  = ($returnVar === 0);
$statusStr  = $isSuccess ? 'SUCCESS' : 'FAILED';
$notes      = $isSuccess ? "Database dipulihkan dari {$fileName}" : implode("\n", $output);
$triggeredBy = $_POST['user'] ?? $inputData['user'] ?? 'admin_recovery';

// 4. Catat proses restore ke tabel backup_logs (setelah tabel pulih)
try {
    $dsn = "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4";
    $pdo = new PDO($dsn, $db['user'], $db['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::MYSQL_ATTR_SSL_CA => 'C:/laragon/etc/ssl/cacert.pem',
    PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => false,
    ]);

    $stmt = $pdo->prepare("
        INSERT INTO backup_logs (file_name, file_path, file_size_kb, action_type, status, triggered_by, notes)
        VALUES (:file_name, :file_path, :file_size_kb, 'RESTORE', :status, :triggered_by, :notes)
    ");
    $stmt->execute([
        ':file_name'    => $fileName,
        ':file_path'    => $fullPath,
        ':file_size_kb' => round(filesize($fullPath) / 1024, 2),
        ':status'       => $statusStr,
        ':triggered_by' => $triggeredBy,
        ':notes'        => $notes
    ]);
} catch (PDOException $e) {
    // Tetap kembalikan response JSON meskipun logging tertunda
}

if ($isSuccess) {
    echo json_encode([
        'status'        => 'success',
        'message'       => 'Restore Cloud Database berhasil dilakukan.',
        'restored_from' => $fileName
    ]);
} else {
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Proses restore gagal.',
        'detail'  => $notes
    ]);
}