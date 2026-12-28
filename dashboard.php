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
$lDipinjamAktif = (int)($loanStats['dipinjam_aktif'] ?? 0);
$lTerlambat = (int)($loanStats['terlambat'] ?? 0);
$lKembali = (int)($loanStats['dikembalikan'] ?? 0);

$rad = 52;
$circ = 2 * M_PI * $rad;
$segAktif = $lSemua > 0 ? ($lDipinjamAktif / $lSemua) * $circ : 0;
$segMenunggu = $lSemua > 0 ? ($lMenunggu / $lSemua) * $circ : 0;
$segKembali = $lSemua > 0 ? ($lKembali / $lSemua) * $circ : 0;
$segTelat = $lSemua > 0 ? ($lTerlambat / $lSemua) * $circ : 0;

render_head('Dashboard', 'dashboard');
render_hero(
    'PT KAI Divre III Palembang',
    'Halo, ' . $u['name'],
    'Pantau stok perangkat TI yang tersedia, status peminjaman berjalan, dan cetak bukti serah terima resmi.',
    '<a href="katalog.php" class="hero-glass-btn">' . ui_icon('grid', 'ico-sm') . '<span>Lihat Katalog</span></a>' .
    '<a href="ajukan.php" class="btn-cta">' . ui_icon('plus', 'ico-sm') . '<span>Ajukan Pinjam</span></a>'
);
?>

<div class="kpi-grid">
  <div class="kpi-card">
    <div>
      <div class="kpi-label">Total Unit Perangkat</div>
      <div class="kpi-val"><?= $totalUnit ?></div>
      <div class="kpi-foot"><?= (int)$devStats['jenis'] ?> kategori aset siap pinjam</div>
    </div>
    <span class="tone-tile tone-navy"><?= ui_icon('box', 'ico-lg') ?></span>
  </div>

  <div class="kpi-card">
    <div>
      <div class="kpi-label">Unit Tersedia</div>
      <div class="kpi-val" style="color:var(--ok);">
        <span><?= $tersediaUnit ?></span>
        <span class="kpi-pct"><?= $availPct ?>%</span>
      </div>
      <div class="kpi-foot">Siap diserahkan ke unit kerja</div>
    </div>
    <span class="tone-tile tone-green"><?= ui_icon('check-circle', 'ico-lg') ?></span>
  </div>

  <div class="kpi-card">
    <div>
      <div class="kpi-label">Sedang Dipinjam</div>
      <div class="kpi-val" style="color:var(--info);"><?= (int)($loanStats['dipinjam'] ?? 0) ?></div>
      <div class="kpi-foot"><?= $lMenunggu ?> pengajuan menunggu persetujuan</div>
    </div>
    <span class="tone-tile tone-blue"><?= ui_icon('clock', 'ico-lg') ?></span>
  </div>

  <div class="kpi-card <?= $lTerlambat > 0 ? 'alert-border' : '' ?>">
    <div>
      <div class="kpi-label">Terlambat Kembali</div>
      <div class="kpi-val" style="color:<?= $lTerlambat > 0 ? 'var(--err)' : 'var(--ok)' ?>;"><?= $lTerlambat ?></div>
      <div class="kpi-foot"><?= $lTerlambat > 0 ? 'Melewati batas tanggal pengembalian' : 'Seluruh peminjaman tepat waktu' ?></div>
    </div>
    <span class="tone-tile <?= $lTerlambat > 0 ? 'tone-red' : 'tone-green' ?>"><?= ui_icon('alert', 'ico-lg') ?></span>
  </div>
</div>

<div class="dash-grid-2">
  <section class="card">
    <div class="card-head">
      <div>
        <h2 class="card-title">Ketersediaan Stok per Kategori</h2>
        <p class="card-sub">Perbandingan unit tersedia (Biru KAI) dan sedang dipinjam (Oranye KAI)</p>
      </div>
      <a href="katalog.php" class="btn-outline btn-sm">Buka Katalog</a>
    </div>

    <div class="bar-list">
      <?php foreach ($catStats as $cs):
          $tot = max(1, (int)$cs['total_s']);
          $avail = (int)$cs['avail_s'];
          $loaned = max(0, $tot - $avail);
          $pAvail = round(($avail / $tot) * 100);
          $pLoan = 100 - $pAvail;
      ?>
        <div>
          <div class="bar-row-top">
            <span class="bar-cat-name">
              <span class="tone-tile <?= e(category_theme_class($cs['category'])) ?>" style="width:26px;height:26px;border-radius:7px;">
                <?= ui_icon(category_icon_key($cs['category']), 'ico-sm') ?>
              </span>
              <span><?= e($cs['category']) ?></span>
            </span>
            <span class="mono" style="font-size:12px;color:var(--text-2);">
              <strong style="color:var(--kai-navy);"><?= $avail ?></strong> / <?= $tot ?> tersedia
              <?php if ($loaned > 0): ?>
                <span style="color:var(--kai-orange);margin-left:6px;">(<?= $loaned ?> dipinjam)</span>
              <?php endif; ?>
            </span>
          </div>
          <div class="bar-track">
            <div class="bar-fill-avail" style="width:<?= $pAvail ?>%;"></div>
            <div class="bar-fill-loan" style="width:<?= $pLoan ?>%;"></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="card">
    <div class="card-head">
      <div>
        <h2 class="card-title">Ringkasan Status Transaksi</h2>
        <p class="card-sub">Distribusi peminjaman tercatat</p>
      </div>
      <a href="peminjaman.php" class="btn-outline btn-sm">Kelola</a>
    </div>

    <div class="donut-wrap">
      <div class="donut-box">
        <svg width="152" height="152" viewBox="0 0 140 140" style="transform:rotate(-90deg);">
          <circle cx="70" cy="70" r="<?= $rad ?>" fill="none" stroke="#eef2f8" stroke-width="20"></circle>
          <?php if ($lSemua > 0): ?>
            <circle cx="70" cy="70" r="<?= $rad ?>" fill="none" stroke="#1d4ed8" stroke-width="20"
                    stroke-dasharray="<?= number_format($segAktif, 2, '.', '') ?> <?= number_format($circ, 2, '.', '') ?>" stroke-dashoffset="0"></circle>
            <circle cx="70" cy="70" r="<?= $rad ?>" fill="none" stroke="#f15a22" stroke-width="20"
                    stroke-dasharray="<?= number_format($segMenunggu, 2, '.', '') ?> <?= number_format($circ, 2, '.', '') ?>" stroke-dashoffset="-<?= number_format($segAktif, 2, '.', '') ?>"></circle>
            <circle cx="70" cy="70" r="<?= $rad ?>" fill="none" stroke="#15803d" stroke-width="20"
                    stroke-dasharray="<?= number_format($segKembali, 2, '.', '') ?> <?= number_format($circ, 2, '.', '') ?>" stroke-dashoffset="-<?= number_format($segAktif + $segMenunggu, 2, '.', '') ?>"></circle>
            <circle cx="70" cy="70" r="<?= $rad ?>" fill="none" stroke="#dc2626" stroke-width="20"
                    stroke-dasharray="<?= number_format($segTelat, 2, '.', '') ?> <?= number_format($circ, 2, '.', '') ?>" stroke-dashoffset="-<?= number_format($segAktif + $segMenunggu + $segKembali, 2, '.', '') ?>"></circle>
          <?php endif; ?>
        </svg>
        <div class="donut-center">
          <div class="donut-num"><?= $lSemua ?></div>
          <div class="donut-lbl">Transaksi</div>
        </div>
      </div>

      <div class="legend-list">
        <div class="legend-row"><span class="legend-left"><span class="dot" style="background:#1d4ed8;"></span>Dipinjam</span><strong class="mono"><?= $lDipinjamAktif ?></strong></div>
        <div class="legend-row"><span class="legend-left"><span class="dot" style="background:#f15a22;"></span>Menunggu</span><strong class="mono"><?= $lMenunggu ?></strong></div>
        <div class="legend-row"><span class="legend-left"><span class="dot" style="background:#15803d;"></span>Dikembalikan</span><strong class="mono"><?= $lKembali ?></strong></div>
        <div class="legend-row"><span class="legend-left"><span class="dot" style="background:#dc2626;"></span>Terlambat</span><strong class="mono"><?= $lTerlambat ?></strong></div>
      </div>
    </div>

    <div style="margin-top:14px;padding-top:14px;border-top:1px solid var(--border);display:flex;gap:8px;">
      <a href="ajukan.php" class="btn-cta btn-sm" style="flex:1;">+ Ajukan Pinjam</a>
      <a href="peminjaman.php" class="btn btn-sm" style="flex:1;">Data Peminjaman</a>
    </div>
  </section>
</div>

<section class="card">
  <div class="card-head">
    <div>
      <h2 class="card-title">Aktivitas Peminjaman Terbaru</h2>
      <p class="card-sub">Pantau pengajuan, batas waktu pengembalian, dan cetak formulir bukti serah terima</p>
    </div>
    <a href="peminjaman.php" class="btn-outline btn-sm">Lihat Semua</a>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Kode</th>
          <th>Perangkat</th>
          <?php if ($u['role'] === 'admin'): ?><th>Peminjam</th><?php endif; ?>
          <th>Qty</th>
          <th>Tgl Pinjam</th>
          <th>Batas Kembali</th>
          <th>Status</th>
          <th>Bukti</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$recent): ?>
          <tr><td colspan="8" style="text-align:center;color:var(--muted);padding:26px;">Belum ada data peminjaman tercatat.</td></tr>
        <?php else: ?>
          <?php foreach ($recent as $row): [$lbl, $cls] = loan_badge($row); $ov = is_overdue($row); ?>
            <tr class="<?= $ov ? 'row-overdue' : '' ?>">
              <td class="mono" style="font-weight:600;color:var(--kai-navy);"><?= e($row['loan_code']) ?></td>
              <td>
                <div style="display:flex;align-items:center;gap:10px;">
                  <span class="tone-tile <?= e(category_theme_class($row['category'])) ?>" style="width:32px;height:32px;border-radius:8px;">
                    <?= ui_icon(category_icon_key($row['category']), 'ico-sm') ?>
                  </span>
                  <div>
                    <div style="font-weight:700;"><?= e($row['device_name']) ?></div>
                    <div class="mono" style="font-size:11.5px;color:var(--muted);"><?= e($row['device_code']) ?></div>
                  </div>
                </div>
              </td>
              <?php if ($u['role'] === 'admin'): ?>
                <td>
                  <div style="font-weight:600;"><?= e($row['borrower']) ?></div>
                  <div style="font-size:11.5px;color:var(--muted);"><?= e($row['unit_kerja']) ?></div>
                </td>
              <?php endif; ?>
              <td class="mono"><?= (int)$row['qty'] ?></td>
              <td class="mono"><?= e(fmt_date($row['borrow_date'])) ?></td>
              <td class="mono" style="<?= $ov ? 'color:var(--err);font-weight:700;' : '' ?>"><?= e(fmt_date($row['due_date'])) ?></td>
              <td><span class="badge <?= $cls ?>"><span class="dot" style="background:currentColor;"></span><?= e($lbl) ?></span></td>
              <td>
                <a href="cetak_bukti.php?id=<?= (int)$row['id'] ?>" target="_blank" class="btn-outline btn-sm">
                  <?= ui_icon('pdf', 'ico-sm') ?><span>PDF</span>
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
