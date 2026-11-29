<?php
// backup-service/backup.php
// Dipanggil app server (app/api/backup_request.php) via HTTP POST:
//   header : X-Backup-Token: <shared_secret>
//   body   : {"log_id":..,"requested_by":..,"origin_node":".."}
// Balasan : {"ok":true,"data":{"filename":"backup_..sql","size_bytes":123,...}}
// Baris backup_logs sudah dibuat app server (status pending) -> di sini TIDAK INSERT,
// app server yang meng-update status success/failed berdasarkan balasan ini.
require __DIR__ . '/_lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    fail('Gunakan metode POST.', 405);
}
requireSecret();

$c = backupConfig();
$body = requestBody();
$origin = preg_replace('/[^A-Za-z0-9_.-]/', '', (string)($body['origin_node'] ?? '')) ?: '-';

$dir = backupDir();
$fileName = sprintf('backup_%s.sql', gmdate('Ymd_His'));
$fullPath = $dir . $fileName;

// backup_logs tidak ikut di-dump: riwayat backup/restore tidak boleh ikut mundur saat restore.
$dbName = (string)$c['db']['name'];
$command = sprintf(
    '"%s" %s %s --ignore-table=%s --result-file=%s %s 2>&1',
    $c['mysqldump_path'],
    mysqlArgs(),
    $c['dump_options'],
    escapeshellarg($dbName . '.backup_logs'),
    escapeshellarg($fullPath),
    escapeshellarg($dbName)
);
exec($command, $output, $code);

if ($code !== 0 || !is_file($fullPath) || filesize($fullPath) === 0) {
    if (is_file($fullPath)) {
        unlink($fullPath); // buang file kosong/rusak
    }
    $detail = trim(implode("\n", $output));
    fail('mysqldump gagal: ' . mb_substr($detail !== '' ? $detail : 'kode ' . $code, 0, 200), 500);
}

clearstatcache();
$size = filesize($fullPath);
ok([
    'filename'    => $fileName,
    'size_bytes'  => $size,
    'size_kb'     => round($size / 1024, 2),
    'log_id'      => isset($body['log_id']) ? (int)$body['log_id'] : null,
    'origin_node' => $origin,
    'message'     => 'Backup database berhasil disimpan ke HDD PC backup.',
]);
