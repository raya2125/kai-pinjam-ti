<?php
require_once __DIR__ . '/includes/auth.php';
$u = require_login();

$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('
    SELECT l.*, u.name AS borrower, u.nip, u.unit_kerja, d.name AS device_name, d.code AS device_code, d.brand_model
    FROM loans l
    JOIN users u ON u.id = l.user_id
    JOIN devices d ON d.id = l.device_id
    WHERE l.id = ? LIMIT 1
');
$st->execute([$id]);
$loan = $st->fetch();

if (!$loan || ($u['role'] !== 'admin' && (int)$loan['user_id'] !== (int)$u['id'])) {
    http_response_code(404);
    exit('Data peminjaman tidak ditemukan.');
}
[$lbl] = loan_badge($loan);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>Bukti Serah Terima <?= e($loan['loan_code']) ?></title>
  <style>
    body { font-family: 'Segoe UI', Arial, sans-serif; color: #111827; background: #f5f7fa; margin: 0; padding: 28px; }
    .sheet { max-width: 780px; margin: 0 auto; background: #fff; border: 1px solid #d1d5db; padding: 36px 40px; }
    .head { display: flex; justify-content: space-between; border-bottom: 2px solid #0f2b5b; padding-bottom: 12px; margin-bottom: 20px; }
    h1 { font-size: 18px; margin: 0 0 16px; color: #0f2b5b; }
    table { width: 100%; border-collapse: collapse; font-size: 13.5px; margin-bottom: 24px; }
    th, td { border: 1px solid #cbd5e1; padding: 9px 12px; text-align: left; }
    th { width: 200px; background: #f1f5f9; }
    .signs { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 40px; text-align: center; font-size: 13px; }
    .sign-line { margin-top: 64px; border-top: 1px solid #111827; padding-top: 6px; font-weight: 600; }
    .bar { max-width: 780px; margin: 0 auto 12px; display: flex; justify-content: flex-end; gap: 8px; }
    .btn { padding: 8px 14px; border-radius: 6px; border: 1px solid #0f2b5b; background: #0f2b5b; color: #fff; cursor: pointer; font-size: 13px; }
    .btn-s { background: #fff; color: #111827; border-color: #cbd5e1; }
    @media print { .bar { display: none; } body { background: #fff; padding: 0; } .sheet { border: none; padding: 0; } }
  </style>
</head>
<body>
  <div class="bar">
    <button class="btn btn-s" onclick="window.close()">Tutup</button>
    <button class="btn" onclick="window.print()">Cetak / Simpan PDF</button>
  </div>
  <div class="sheet">
    <div class="head">
      <div>
        <div style="font-size:17px;font-weight:700;color:#0f2b5b;">PT Kereta Api Indonesia (Persero) Divre III Palembang</div>
        <div style="font-size:12px;color:#4b5565;">Unit Sistem Informasi &mdash; Peminjaman Perangkat TI</div>
      </div>
      <div style="text-align:right;font-size:12px;">
        <div><strong><?= e($loan['loan_code']) ?></strong></div>
        <div>Dicetak: <?= e(fmt_date(date('Y-m-d'))) ?></div>
      </div>
    </div>

    <h1>Bukti Serah Terima Peminjaman Perangkat TI</h1>
    <table>
      <tr><th>Nama Peminjam</th><td><?= e($loan['borrower']) ?> (NIP: <?= e($loan['nip'] ?: '-') ?>)</td></tr>
      <tr><th>Unit Kerja</th><td><?= e($loan['unit_kerja']) ?></td></tr>
      <tr><th>Perangkat</th><td><?= e($loan['device_name']) ?> (<?= e($loan['device_code']) ?>)</td></tr>
      <tr><th>Merek / Model</th><td><?= e($loan['brand_model']) ?></td></tr>
      <tr><th>Jumlah</th><td><?= (int)$loan['qty'] ?> unit</td></tr>
      <tr><th>Tanggal Pinjam</th><td><?= e(fmt_date($loan['borrow_date'])) ?></td></tr>
      <tr><th>Batas Pengembalian</th><td><?= e(fmt_date($loan['due_date'])) ?></td></tr>
      <tr><th>Tanggal Kembali</th><td><?= e(fmt_date($loan['return_date'])) ?></td></tr>
      <tr><th>Status</th><td><strong><?= e($lbl) ?></strong></td></tr>
      <tr><th>Keperluan</th><td><?= e($loan['purpose']) ?></td></tr>
      <tr><th>Catatan Admin</th><td><?= e($loan['admin_note'] ?: '-') ?></td></tr>
    </table>

    <div class="signs">
      <div>
        <div>Peminjam,</div>
        <div class="sign-line"><?= e($loan['borrower']) ?></div>
      </div>
      <div>
        <div>Petugas Unit TI,</div>
        <div class="sign-line">Admin TI Divre III</div>
      </div>
    </div>
  </div>
</body>
</html>
