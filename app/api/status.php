<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/db.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    $config = appConfig();
    $start = hrtime(true);
    $utc = databaseTime($config['db']);
    $fetchedMs = round((hrtime(true) - $start) / 1e6);

    // Backup sukses terakhir (hanya waktu & status, tanpa data pribadi)
    $last = getPdo()->query(
        "SELECT created_at FROM backup_logs WHERE type = 'backup' AND status = 'success' ORDER BY id DESC LIMIT 1"
    )->fetchColumn();

    echo json_encode(['ok' => true, 'data' => [
        'node_name' => $config['node_name'],
        'server_time_utc' => $utc,
        'fetched_in_ms' => $fetchedMs,
        'last_backup_utc' => $last ? str_replace(' ', 'T', (string)$last) . 'Z' : null,
    ]], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Database belum terhubung. Periksa layanan MySQL, ekstensi PDO MySQL, dan konfigurasi koneksi.']);
}
