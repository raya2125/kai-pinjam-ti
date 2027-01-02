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
$ov = is_overdue($loan);
$ovDays = overdue_days($loan);
$isReturned = (($loan['status'] ?? '') === 'dikembalikan');
$returnStatusText = $isReturned ? 'Sudah dikembalikan' : 'Belum dikembalikan';
$statusText = ($ov && $ovDays > 0) ? "{$lbl} ({$ovDays} hari)" : $lbl;
$verifyHash = strtoupper(substr(hash('sha256', $loan['loan_code'] . '|KAI-DIVRE3-TI'), 0, 8));

function render_code39_svg(string $value): string
{
    $map = [
        '0' => 'nnnwwnwnn', '1' => 'wnnwnnnnw', '2' => 'nnwwnnnnw', '3' => 'wnwwnnnnn',
        '4' => 'nnnwwnnnw', '5' => 'wnnwwnnnn', '6' => 'nnwwwnnnn', '7' => 'nnnwnnwnw',
        '8' => 'wnnwnnwnn', '9' => 'nnwwnnwnn', 'A' => 'wnnnnwnnw', 'B' => 'nnwnnwnnw',
        'C' => 'wnwnnwnnn', 'D' => 'nnnnwwnnw', 'E' => 'wnnnwwnnn', 'F' => 'nnwnwwnnn',
        'G' => 'nnnnnwwnw', 'H' => 'wnnnnwwnn', 'I' => 'nnwnnwwnn', 'J' => 'nnnnwwwnn',
        'K' => 'wnnnnnnww', 'L' => 'nnwnnnnww', 'M' => 'wnwnnnnwn', 'N' => 'nnnnwnnww',
        'O' => 'wnnnwnnwn', 'P' => 'nnwnwnnwn', 'Q' => 'nnnnnnwww', 'R' => 'wnnnnnwwn',
        'S' => 'nnwnnnwwn', 'T' => 'nnnnwnwwn', 'U' => 'wwnnnnnnw', 'V' => 'nwwnnnnnw',
        'W' => 'wwwnnnnnn', 'X' => 'nwnnwnnnw', 'Y' => 'wwnnwnnnn', 'Z' => 'nwwnwnnnn',
        '-' => 'nwnnnnwnw', '.' => 'wwnnnnwnn', ' ' => 'nwwnnnwnn', '*' => 'nwnnwnwnn',
    ];
    $clean = preg_replace('/[^0-9A-Z\-\. ]/', '', strtoupper($value)) ?: 'KAI';
    $encoded = '*' . $clean . '*';
    $narrow = 1;
    $wide = 3;
    $x = 8;
    $rects = [];
    $len = strlen($encoded);

    for ($i = 0; $i < $len; $i++) {
        $ch = $encoded[$i];
        $pat = $map[$ch] ?? $map['-'];
        for ($j = 0; $j < 9; $j++) {
            $w = $pat[$j] === 'w' ? $wide : $narrow;
            if ($j % 2 === 0) {
                $rects[] = '<rect x="' . $x . '" y="0" width="' . $w . '" height="36" fill="#111827"/>';
            }
            $x += $w;
        }
        $x += $narrow;
    }

    $totalW = $x + 7;
    $label = e($value);
    return '<svg class="barcode-svg" viewBox="0 0 ' . $totalW . ' 36" preserveAspectRatio="none" role="img" aria-label="Kode verifikasi ' . $label . '" xmlns="http://www.w3.org/2000/svg">'
        . implode('', $rects)
        . '</svg>';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Bukti serah terima <?= e($loan['loan_code']) ?> | PT KAI Divre III Palembang</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">
  <style>
    @page { size: A4 portrait; margin: 14mm; }
    * { box-sizing: border-box; }
    body {
      font-family: 'IBM Plex Sans', 'Segoe UI', Arial, sans-serif;
      color: #111827;
      background: #f4f5f7;
      margin: 0;
      padding: 24px;
      font-size: 14px;
      line-height: 1.45;
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }
    .mono { font-family: 'IBM Plex Mono', monospace; font-variant-numeric: tabular-nums; }
    .bar { max-width: 800px; margin: 0 auto 12px; display: flex; justify-content: flex-end; gap: 8px; }
    .btn {
      height: 36px;
      padding: 0 16px;
      border-radius: 8px;
      border: 1px solid #111827;
      background: #111827;
      color: #fff;
      cursor: pointer;
      font-family: inherit;
      font-size: 13px;
      font-weight: 500;
    }
    .btn-s { background: #fff; color: #111827; border-color: #d1d5db; }
    .sheet {
      max-width: 800px;
      margin: 0 auto;
      background: #fff;
      border: 1px solid #e5e7eb;
      border-radius: 12px;
      padding: 32px 36px;
      position: relative;
      overflow: hidden;
    }
    .top-bar { position: absolute; top: 0; left: 0; right: 0; height: 4px; display: flex; }
    .top-bar-navy { flex: 3; background: #1e2b7b; }
    .top-bar-orange { flex: 1; background: #f0642b; }
    .head {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 16px;
      border-bottom: 1px solid #111827;
      padding-bottom: 16px;
      margin-bottom: 20px;
    }
    .brand { display: flex; align-items: center; gap: 16px; }
    .org-name { font-size: 16px; font-weight: 600; color: #111827; }
    .org-sub { font-size: 12px; color: #4b5563; margin-top: 2px; }
    .doc-meta { text-align: right; font-size: 12px; color: #4b5563; }
    .doc-code { font-size: 13px; font-weight: 500; color: #111827; }
    h1 { font-size: 18px; font-weight: 500; margin: 0 0 16px; color: #111827; }
    table { width: 100%; border-collapse: collapse; font-size: 13px; margin-bottom: 20px; }
    th, td { border: 1px solid #d1d5db; padding: 8px 12px; text-align: left; vertical-align: top; }
    th { width: 200px; background: #f9fafb; font-weight: 500; color: #374151; }
    .handover-grid {
      display: grid;
      grid-template-columns: 1fr 248px;
      gap: 16px;
      margin-bottom: 28px;
    }
    .panel {
      border: 1px solid #d1d5db;
      border-radius: 8px;
      padding: 12px 16px;
      background: #f9fafb;
    }
    .panel-title {
      font-size: 12px;
      font-weight: 500;
      color: #374151;
      margin: 0 0 10px;
    }
    .check-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 8px 16px;
      font-size: 13px;
      color: #111827;
    }
    .check-item {
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .chk-box {
      width: 14px;
      height: 14px;
      border: 1.5px solid #111827;
      border-radius: 2px;
      background: #fff;
      flex-shrink: 0;
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }
    .chk-box.is-checked {
      background: #15803d;
      border-color: #15803d;
      color: #fff;
    }
    .verify-panel {
      display: flex;
      flex-direction: column;
      justify-content: space-between;
    }
    .barcode-svg {
      width: 100%;
      height: 38px;
      display: block;
      background: #fff;
      border: 1px solid #e5e7eb;
      border-radius: 4px;
      padding: 4px 6px;
    }
    .verify-code {
      margin-top: 6px;
      font-size: 11px;
      color: #374151;
      text-align: center;
      letter-spacing: 0.04em;
    }
    .signs {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 48px;
      margin-top: 28px;
      text-align: center;
      font-size: 13px;
    }
    .sign-line { margin-top: 56px; border-top: 1px solid #111827; padding-top: 8px; font-weight: 500; }
    .sign-sub { margin-top: 2px; font-size: 12px; color: #4b5563; }
    @media (max-width: 640px) {
      body { padding: 12px; }
      .sheet { padding: 24px 20px; }
      .head { flex-direction: column; align-items: flex-start; }
      .doc-meta { text-align: left; }
      .handover-grid { grid-template-columns: 1fr; }
      th { width: 140px; }
    }
    @media print {
      .bar { display: none; }
      body { background: #fff; padding: 0; }
      .sheet { border: none; border-radius: 0; padding: 16px 0 0; }
      .handover-grid { grid-template-columns: 1fr 248px; }
    }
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
      <tr><th>Status</th><td><?= e($statusText) ?> (<?= e($returnStatusText) ?>)</td></tr>
      <tr><th>Keperluan dinas</th><td><?= e($loan['purpose']) ?></td></tr>
      <tr><th>Catatan petugas TI</th><td><?= e($loan['admin_note'] ?: '-') ?></td></tr>
    </table>

    <div class="handover-grid">
      <?php
        $chkCls = $isReturned ? 'chk-box is-checked' : 'chk-box';
        $chkSvg = $isReturned ? '<svg width="10" height="10" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 6.2 4.9 8.6 9.5 3.6"/></svg>' : '';
      ?>
      <div class="panel">
        <div class="panel-title">Daftar periksa serah terima<?= $isReturned ? ' (Sudah dikembalikan)' : '' ?></div>
        <div class="check-grid">
          <div class="check-item"><span class="<?= $chkCls ?>" aria-hidden="true"><?= $chkSvg ?></span><span>Unit utama</span></div>
          <div class="check-item"><span class="<?= $chkCls ?>" aria-hidden="true"><?= $chkSvg ?></span><span>Charger / adaptor</span></div>
          <div class="check-item"><span class="<?= $chkCls ?>" aria-hidden="true"><?= $chkSvg ?></span><span>Kabel &amp; tas</span></div>
          <div class="check-item"><span class="<?= $chkCls ?>" aria-hidden="true"><?= $chkSvg ?></span><span>Kondisi fisik baik</span></div>
        </div>
      </div>

      <div class="panel verify-panel">
        <div class="panel-title">Kode verifikasi</div>
        <?= render_code39_svg($loan['loan_code']) ?>
        <div class="verify-code mono"><?= e($loan['loan_code']) ?> · <?= e($verifyHash) ?></div>
      </div>
    </div>

    <div class="signs">
      <div>
        <div>Pihak peminjam,</div>
        <div class="sign-line"><?= e($loan['borrower']) ?></div>
        <div class="sign-sub mono">NIP <?= e($loan['nip'] ?: '-') ?></div>
      </div>
      <div>
        <div>Petugas Unit Sistem Informasi,</div>
        <div class="sign-line">Admin TI Divre III Palembang</div>
        <div class="sign-sub">Unit Sistem Informasi</div>
      </div>
    </div>
  </div>
</body>
</html>
