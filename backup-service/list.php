<?php
// backup-service/list.php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, X-Shared-Secret');

$config = require __DIR__ . '/config.local.php';

// 1. Validasi Shared Secret
$headers = function_exists('getallheaders') ? getallheaders() : [];
$clientSecret = $headers['X-Shared-Secret'] 
    ?? $headers['x-shared-secret'] 
    ?? $_GET['shared_secret'] 
    ?? $_POST['shared_secret'] 
    ?? '';

if (!hash_equals($config['shared_secret'], $clientSecret)) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized: shared_secret tidak valid.']);
    exit;
}

// 2. Scan file .sql di HDD lokal
$backupDir = rtrim($config['storage']['backup_dir'], '/\\') . DIRECTORY_SEPARATOR;
$localFiles = [];

if (is_dir($backupDir)) {
    $files = glob($backupDir . '*.sql');
    // Urutkan dari yang terbaru
    usort($files, fn($a, $b) => filemtime($b) - filemtime($a));

    foreach ($files as $file) {
        $localFiles[] = [
            'file_name'   => basename($file),
            'size_kb'     => round(filesize($file) / 1024, 2),
            'modified_at' => date('Y-m-d H:i:s', filemtime($file))
        ];
    }
}

// 3. Ambil riwayat log dari Cloud DB (opsional jika Cloud DB sedang online)
$logs = [];
$dbStatus = 'online';
try {
    $db = $config['db'];
    $dsn = "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4";
    $pdo = new PDO($dsn, $db['user'], $db['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::MYSQL_ATTR_SSL_CA => 'C:/laragon/etc/ssl/cacert.pem',
    PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => false,
    ]);

    $stmt = $pdo->query("SELECT * FROM backup_logs ORDER BY created_at DESC LIMIT 20");
    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $dbStatus = 'offline (' . $e->getMessage() . ')';
}

echo json_encode([
    'status'           => 'success',
    'cloud_db_status'  => $dbStatus,
    'storage_location' => $backupDir,
    'total_files'      => count($localFiles),
    'local_files'      => $localFiles,
    'backup_logs'      => $logs
]);