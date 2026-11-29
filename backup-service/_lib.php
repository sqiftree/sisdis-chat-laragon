<?php
// backup-service/_lib.php — helper bersama backup.php, list.php, restore.php
declare(strict_types=1);

set_time_limit(300);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Opsi mysqldump (MySQL 8 client) untuk TiDB Cloud:
//  --column-statistics=0 : TiDB tidak punya information_schema.COLUMN_STATISTICS
//  --no-tablespaces      : user TiDB Cloud tidak punya hak PROCESS
//  --skip-add-locks      : jangan tulis LOCK TABLES ke file (aman saat restore ke TiDB)
//  --set-gtid-purged=OFF : TiDB tidak memakai GTID
const DEFAULT_DUMP_OPTIONS = '--single-transaction --skip-add-locks --no-tablespaces --column-statistics=0 --set-gtid-purged=OFF';

function out(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Format balasan yang dipahami app server (backup_request.php Giska): {ok, data|error}
// + field lama (status/message) supaya tetap enak dibaca kalau dites pakai curl.
function ok(array $data): never
{
    out(['ok' => true, 'status' => 'success', 'data' => $data] + $data);
}

function fail(string $message, int $status = 500, array $extra = []): never
{
    out(['ok' => false, 'status' => 'error', 'error' => $message, 'message' => $message] + $extra, $status);
}

// Config: utamakan config/config.local.php, tetap dukung config.local.php di root folder.
function backupConfig(): array
{
    static $config;
    if ($config !== null) {
        return $config;
    }
    foreach ([__DIR__ . '/config/config.local.php', __DIR__ . '/config.local.php'] as $path) {
        if (is_file($path)) {
            $raw = require $path;
            break;
        }
    }
    if (!isset($raw) || !is_array($raw)) {
        fail('config.local.php belum dibuat di PC backup.', 500);
    }
    // Dukung dua bentuk: key datar (config.example.php) atau dibungkus 'storage'
    $s = $raw['storage'] ?? [];
    return $config = [
        'shared_secret'  => (string)($raw['shared_secret'] ?? ''),
        'backup_dir'     => (string)($raw['backup_dir'] ?? $s['backup_dir'] ?? ''),
        'mysqldump_path' => (string)($raw['mysqldump_path'] ?? $s['mysqldump_path'] ?? 'mysqldump'),
        'mysql_path'     => (string)($raw['mysql_cli_path'] ?? $raw['mysql_path'] ?? $s['mysql_cli_path'] ?? $s['mysql_path'] ?? 'mysql'),
        'dump_options'   => (string)($raw['dump_options'] ?? DEFAULT_DUMP_OPTIONS),
        'ssl_mode'       => (string)($raw['ssl_mode'] ?? 'REQUIRED'),
        'db'             => $raw['db'] ?? [],
    ];
}

// Token antar-server: terima X-Backup-Token (dikirim app server) atau X-Shared-Secret.
function requireSecret(): void
{
    $expected = backupConfig()['shared_secret'];
    $sent = $_SERVER['HTTP_X_BACKUP_TOKEN'] ?? $_SERVER['HTTP_X_SHARED_SECRET'] ?? $_POST['shared_secret'] ?? '';
    if ($expected === '' || !is_string($sent) || !hash_equals($expected, $sent)) {
        fail('Unauthorized: token backup tidak valid.', 401);
    }
}

function requestBody(): array
{
    $json = json_decode((string)file_get_contents('php://input'), true);
    return is_array($json) ? $json + $_POST : $_POST;
}

function backupDir(): string
{
    $dir = rtrim(backupConfig()['backup_dir'], '/\\');
    if ($dir === '') {
        fail('backup_dir belum diisi di config.local.php.', 500);
    }
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        fail('Folder backup tidak bisa dibuat: ' . $dir, 500);
    }
    return $dir . DIRECTORY_SEPARATOR;
}

function cloudPdo(): PDO
{
    $db = backupConfig()['db'];
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], (int)$db['port'], $db['name']);
    $opt = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
    if (!empty($db['ssl_ca']) && is_file($db['ssl_ca'])) {
        $opt[PDO::MYSQL_ATTR_SSL_CA] = $db['ssl_ca'];
        $opt[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }
    $pdo = new PDO($dsn, (string)$db['user'], (string)$db['pass'], $opt);
    $pdo->exec("SET time_zone = '+00:00'");
    return $pdo;
}

// Argumen koneksi untuk mysqldump/mysql. Password lewat env MYSQL_PWD supaya
// tidak muncul di command line dan tidak ada warning yang ikut masuk ke file .sql.
function mysqlArgs(): string
{
    $c = backupConfig();
    $db = $c['db'];
    putenv('MYSQL_PWD=' . (string)$db['pass']);
    $args = sprintf('--host=%s --port=%d --user=%s', escapeshellarg((string)$db['host']), (int)$db['port'], escapeshellarg((string)$db['user']));
    if ($c['ssl_mode'] !== '') {
        $args .= ' --ssl-mode=' . $c['ssl_mode'];
    }
    if (!empty($db['ssl_ca']) && is_file($db['ssl_ca'])) {
        $args .= ' --ssl-ca=' . escapeshellarg($db['ssl_ca']);
    }
    return $args;
}

// Hanya nama file hasil backup.php yang boleh dipakai restore (cegah path traversal).
function validBackupName(string $name): bool
{
    return (bool)preg_match('/^backup_[A-Za-z0-9_]*\d{8}_\d{6}\.sql$/', $name);
}
