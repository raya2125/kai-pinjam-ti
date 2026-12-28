<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/icons.php';
$u = require_login();

$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('
    SELECT l.*, u.name AS borrower, u.nip, u.unit_kerja, d.name AS device_name, d.code AS device_code, d.brand_model, d.location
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
  <title>Bukti Serah Terima <?= e($loan['loan_code']) ?> - PT KAI Divre III Palembang</title>
  <style>
    body { font-family: 'Segoe UI', Arial, sans-serif; color: #0f172a; background: #f3f6fb; margin: 0; padding: 28px; }
    .sheet { max-width: 800px; margin: 0 auto; background: #fff; border: 1px solid #d7dfec; border-radius: 12px; padding: 36px 42px; position: relative; overflow: hidden; }
    .top-stripe { position: absolute; top: 0; left: 0; right: 0; height: 5px; background: linear-gradient(90deg, #0c2254 0%, #1d63dc 60%, #f15a22 100%); }
    .head { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #0c2254; padding-bottom: 14px; margin-bottom: 22px; }
    .brand { display: flex; align-items: center; gap: 14px; }
    h1 { font-size: 18px; margin: 0 0 18px; color: #0c2254; }
    table { width: 100%; border-collapse: collapse; font-size: 13.5px; margin-bottom: 26px; }
    th, td { border: 1px solid #cbd5e1; padding: 10px 12px; text-align: left; }
    th { width: 210px; background: #f8fafc; color: #334155; }
    .signs { display: grid; grid-template-columns: 1fr 1fr; gap: 48px; margin-top: 40px; text-align: center; font-size: 13px; }
    .sign-line { margin-top: 66px; border-top: 1px solid #0f172a; padding-top: 6px; font-weight: 700; }
    .bar { max-width: 800px; margin: 0 auto 12px; display: flex; justify-content: flex-end; gap: 8px; }
    .btn { padding: 9px 16px; border-radius: 8px; border: 1px solid #0c2254; background: #0c2254; color: #fff; cursor: pointer; font-size: 13px; font-weight: 600; }
    .btn-s { background: #fff; color: #0f172a; border-color: #cbd5e1; }
    @media print { .bar { display: none; } body { background: #fff; padding: 0; } .sheet { border: none; border-radius: 0; padding: 18px 0 0; } }
  </style>
</head>
<body>
  <div class="bar">
    <button class="btn btn-s" onclick="window.close()">Tutup</button>
    <button class="btn" onclick="window.print()">Cetak / Simpan PDF</button>
  </div>
  <div class="sheet">
    <div class="top-stripe"></div>
    <div class="head">
      <div class="brand">
        <?= kai_logo_svg(28) ?>
        <div>
          <div style="font-size:17px;font-weight:800;color:#0c2254;">PT Kereta Api Indonesia (Persero) Divre III Palembang</div>
          <div style="font-size:12px;color:#475569;">Unit Sistem Informasi &mdash; Aplikasi Peminjaman Perangkat TI</div>
        </div>
      </div>
      <div style="text-align:right;font-size:12px;">
        <div style="font-size:13px;"><strong><?= e($loan['loan_code']) ?></strong></div>
        <div>Dicetak: <?= e(fmt_date(date('Y-m-d'))) ?></div>
      </div>
    </div>

    <h1>Berita Acara &amp; Bukti Serah Terima Peminjaman Perangkat TI</h1>
    <table>
      <tr><th>Nama Peminjam</th><td><?= e($loan['borrower']) ?> (NIP: <?= e($loan['nip'] ?: '-') ?>)</td></tr>
      <tr><th>Unit Kerja</th><td><?= e($loan['unit_kerja']) ?></td></tr>
      <tr><th>Nama &amp; Kode Perangkat</th><td><strong><?= e($loan['device_name']) ?></strong> (<?= e($loan['device_code']) ?>)</td></tr>
      <tr><th>Merek / Model</th><td><?= e($loan['brand_model']) ?></td></tr>
      <tr><th>Lokasi Asal Unit</th><td><?= e($loan['location']) ?></td></tr>
      <tr><th>Jumlah</th><td><?= (int)$loan['qty'] ?> unit</td></tr>
      <tr><th>Tanggal Pinjam</th><td><?= e(fmt_date($loan['borrow_date'])) ?></td></tr>
      <tr><th>Batas Pengembalian</th><td><?= e(fmt_date($loan['due_date'])) ?></td></tr>
      <tr><th>Tanggal Kembali</th><td><?= e(fmt_date($loan['return_date'])) ?></td></tr>
      <tr><th>Status</th><td><strong><?= e($lbl) ?></strong></td></tr>
      <tr><th>Keperluan Dinas</th><td><?= e($loan['purpose']) ?></td></tr>
      <tr><th>Catatan Petugas TI</th><td><?= e($loan['admin_note'] ?: '-') ?></td></tr>
    </table>

    <div class="signs">
      <div>
        <div>Pihak Peminjam,</div>
        <div class="sign-line"><?= e($loan['borrower']) ?></div>
      </div>
      <div>
        <div>Petugas Unit Sistem Informasi,</div>
        <div class="sign-line">Admin TI Divre III Palembang</div>
      </div>
    </div>
  </div>
</body>
</html>
