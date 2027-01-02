<?php
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443)
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once dirname(__DIR__) . '/config/db.php';

function e(?string $v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function check_csrf(): bool
{
    $tok = $_POST['csrf'] ?? '';
    return is_string($tok)
        && $tok !== ''
        && isset($_SESSION['csrf'])
        && is_string($_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], $tok);
}

function flash(string $type, string $msg): void
{
    $allowed = ['success', 'error', 'info'];
    $safeType = in_array($type, $allowed, true) ? $type : 'info';
    $_SESSION['flash'] = ['type' => $safeType, 'msg' => $msg];
}

function get_flash(): ?array
{
    if (!empty($_SESSION['flash']) && is_array($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

function verify_pw(string $plain, string $stored): bool
{
    if (strpos($stored, 'sha256:') === 0) {
        $parts = explode(':', $stored, 3);
        if (count($parts) === 3) {
            return hash_equals($parts[2], hash('sha256', $parts[1] . $plain));
        }
        return false;
    }
    return password_verify($plain, $stored);
}

function current_user(): ?array
{
    if (empty($_SESSION['uid'])) {
        return null;
    }
    $uid = (int)$_SESSION['uid'];
    if ($uid <= 0) {
        return null;
    }

    static $cachedUid = null;
    static $cached = null;
    if ($cachedUid === $uid) {
        return $cached;
    }

    $st = db()->prepare('SELECT id, nip, name, email, role, unit_kerja FROM users WHERE id = ? LIMIT 1');
    $st->execute([$uid]);
    $row = $st->fetch();
    $cached = is_array($row) ? $row : null;
    $cachedUid = $uid;
    return $cached;
}

function switch_demo_role(string $targetRole): ?array
{
    if (!in_array($targetRole, ['pegawai', 'admin'], true)) {
        return null;
    }
    $preferredEmail = $targetRole === 'admin' ? 'admin@kai.id' : 'pegawai@kai.id';
    $st = db()->prepare('SELECT id, nip, name, email, role, unit_kerja FROM users WHERE role = ? ORDER BY (email = ?) DESC, id ASC LIMIT 1');
    $st->execute([$targetRole, $preferredEmail]);
    $target = $st->fetch();
    if (!is_array($target)) {
        return null;
    }
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$target['id'];
    return $target;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        redirect('login.php');
    }
    return $u;
}

function require_admin(): array
{
    $u = require_login();
    if ($u['role'] !== 'admin') {
        flash('error', 'Akses hanya untuk Admin TI');
        redirect('dashboard.php');
    }
    return $u;
}

function fmt_date(?string $d): string
{
    if ($d === null || trim($d) === '') {
        return '-';
    }
    $ts = strtotime($d);
    if ($ts === false) {
        return $d;
    }
    $bln = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $m = (int)date('n', $ts);
    return date('d', $ts) . ' ' . ($bln[$m] ?? '') . ' ' . date('Y', $ts);
}

function overdue_days(array $loan): int
{
    if (($loan['status'] ?? '') !== 'disetujui') {
        return 0;
    }
    $dueRaw = trim((string)($loan['due_date'] ?? ''));
    if ($dueRaw === '') {
        return 0;
    }
    $due = DateTimeImmutable::createFromFormat('!Y-m-d', substr($dueRaw, 0, 10));
    $today = DateTimeImmutable::createFromFormat('!Y-m-d', date('Y-m-d'));
    if ($due === false || $today === false || $today <= $due) {
        return 0;
    }
    return (int)$due->diff($today)->days;
}

function is_overdue(array $loan): bool
{
    return overdue_days($loan) > 0;
}

function loan_badge(array $loan): array
{
    if (is_overdue($loan)) {
        return ['Terlambat', 'badge-err'];
    }
    $status = (string)($loan['status'] ?? '');
    switch ($status) {
        case 'menunggu': return ['Menunggu', 'badge-warn'];
        case 'disetujui': return ['Dipinjam', 'badge-info'];
        case 'menunggu_konfirmasi': return ['Menunggu konfirmasi', 'badge-warn'];
        case 'dikembalikan': return ['Dikembalikan', 'badge-ok'];
        case 'ditolak': return ['Ditolak', 'badge-err'];
        default: return [ucfirst($status), 'badge-muted'];
    }
}

function save_condition_photo(?array $file, string $prefix = 'foto'): ?string
{
    if (!$file || empty($file['name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Gagal mengunggah file foto.');
    }
    $maxBytes = 5 * 1024 * 1024;
    if ((int)($file['size'] ?? 0) > $maxBytes) {
        throw new RuntimeException('Ukuran foto melebihi batas maksimal 5 MB.');
    }
    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        throw new RuntimeException('Format foto harus JPG, PNG, atau WEBP.');
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp) || @getimagesize($tmp) === false) {
        throw new RuntimeException('File yang diunggah bukan gambar yang valid.');
    }

    $destDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'loans';
    if (!is_dir($destDir)) {
        mkdir($destDir, 0775, true);
    }

    $safePrefix = preg_replace('/[^a-zA-Z0-9_-]/', '', $prefix) ?: 'foto';
    $filename = $safePrefix . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $target = $destDir . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($tmp, $target)) {
        throw new RuntimeException('Tidak dapat menyimpan file foto ke server.');
    }

    return 'uploads/loans/' . $filename;
}
