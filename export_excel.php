<?php
require_once __DIR__ . '/includes/auth.php';
$u = require_login();
$pdo = db();

$tab = trim((string)($_GET['status'] ?? 'semua'));
$q = trim((string)($_GET['q'] ?? ''));

$baseWhere = $u['role'] === 'admin' ? '1=1' : 'l.user_id = ?';
$baseParams = $u['role'] === 'admin' ? [] : [$u['id']];

$where = [$baseWhere];
$params = $baseParams;

if ($tab === 'menunggu') {
    $where[] = "l.status = 'menunggu'";
} elseif ($tab === 'dipinjam') {
    $where[] = "l.status = 'disetujui' AND l.due_date >= CURDATE()";
} elseif ($tab === 'terlambat') {
    $where[] = "l.status = 'disetujui' AND l.due_date < CURDATE()";
} elseif ($tab === 'dikembalikan') {
    $where[] = "l.status = 'dikembalikan'";
} elseif ($tab === 'ditolak') {
    $where[] = "l.status = 'ditolak'";
}

if ($q !== '') {
    $where[] = '(l.loan_code LIKE ? OR d.name LIKE ? OR d.code LIKE ? OR u.name LIKE ? OR l.purpose LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}

$sql = '
    SELECT l.*, u.name AS borrower, u.unit_kerja, d.name AS device_name, d.code AS device_code
    FROM loans l
    JOIN users u ON u.id = l.user_id
    JOIN devices d ON d.id = l.device_id
    WHERE ' . implode(' AND ', $where) . '
    ORDER BY l.created_at DESC
';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

function excel_safe(string $v): string
{
    $trimmed = ltrim($v);
    if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true)) {
        $v = "'" . $v;
    }
    return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
}

$filename = 'rekap-peminjaman-kai-divre3-' . date('Y-m-d') . '.xls';
header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: max-age=0');

echo "\xEF\xBB\xBF";
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <style>
    body { font-family: Arial, sans-serif; font-size: 12px; }
    h2 { margin: 0 0 4px; color: #0c2254; }
    p { margin: 0 0 12px; color: #475569; }
    table { border-collapse: collapse; width: 100%; }
    th { background: #0c2254; color: #ffffff; border: 1px solid #0c2254; padding: 8px; text-align: left; }
    td { border: 1px solid #cbd5e1; padding: 6px 8px; vertical-align: top; }
    .ok { color: #15803d; font-weight: bold; }
    .pending { color: #b91c1c; font-weight: bold; }
  </style>
</head>
<body>
  <h2>Rekap Peminjaman Perangkat TI - PT KAI Divre III Palembang</h2>
  <p>Diekspor pada <?= excel_safe(fmt_date(date('Y-m-d')) . ' ' . date('H:i') . ' WIB') ?></p>
  <table>
    <thead>
      <tr>
        <th>No</th>
        <th>Nama Peminjam</th>
        <th>Alat yang Dipinjam</th>
        <th>Waktu Peminjaman</th>
        <th>Kapan Akan Dikembalikan</th>
        <th>Status Pengembalian</th>
        <th>Tanggal Dikembalikan</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="7">Belum ada data peminjaman.</td></tr>
      <?php else: ?>
        <?php foreach ($rows as $idx => $r):
            $returned = ($r['status'] === 'dikembalikan');
            $waktuPinjam = fmt_date($r['borrow_date']);
            if (!empty($r['created_at'])) {
                $ts = strtotime((string)$r['created_at']);
                if ($ts) {
                    $waktuPinjam .= ' ' . date('H:i', $ts) . ' WIB';
                }
            }
            $statusLabel = $returned ? 'Sudah Dikembalikan' : 'Belum Dikembalikan';
            $statusCls = $returned ? 'ok' : 'pending';
        ?>
          <tr>
            <td><?= $idx + 1 ?></td>
            <td><?= excel_safe((string)$r['borrower']) ?> (<?= excel_safe((string)$r['unit_kerja']) ?>)</td>
            <td><?= excel_safe((string)$r['device_name'] . ' [' . $r['device_code'] . '] - ' . (int)$r['qty'] . ' unit') ?></td>
            <td><?= excel_safe($waktuPinjam) ?></td>
            <td><?= excel_safe(fmt_date($r['due_date'])) ?></td>
            <td class="<?= $statusCls ?>"><?= excel_safe($statusLabel) ?></td>
            <td><?= excel_safe($returned ? fmt_date($r['return_date']) : '-') ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</body>
</html>
