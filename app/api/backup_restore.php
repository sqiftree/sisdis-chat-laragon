<?php
declare(strict_types=1);

/**
 * Pemulihan database dari PC Backup — KHUSUS ADMIN (PRD 9.4).
 *
 * GET  backup_restore.php
 *      Daftar file .sql di PC backup (diteruskan ke backup-service/public/list.php).
 *
 * POST backup_restore.php   {filename, confirm: "RESTORE", csrf_token}
 *      Konfirmasi 2 langkah: UI meminta admin mengetik RESTORE.
 *      Diteruskan ke backup-service/public/restore.php; log restore dicatat oleh backup service.
 *
 * URL list/restore diturunkan dari backup_service_url (…/backup.php -> …/list.php, …/restore.php).
 */

require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/csrf.php';

requireMethod('GET', 'POST');
set_time_limit(300);

function backupServiceCall(string $script, ?array $payload, int $timeout): array
{
    $config = appConfig();
    $base = trim((string)($config['backup_service_url'] ?? ''));
    if ($base === '') {
        jsonError('backup_service_url belum diisi di app/config/config.local.php.', 500);
    }
    $url = preg_replace('~/[^/]*\.php$~', '', $base) . '/' . $script;

    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Content-Type: application/json',
            'X-Backup-Token: ' . (string)($config['backup_token'] ?? ''),
        ],
    ];
    if ($payload !== null) {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_THROW_ON_ERROR);
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        jsonError('PC backup tidak bisa dihubungi: ' . $err, 502);
    }
    $reply = json_decode((string)$raw, true);
    if ($code < 200 || $code >= 300 || !is_array($reply) || ($reply['ok'] ?? false) !== true) {
        $msg = is_array($reply) ? (string)($reply['error'] ?? $reply['message'] ?? '') : '';
        jsonError('PC backup menolak (HTTP ' . $code . '): ' . ($msg !== '' ? $msg : 'tanpa keterangan'), 502);
    }
    return $reply['data'] ?? [];
}

try {
    $pdo = getPdo();
    $admin = requireAdmin($pdo);

    if (strtoupper($_SERVER['REQUEST_METHOD']) === 'GET') {
        $data = backupServiceCall('list.php', null, 15);
        jsonResponse(['files' => $data['files'] ?? $data['local_files'] ?? []]);
    }

    $body = readRequestBody();
    requireCsrf($body);

    $filename = (string)($body['filename'] ?? '');
    if (!preg_match('/^backup_[A-Za-z0-9_]*\d{8}_\d{6}\.sql$/', $filename)) {
        jsonError('Nama file backup tidak valid.', 422);
    }
    if (($body['confirm'] ?? '') !== 'RESTORE') {
        jsonError('Konfirmasi restore belum diisi. Ketik RESTORE untuk melanjutkan.', 422);
    }

    $data = backupServiceCall('restore.php', [
        'filename' => $filename,
        'requested_by' => (int)$admin['id'],
    ], 280);

    jsonResponse([
        'restored_from' => $data['restored_from'] ?? $filename,
        'server_time_utc' => databaseTime(),
    ]);
} catch (Throwable $e) {
    jsonError('Gagal memproses pemulihan database.', 500);
}
