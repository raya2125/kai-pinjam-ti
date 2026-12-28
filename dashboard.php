<?php
require_once __DIR__ . '/includes/layout.php';
$u = require_login();
$pdo = db();

$devStats = $pdo->query('SELECT COUNT(*) AS jenis, COALESCE(SUM(total_stock),0) AS total, COALESCE(SUM(available_stock),0) AS tersedia FROM devices')->fetch();
$totalUnit = (int)$devStats['total'];
$tersediaUnit = (int)$devStats['tersedia'];
$availPct = $totalUnit > 0 ? round(($tersediaUnit / $totalUnit) * 100) : 0;

$catStats = $pdo->query('
    SELECT category, SUM(total_stock) AS total_s, SUM(available_stock) AS avail_s
    FROM devices
    GROUP BY category
    ORDER BY total_s DESC, category ASC
')->fetchAll();

if ($u['role'] === 'admin') {
    $loanStats = $pdo->query("
        SELECT
            COUNT(*) AS semua,
            SUM(status = 'menunggu') AS menunggu,
            SUM(status = 'disetujui' AND due_date >= CURDATE()) AS dipinjam_aktif,
            SUM(status = 'disetujui') AS dipinjam,
            SUM(status = 'disetujui' AND due_date < CURDATE()) AS terlambat,
            SUM(status = 'dikembalikan') AS dikembalikan
        FROM loans
    ")->fetch();
    $recent = $pdo->query('
        SELECT l.*, u.name AS borrower, u.unit_kerja, d.name AS device_name, d.code AS device_code, d.category
        FROM loans l
        JOIN users u ON u.id = l.user_id
        JOIN devices d ON d.id = l.device_id
        ORDER BY l.created_at DESC
        LIMIT 6
    ')->fetchAll();
} else {
    $st = $pdo->prepare("
        SELECT
            COUNT(*) AS semua,
            SUM(status = 'menunggu') AS menunggu,
            SUM(status = 'disetujui' AND due_date >= CURDATE()) AS dipinjam_aktif,
            SUM(status = 'disetujui') AS dipinjam,
            SUM(status = 'disetujui' AND due_date < CURDATE()) AS terlambat,
            SUM(status = 'dikembalikan') AS dikembalikan
        FROM loans WHERE user_id = ?
    ");
    $st->execute([$u['id']]);
    $loanStats = $st->fetch();

    $r = $pdo->prepare('
        SELECT l.*, u.name AS borrower, u.unit_kerja, d.name AS device_name, d.code AS device_code, d.category
        FROM loans l
        JOIN users u ON u.id = l.user_id
        JOIN devices d ON d.id = l.device_id
        WHERE l.user_id = ?
        ORDER BY l.created_at DESC
        LIMIT 6
    ');
    $r->execute([$u['id']]);
    $recent = $r->fetchAll();
}

$lSemua = max(0, (int)($loanStats['semua'] ?? 0));
$lMenunggu = (int)($loanStats['menunggu'] ?? 0);
$lDipinjam = (int)($loanStats['dipinjam'] ?? 0);
$lDipinjamAktif = (int)($loanStats['dipinjam_aktif'] ?? 0);
$lTerlambat = (int)($loanStats['terlambat'] ?? 0);
$lKembali = (int)($loanStats['dikembalikan'] ?? 0);

$blnFull = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$periodLabel = $blnFull[(int)date('n')] . ' ' . date('Y');

$pctAktif = $lSemua > 0 ? round(($lDipinjamAktif / $lSemua) * 100, 1) : 0;
$pctMenunggu = $lSemua > 0 ? round(($lMenunggu / $lSemua) * 100, 1) : 0;
$pctKembali = $lSemua > 0 ? round(($lKembali / $lSemua) * 100, 1) : 0;
$pctTelat = $lSemua > 0 ? round(($lTerlambat / $lSemua) * 100, 1) : 0;

render_head('Ikhtisar', 'dashboard');
render_page_head(
    'Ikhtisar peminjaman',
    'Ringkasan stok perangkat TI dan peminjaman berjalan di wilayah Divre III Palembang',
    $periodLabel,
    '<a href="katalog.php" class="btn-secondary">Lihat katalog</a>' .
    '<a href="ajukan.php" class="btn-primary">' . ui_icon('plus', 'ico') . '<span>Ajukan pinjam</span></a>'
);
?>

<section class="kpi-grid" aria-label="Ringkasan angka">
  <div class="kpi-card">
    <div class="kpi-label">Total perangkat</div>
    <div class="kpi-val"><?= $totalUnit ?></div>
    <div class="kpi-note"><?= (int)$devStats['jenis'] ?> jenis tercatat di katalog</div>
  </div>

  <div class="kpi-card">
    <div class="kpi-label">Unit tersedia</div>
    <div class="kpi-val"><?= $tersediaUnit ?></div>
    <div class="kpi-note is-ok"><?= $availPct ?>% siap dipinjam unit kerja</div>
  </div>

  <div class="kpi-card">
    <div class="kpi-label">Sedang dipinjam</div>
    <div class="kpi-val is-accent"><?= $lDipinjam ?></div>
    <div class="kpi-note"><?= $lMenunggu ?> pengajuan menunggu persetujuan</div>
  </div>

  <div class="kpi-card">
    <div class="kpi-label">Terlambat kembali</div>
    <div class="kpi-val <?= $lTerlambat > 0 ? 'is-err' : '' ?>"><?= $lTerlambat ?></div>
    <div class="kpi-note <?= $lTerlambat > 0 ? 'is-err' : 'is-ok' ?>">
      <?= $lTerlambat > 0 ? 'Melewati batas tanggal pengembalian' : 'Semua pengembalian tepat waktu' ?>
    </div>
  </div>
</section>

<div class="dash-split">
  <section class="card">
    <div class="card-head">
      <div>
        <h2 class="card-title">Stok per kategori</h2>
        <p class="card-sub">Perbandingan unit tersedia dan sedang dipinjam di tiap kelompok perangkat</p>
      </div>
      <div class="chart-legend" aria-label="Keterangan warna">
        <span class="legend-item"><span class="swatch swatch-avail"></span>Tersedia</span>
        <span class="legend-item"><span class="swatch swatch-loan"></span>Dipinjam</span>
      </div>
    </div>

    <div class="stock-list">
      <?php foreach ($catStats as $cs):
          $tot = max(1, (int)$cs['total_s']);
          $avail = (int)$cs['avail_s'];
          $loaned = max(0, $tot - $avail);
          $pAvail = round(($avail / $tot) * 100);
          $pLoan = 100 - $pAvail;
      ?>
        <div class="stock-row">
          <div class="stock-row-head">
            <span class="stock-cat"><?= e($cs['category']) ?></span>
            <span class="stock-nums mono">
              <strong><?= $avail ?></strong> / <?= $tot ?> tersedia<?php if ($loaned > 0): ?><span class="stock-loan-tag"><?= $loaned ?> dipinjam</span><?php endif; ?>
            </span>
          </div>
          <div class="bar-track" role="img" aria-label="<?= e($cs['category']) ?>: <?= $avail ?> dari <?= $tot ?> unit tersedia">
            <div class="bar-avail" style="width:<?= $pAvail ?>%;"></div>
            <?php if ($pLoan > 0): ?>
              <div class="bar-loan" style="width:<?= $pLoan ?>%;"></div>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="card">
    <div class="card-head">
      <div>
        <h2 class="card-title">Status transaksi</h2>
        <p class="card-sub">Sebaran kondisi peminjaman</p>
      </div>
      <a href="peminjaman.php" class="btn-secondary btn-sm">Kelola</a>
    </div>

    <div class="status-summary-num mono"><?= $lSemua ?></div>
    <div class="status-summary-cap">Total transaksi tercatat</div>

    <div class="ratio-strip" aria-hidden="true">
      <?php if ($pctAktif > 0): ?><span class="ratio-seg" style="width:<?= $pctAktif ?>%;background:var(--info);"></span><?php endif; ?>
      <?php if ($pctMenunggu > 0): ?><span class="ratio-seg" style="width:<?= $pctMenunggu ?>%;background:var(--warn);"></span><?php endif; ?>
      <?php if ($pctKembali > 0): ?><span class="ratio-seg" style="width:<?= $pctKembali ?>%;background:var(--ok);"></span><?php endif; ?>
      <?php if ($pctTelat > 0): ?><span class="ratio-seg" style="width:<?= $pctTelat ?>%;background:var(--err);"></span><?php endif; ?>
    </div>

    <div class="status-list">
      <div class="status-row">
        <span class="status-left"><span class="status-dot" style="background:var(--info);"></span>Dipinjam</span>
        <span class="status-count mono"><?= $lDipinjamAktif ?></span>
      </div>
      <div class="status-row">
        <span class="status-left"><span class="status-dot" style="background:var(--warn);"></span>Menunggu</span>
        <span class="status-count mono"><?= $lMenunggu ?></span>
      </div>
      <div class="status-row">
        <span class="status-left"><span class="status-dot" style="background:var(--ok);"></span>Dikembalikan</span>
        <span class="status-count mono"><?= $lKembali ?></span>
      </div>
      <div class="status-row">
        <span class="status-left"><span class="status-dot" style="background:var(--err);"></span>Terlambat</span>
        <span class="status-count mono"><?= $lTerlambat ?></span>
      </div>
    </div>
  </section>
</div>

<section class="card">
  <div class="card-head">
    <div>
      <h2 class="card-title">Peminjaman terbaru</h2>
      <p class="card-sub">Daftar transaksi terakhir beserta batas pengembalian dan bukti serah terima</p>
    </div>
    <a href="peminjaman.php" class="btn-secondary btn-sm">Lihat semua</a>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Kode</th>
          <th>Perangkat</th>
          <?php if ($u['role'] === 'admin'): ?><th>Peminjam</th><?php endif; ?>
          <th class="num-col">Jumlah</th>
          <th>Pinjam</th>
          <th>Batas kembali</th>
          <th>Status</th>
          <th>Bukti</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$recent): ?>
          <tr><td colspan="8" class="empty-state">Belum ada peminjaman tercatat.</td></tr>
        <?php else: ?>
          <?php foreach ($recent as $row): [$lbl, $cls] = loan_badge($row); $ov = is_overdue($row); ?>
            <tr class="<?= $ov ? 'row-overdue' : '' ?>">
              <td class="mono nowrap"><?= e($row['loan_code']) ?></td>
              <td>
                <div class="cell-main"><?= e($row['device_name']) ?></div>
                <div class="cell-sub mono"><?= e($row['device_code']) ?> · <?= e($row['category']) ?></div>
              </td>
              <?php if ($u['role'] === 'admin'): ?>
                <td>
                  <div class="cell-main nowrap"><?= e($row['borrower']) ?></div>
                  <div class="cell-sub"><?= e($row['unit_kerja']) ?></div>
                </td>
              <?php endif; ?>
              <td class="mono num-col"><?= (int)$row['qty'] ?></td>
              <td class="mono nowrap"><?= e(fmt_date($row['borrow_date'])) ?></td>
              <td class="mono nowrap" style="<?= $ov ? 'color:#f38b8e;' : '' ?>"><?= e(fmt_date($row['due_date'])) ?></td>
              <td><span class="badge <?= $cls ?>"><span class="badge-dot"></span><?= e($lbl) ?></span></td>
              <td>
                <a href="cetak_bukti.php?id=<?= (int)$row['id'] ?>" target="_blank" class="btn-secondary btn-sm">
                  <?= ui_icon('pdf', 'ico') ?><span>PDF</span>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php render_foot();
