<?php
declare(strict_types=1);

/**
 * Helper bersama untuk layanan Backup Storage (backup-service).
 * Menyelaraskan konfigurasi, autentikasi token, koneksi Cloud DB,
 * dan format respons JSON dengan app/api/backup_request.php serta database/schema.sql.
 */

// mysqldump/import ke Cloud DB bisa lebih dari 30 detik; di Windows batas waktu PHP dihitung jam dinding.
set_time_limit(300);

/**
 * Opsi mysqldump (MySQL 8 client) yang aman untuk TiDB Cloud:
 *  --column-statistics=0 : TiDB tidak punya information_schema.COLUMN_STATISTICS
 *  --no-tablespaces      : user TiDB Cloud tidak punya hak PROCESS
 *  --skip-add-locks      : jangan tulis LOCK TABLES ke file (aman saat restore ke TiDB)
 *  --set-gtid-purged=OFF : TiDB tidak memakai GTID
 * Bisa ditimpa lewat 'dump_options' di config.local.php (mis. saat memakai mysqldump MariaDB).
 */
const DEFAULT_DUMP_OPTIONS = '--single-transaction --skip-add-locks --no-tablespaces --column-statistics=0 --set-gtid-purged=OFF';

function backupJsonHeaders(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
}

function backupJsonOk(array $data, int $status = 200): never
{
    backupJsonHeaders();
    http_response_code($status);
    echo json_encode(['ok' => true, 'data' => $data], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    exit;
}

function backupJsonError(string $message, int $status = 400, array $extra = []): never
{
    backupJsonHeaders();
    http_response_code($status);
    $payload = array_merge(['ok' => false, 'error' => $message], $extra);
    echo json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    exit;
}

function backupConfig(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    $candidates = [
        __DIR__ . '/config/config.local.php',
        __DIR__ . '/config.local.php',
        __DIR__ . '/config/config.example.php',
    ];

    foreach ($candidates as $path) {
        if (is_file($path)) {
            $raw = require $path;
            if (is_array($raw)) {
                $storage = is_array($raw['storage'] ?? null) ? $raw['storage'] : [];
                $config = [
                    'mysqldump_path' => (string)($raw['mysqldump_path'] ?? $storage['mysqldump_path'] ?? 'mysqldump'),
                    'mysql_cli_path' => (string)($raw['mysql_cli_path'] ?? $storage['mysql_cli_path'] ?? $storage['mysql_path'] ?? 'mysql'),
                    'backup_dir'     => (string)($raw['backup_dir'] ?? $storage['backup_dir'] ?? (__DIR__ . '/storage/backups')),
                    'shared_secret'  => (string)($raw['shared_secret'] ?? ''),
                    'dump_options'   => preg_split('/\s+/', trim((string)($raw['dump_options'] ?? DEFAULT_DUMP_OPTIONS)), -1, PREG_SPLIT_NO_EMPTY),
                    'db'             => is_array($raw['db'] ?? null) ? $raw['db'] : [],
                ];
                return $config;
            }
        }
    }

    backupJsonError('File konfigurasi backup-service tidak ditemukan.', 500);
}

function readBackupRequestBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    return $_POST;
}

function requireBackupToken(array $config, array $body = []): void
{
    $secret = trim((string)($config['shared_secret'] ?? ''));
    if ($secret === '') {
        backupJsonError('shared_secret belum diisi di backup-service/config/config.local.php.', 500);
    }

    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $normalized = [];
    foreach ($headers as $k => $v) {
        $normalized[strtolower((string)$k)] = (string)$v;
    }

    $clientSecret = $normalized['x-backup-token']
        ?? $normalized['x-shared-secret']
        ?? (isset($_SERVER['HTTP_X_BACKUP_TOKEN']) ? (string)$_SERVER['HTTP_X_BACKUP_TOKEN'] : null)
        ?? (isset($_SERVER['HTTP_X_SHARED_SECRET']) ? (string)$_SERVER['HTTP_X_SHARED_SECRET'] : null)
        ?? (isset($body['shared_secret']) ? (string)$body['shared_secret'] : '')
        ?? '';

    if ($clientSecret === '' || !hash_equals($secret, $clientSecret)) {
        backupJsonError('Unauthorized: token backup tidak valid.', 401);
    }
}

function backupPdo(array $db): PDO
{
    $host = (string)($db['host'] ?? '');
    $port = (int)($db['port'] ?? 3306);
    $name = (string)($db['name'] ?? '');
    $user = (string)($db['user'] ?? '');
    $pass = (string)($db['pass'] ?? '');
    $sslCa = (string)($db['ssl_ca'] ?? '');

    $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 5,
    ];

    if (!$local || $sslCa !== '') {
        if ($sslCa === '' || !is_readable($sslCa)) {
            throw new RuntimeException('Sertifikat CA (db.ssl_ca) tidak ditemukan atau tidak bisa dibaca.');
        }
        $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }

    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $name);
    $pdo = new PDO($dsn, $user, $pass, $options);
    $pdo->exec("SET time_zone = '+00:00'");
    return $pdo;
}

function isLocalDbHost(string $host): bool
{
    return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
}

/**
 * Jalankan perintah CLI dengan array argumen (aman dari command injection).
 *
 * @param list<string> $args
 * @return array{exit_code: int, stderr: string}
 */
function runBackupProcess(array $args, ?string $stdoutFile = null, ?string $stdinFile = null): array
{
    $descriptors = [
        0 => $stdinFile !== null ? ['file', $stdinFile, 'r'] : ['pipe', 'r'],
        1 => $stdoutFile !== null ? ['file', $stdoutFile, 'w'] : ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $proc = proc_open($args, $descriptors, $pipes);
    if (!is_resource($proc)) {
        return ['exit_code' => -1, 'stderr' => 'Gagal menjalankan proses eksternal.'];
    }

    if (isset($pipes[0])) {
        fclose($pipes[0]);
    }
    if (isset($pipes[1])) {
        stream_get_contents($pipes[1]);
        fclose($pipes[1]);
    }
    $stderr = isset($pipes[2]) ? trim((string)stream_get_contents($pipes[2])) : '';
    if (isset($pipes[2])) {
        fclose($pipes[2]);
    }

    $exitCode = proc_close($proc);
    return ['exit_code' => $exitCode, 'stderr' => $stderr];
}
