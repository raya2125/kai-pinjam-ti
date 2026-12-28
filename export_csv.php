<?php
require_once __DIR__ . '/includes/auth.php';

$u = require_login();
$pdo = db();

$status = trim((string)($_GET['status'] ?? 'semua'));
$q = trim((string)($_GET['q'] ?? ''));

$where = [$u['role'] === 'admin' ? '1=1' : 'l.user_id = ?'];
$params = $u['role'] === 'admin' ? [] : [(int)$u['id']];

if ($status === 'menunggu') {
    $where[] = "l.status = 'menunggu'";
} elseif ($status === 'dipinjam') {
    $where[] = "l.status = 'disetujui' AND l.due_date >= CURDATE()";
} elseif ($status === 'terlambat') {
    $where[] = "l.status = 'disetujui' AND l.due_date < CURDATE()";
} elseif ($status === 'dikembalikan') {
    $where[] = "l.status = 'dikembalikan'";
} elseif ($status === 'ditolak') {
    $where[] = "l.status = 'ditolak'";
}

if ($q !== '') {
    $where[] = '(l.loan_code LIKE ? OR d.name LIKE ? OR d.code LIKE ? OR u.name LIKE ? OR l.purpose LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}

$sql = '
    SELECT l.loan_code, l.qty, l.borrow_date, l.due_date, l.return_date, l.purpose, l.status, l.admin_note,
           u.name AS borrower, u.nip, u.unit_kerja,
           d.name AS device_name, d.code AS device_code, d.category, d.brand_model
    FROM loans l
    JOIN users u ON u.id = l.user_id
    JOIN devices d ON d.id = l.device_id
    WHERE ' . implode(' AND ', $where) . '
    ORDER BY FIELD(l.status, "menunggu", "disetujui", "dikembalikan", "ditolak"), l.created_at DESC
';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

function csv_safe_cell($value): string
{
    $text = (string)($value ?? '');
    if ($text === '') {
        return '';
    }
    $trimmed = ltrim($text, " \t\r\n");
    if (
        in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)
        || ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true))
    ) {
        return "'" . $text;
    }
    return $text;
}

$filename = 'rekap-peminjaman-kai-divre3-' . date('Y-m-d') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate');

$out = fopen('php://output', 'w');
if ($out === false) {
    http_response_code(500);
    exit;
}

fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, [
    'Kode peminjaman',
    'Kode barang',
    'Nama perangkat',
    'Kategori',
    'Merek dan model',
    'Jumlah',
    'Nama peminjam',
    'NIP',
    'Unit kerja',
    'Tanggal pinjam',
    'Batas kembali',
    'Tanggal kembali',
    'Status',
    'Keterlambatan (hari)',
    'Keperluan dinas',
    'Catatan petugas TI',
], ',', '"', '');

foreach ($rows as $row) {
    [$statusLabel] = loan_badge($row);
    $ovDays = overdue_days($row);
    fputcsv($out, array_map('csv_safe_cell', [
        $row['loan_code'],
        $row['device_code'],
        $row['device_name'],
        $row['category'],
        $row['brand_model'],
        (int)$row['qty'],
        $row['borrower'],
        $row['nip'] ?? '',
        $row['unit_kerja'],
        $row['borrow_date'],
        $row['due_date'],
        $row['return_date'] ?? '',
        $statusLabel,
        $ovDays,
        $row['purpose'],
        $row['admin_note'] ?? '',
    ]), ',', '"', '');
}

fclose($out);
exit;
