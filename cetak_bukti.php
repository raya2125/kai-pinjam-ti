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
  <title>Bukti serah terima <?= e($loan['loan_code']) ?> | PT KAI Divre III Palembang</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'IBM Plex Sans', 'Segoe UI', Arial, sans-serif; color: #111827; background: #f4f5f7; margin: 0; padding: 24px; font-size: 14px; }
    .mono { font-family: 'IBM Plex Mono', monospace; font-variant-numeric: tabular-nums; }
    .bar { max-width: 800px; margin: 0 auto 12px; display: flex; justify-content: flex-end; gap: 8px; }
    .btn { height: 36px; padding: 0 16px; border-radius: 8px; border: 1px solid #111827; background: #111827; color: #fff; cursor: pointer; font-family: inherit; font-size: 13px; font-weight: 500; }
    .btn-s { background: #fff; color: #111827; border-color: #d1d5db; }
    .sheet { max-width: 800px; margin: 0 auto; background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 36px 40px; position: relative; overflow: hidden; }
    .top-bar { position: absolute; top: 0; left: 0; right: 0; height: 4px; display: flex; }
    .top-bar-navy { flex: 3; background: #1e2b7b; }
    .top-bar-orange { flex: 1; background: #f0642b; }
    .head { display: flex; justify-content: space-between; align-items: center; gap: 16px; border-bottom: 1px solid #111827; padding-bottom: 16px; margin-bottom: 24px; }
    .brand { display: flex; align-items: center; gap: 16px; }
    .org-name { font-size: 16px; font-weight: 600; color: #111827; }
    .org-sub { font-size: 12px; color: #4b5563; margin-top: 2px; }
    .doc-meta { text-align: right; font-size: 12px; color: #4b5563; }
    .doc-code { font-size: 13px; font-weight: 500; color: #111827; }
    h1 { font-size: 18px; font-weight: 500; margin: 0 0 16px; color: #111827; }
    table { width: 100%; border-collapse: collapse; font-size: 13px; margin-bottom: 28px; }
    th, td { border: 1px solid #d1d5db; padding: 10px 12px; text-align: left; }
    th { width: 200px; background: #f9fafb; font-weight: 500; color: #374151; }
    .signs { display: grid; grid-template-columns: 1fr 1fr; gap: 48px; margin-top: 40px; text-align: center; font-size: 13px; }
    .sign-line { margin-top: 64px; border-top: 1px solid #111827; padding-top: 8px; font-weight: 500; }
    @media print { .bar { display: none; } body { background: #fff; padding: 0; } .sheet { border: none; border-radius: 0; padding: 16px 0 0; } }
  </style>
</head>
<body>
  <div class="bar">
    <button class="btn btn-s" onclick="window.close()">Tutup</button>
    <button class="btn" onclick="window.print()">Cetak atau simpan PDF</button>
  </div>
  <div class="sheet">
    <div class="top-bar"><span class="top-bar-navy"></span><span class="top-bar-orange"></span></div>
    <div class="head">
      <div class="brand">
        <?= kai_logo_svg(26, 'light') ?>
        <div>
          <div class="org-name">PT Kereta Api Indonesia (Persero) Divre III Palembang</div>
          <div class="org-sub">Unit Sistem Informasi, Aplikasi Peminjaman Perangkat TI</div>
        </div>
      </div>
      <div class="doc-meta">
        <div class="doc-code mono"><?= e($loan['loan_code']) ?></div>
        <div class="mono">Dicetak <?= e(fmt_date(date('Y-m-d'))) ?></div>
      </div>
    </div>

    <h1>Berita acara serah terima peminjaman perangkat TI</h1>
    <table>
      <tr><th>Nama peminjam</th><td><?= e($loan['borrower']) ?> (NIP <?= e($loan['nip'] ?: '-') ?>)</td></tr>
      <tr><th>Unit kerja</th><td><?= e($loan['unit_kerja']) ?></td></tr>
      <tr><th>Perangkat</th><td><?= e($loan['device_name']) ?> (<span class="mono"><?= e($loan['device_code']) ?></span>)</td></tr>
      <tr><th>Merek dan model</th><td><?= e($loan['brand_model']) ?></td></tr>
      <tr><th>Lokasi asal unit</th><td><?= e($loan['location']) ?></td></tr>
      <tr><th>Jumlah</th><td class="mono"><?= (int)$loan['qty'] ?> unit</td></tr>
      <tr><th>Tanggal pinjam</th><td class="mono"><?= e(fmt_date($loan['borrow_date'])) ?></td></tr>
      <tr><th>Batas pengembalian</th><td class="mono"><?= e(fmt_date($loan['due_date'])) ?></td></tr>
      <tr><th>Tanggal kembali</th><td class="mono"><?= e(fmt_date($loan['return_date'])) ?></td></tr>
      <tr><th>Status</th><td><?= e($lbl) ?></td></tr>
      <tr><th>Keperluan dinas</th><td><?= e($loan['purpose']) ?></td></tr>
      <tr><th>Catatan petugas TI</th><td><?= e($loan['admin_note'] ?: '-') ?></td></tr>
    </table>

    <div class="signs">
      <div>
        <div>Pihak peminjam,</div>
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
