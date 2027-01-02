<?php
date_default_timezone_set('Asia/Jakarta');

$localCfg = [];
$localCfgPath = __DIR__ . DIRECTORY_SEPARATOR . 'db.local.php';
if (is_file($localCfgPath)) {
    $loaded = require $localCfgPath;
    if (is_array($loaded)) {
        $localCfg = $loaded;
    }
}

$envHost = getenv('MYSQLHOST');
$envPort = getenv('MYSQLPORT');
$envName = getenv('MYSQLDATABASE');
$envUser = getenv('MYSQLUSER');
$envPass = getenv('MYSQLPASSWORD');

define('DB_HOST', isset($localCfg['host']) && $localCfg['host'] !== '' ? (string)$localCfg['host'] : (($envHost !== false && $envHost !== '') ? $envHost : ((getenv('DB_HOST') !== false && getenv('DB_HOST') !== '') ? (string)getenv('DB_HOST') : '127.0.0.1')));
define('DB_PORT', isset($localCfg['port']) && $localCfg['port'] !== '' ? (string)$localCfg['port'] : (($envPort !== false && $envPort !== '') ? $envPort : ((getenv('DB_PORT') !== false && getenv('DB_PORT') !== '') ? (string)getenv('DB_PORT') : '3306')));
define('DB_NAME', isset($localCfg['name']) && $localCfg['name'] !== '' ? (string)$localCfg['name'] : (($envName !== false && $envName !== '') ? $envName : ((getenv('DB_NAME') !== false && getenv('DB_NAME') !== '') ? (string)getenv('DB_NAME') : 'kai_pinjam_ti')));
define('DB_USER', isset($localCfg['user']) && $localCfg['user'] !== '' ? (string)$localCfg['user'] : (($envUser !== false && $envUser !== '') ? $envUser : ((getenv('DB_USER') !== false && getenv('DB_USER') !== '') ? (string)getenv('DB_USER') : 'root')));
define('DB_PASS', array_key_exists('pass', $localCfg) ? (string)$localCfg['pass'] : ($envPass !== false ? $envPass : (getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : '')));

function ensure_schema(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $exists = $pdo->query("SHOW TABLES LIKE 'loans'")->fetchColumn();
    if ($exists !== false) {
        $hasBefore = $pdo->query("SHOW COLUMNS FROM loans LIKE 'photo_before'")->fetchColumn();
        if ($hasBefore === false) {
            $pdo->exec("ALTER TABLE `loans` ADD COLUMN `photo_before` VARCHAR(255) DEFAULT NULL AFTER `admin_note`");
        }
        $hasAfter = $pdo->query("SHOW COLUMNS FROM loans LIKE 'photo_after'")->fetchColumn();
        if ($hasAfter === false) {
            $pdo->exec("ALTER TABLE `loans` ADD COLUMN `photo_after` VARCHAR(255) DEFAULT NULL AFTER `photo_before`");
        }
        $statusType = (string)($pdo->query("SHOW COLUMNS FROM loans LIKE 'status'")->fetch()['Type'] ?? '');
        if ($statusType !== '' && strpos($statusType, 'menunggu_konfirmasi') === false) {
            $pdo->exec("ALTER TABLE `loans` MODIFY COLUMN `status` ENUM('menunggu', 'disetujui', 'menunggu_konfirmasi', 'ditolak', 'dikembalikan') NOT NULL DEFAULT 'menunggu'");
        }
        return;
    }

    $sqlPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'kai_pinjam_ti.sql';
    if (!is_file($sqlPath)) {
        return;
    }

    $sql = file_get_contents($sqlPath);
    if ($sql === false) {
        return;
    }

    $sql = preg_replace('/^\s*CREATE\s+DATABASE\b[^;]*;/mi', '', $sql) ?? $sql;
    $sql = preg_replace('/^\s*USE\s+`?[^`;]+`?\s*;/mi', '', $sql) ?? $sql;
    $sql = trim($sql);
    if ($sql === '') {
        return;
    }

    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
    try {
        $pdo->exec($sql);
    } finally {
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    }
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        ensure_schema($pdo);
    } catch (PDOException $e) {
        http_response_code(500);
        exit('Koneksi database gagal. Pastikan MySQL aktif dan database/kai_pinjam_ti.sql sudah diimpor.');
    }

    return $pdo;
}
