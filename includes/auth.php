<?php
if (session_status() === PHP_SESSION_NONE) {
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
    if (empty($_SESSION['csrf'])) {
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
    return is_string($tok) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $tok);
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function get_flash(): ?array
{
    if (!empty($_SESSION['flash'])) {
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
    static $cached = false;
    if ($cached !== false) {
        return $cached;
    }
    $st = db()->prepare('SELECT id, nip, name, email, role, unit_kerja FROM users WHERE id = ? LIMIT 1');
    $st->execute([(int)$_SESSION['uid']]);
    $cached = $st->fetch() ?: null;
    return $cached;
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
        flash('error', 'Akses hanya untuk Admin TI.');
        redirect('dashboard.php');
    }
    return $u;
}

function fmt_date(?string $d): string
{
    if (!$d) {
        return '-';
    }
    $ts = strtotime($d);
    if (!$ts) {
        return $d;
    }
    $bln = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return date('d', $ts) . ' ' . $bln[(int)date('n', $ts)] . ' ' . date('Y', $ts);
}

function is_overdue(array $loan): bool
{
    return $loan['status'] === 'disetujui' && strtotime($loan['due_date']) < strtotime(date('Y-m-d'));
}

function loan_badge(array $loan): array
{
    if (is_overdue($loan)) {
        return ['Terlambat', 'badge-err'];
    }
    switch ($loan['status']) {
        case 'menunggu': return ['Menunggu', 'badge-warn'];
        case 'disetujui': return ['Dipinjam', 'badge-info'];
        case 'dikembalikan': return ['Dikembalikan', 'badge-ok'];
        case 'ditolak': return ['Ditolak', 'badge-err'];
        default: return [ucfirst($loan['status']), 'badge-muted'];
    }
}
