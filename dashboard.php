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
    $upcomingDue = $pdo->query("
        SELECT l.id, l.loan_code, l.due_date, l.status, l.qty, u.name AS borrower, d.name AS device_name
        FROM loans l
        JOIN users u ON u.id = l.user_id
        JOIN devices d ON d.id = l.device_id
        WHERE l.status = 'disetujui'
        ORDER BY l.due_date ASC, l.id ASC
        LIMIT 3
    ")->fetchAll();
    $recent = $pdo->query('
        SELECT l.*, u.name AS borrower, u.unit_kerja, d.name AS device_name, d.code AS device_code, d.category
        FROM loans l
        JOIN users u ON u.id = l.user_id
        JOIN devices d ON d.id = l.device_id
        ORDER BY FIELD(l.status, "menunggu", "disetujui", "dikembalikan", "ditolak"), l.created_at DESC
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

    $dueStmt = $pdo->prepare("
        SELECT l.id, l.loan_code, l.due_date, l.status, l.qty, u.name AS borrower, d.name AS device_name
        FROM loans l
        JOIN users u ON u.id = l.user_id
        JOIN devices d ON d.id = l.device_id
        WHERE l.user_id = ? AND l.status = 'disetujui'
        ORDER BY l.due_date ASC, l.id ASC
        LIMIT 3
    ");
    $dueStmt->execute([$u['id']]);
    $upcomingDue = $dueStmt->fetchAll();

    $r = $pdo->prepare('
        SELECT l.*, u.name AS borrower, u.unit_kerja, d.name AS device_name, d.code AS device_code, d.category
        FROM loans l
        JOIN users u ON u.id = l.user_id
        JOIN devices d ON d.id = l.device_id
        WHERE l.user_id = ?
        ORDER BY FIELD(l.status, "menunggu", "disetujui", "dikembalikan", "ditolak"), l.created_at DESC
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

$todayDate = DateTimeImmutable::createFromFormat('!Y-m-d', date('Y-m-d'));
$calcDueDiff = static function (array $loan) use ($todayDate): ?int {
    if (($loan['status'] ?? '') !== 'disetujui' || empty($loan['due_date']) || $todayDate === false) {
        return null;
    }
    $due = DateTimeImmutable::createFromFormat('!Y-m-d', substr((string)$loan['due_date'], 0, 10));
    if ($due === false) {
        return null;
    }
    $diff = $todayDate->diff($due);
    return $diff->invert ? -(int)$diff->days : (int)$diff->days;
};

$colCount = $u['role'] === 'admin' ? 8 : 7;
$showActionStrip = ($u['role'] === 'admin' && ($lMenunggu > 0 || $lTerlambat > 0))
    || ($u['role'] !== 'admin' && $lTerlambat > 0);

render_head('Dashboard', 'dashboard');
render_page_head(
    'Dashboard peminjaman',
    'Ringkasan stok perangkat TI dan peminjaman berjalan di wilayah Divre III Palembang',
    $periodLabel,
    '<a href="katalog.php" class="btn-secondary">Lihat katalog</a>' .
    '<a href="ajukan.php" class="btn-primary">' . ui_icon('plus', 'ico') . '<span>Ajukan pinjam</span></a>'
);
?>

<?php if ($showActionStrip): ?>
  <div class="quick-bar">
    <div class="quick-bar-copy">
      <span class="signal-dot" aria-hidden="true"></span>
      <div>
        <span>Perlu tindakan:</span>
        <span class="quick-bar-sub">
          <?php
            $parts = [];
            if ($u['role'] === 'admin' && $lMenunggu > 0) $parts[] = "{$lMenunggu} pengajuan menunggu persetujuan";
            if ($lTerlambat > 0) $parts[] = "{$lTerlambat} unit melewati batas kembali";
            echo e(implode(' dan ', $parts));
          ?>
        </span>
      </div>
    </div>
    <div class="action-group">
      <?php if ($u['role'] === 'admin' && $lMenunggu > 0): ?>
        <a href="peminjaman.php?status=menunggu" class="btn-secondary btn-sm">Tinjau pengajuan</a>
      <?php endif; ?>
      <?php if ($lTerlambat > 0): ?>
        <a href="peminjaman.php?status=terlambat" class="btn-danger btn-sm">Lihat terlambat</a>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<section class="kpi-grid" aria-label="Ringkasan angka">
  <a href="katalog.php" class="kpi-card">
    <div class="kpi-label">Total perangkat</div>
    <div class="kpi-val"><?= $totalUnit ?></div>
    <div class="kpi-note"><?= (int)$devStats['jenis'] ?> jenis tercatat di katalog</div>
  </a>

  <a href="katalog.php?avail=available" class="kpi-card">
    <div class="kpi-label">Unit tersedia</div>
    <div class="kpi-val"><?= $tersediaUnit ?></div>
    <div class="kpi-note is-ok"><?= $availPct ?>% siap dipinjam unit kerja</div>
  </a>

  <a href="peminjaman.php?status=dipinjam" class="kpi-card">
    <div class="kpi-label">Sedang dipinjam</div>
    <div class="kpi-val is-accent"><?= $lDipinjam ?></div>
    <div class="kpi-note"><?= $lMenunggu ?> pengajuan menunggu persetujuan</div>
  </a>

  <a href="peminjaman.php?status=terlambat" class="kpi-card">
    <div class="kpi-label">Terlambat kembali</div>
    <div class="kpi-val <?= $lTerlambat > 0 ? 'is-err' : '' ?>"><?= $lTerlambat ?></div>
    <div class="kpi-note <?= $lTerlambat > 0 ? 'is-err' : 'is-ok' ?>">
      <?= $lTerlambat > 0 ? 'Melewati batas tanggal pengembalian' : 'Semua pengembalian tepat waktu' ?>
    </div>
  </a>
</section>

<div class="dash-split">
  <section class="card">
    <div class="card-head">
      <div>
        <h2 class="card-title">Stok per kategori</h2>
        <p class="card-sub">Pilih kategori untuk melihat daftar unit di katalog</p>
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
        <a href="katalog.php?cat=<?= urlencode($cs['category']) ?>" class="stock-row">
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
        </a>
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
      <a href="peminjaman.php?status=dipinjam" class="status-row">
        <span class="status-left"><span class="status-dot" style="background:var(--info);"></span>Dipinjam</span>
        <span class="status-count mono"><?= $lDipinjamAktif ?></span>
      </a>
      <a href="peminjaman.php?status=menunggu" class="status-row">
        <span class="status-left"><span class="status-dot" style="background:var(--warn);"></span>Menunggu</span>
        <span class="status-count mono"><?= $lMenunggu ?></span>
      </a>
      <a href="peminjaman.php?status=dikembalikan" class="status-row">
        <span class="status-left"><span class="status-dot" style="background:var(--ok);"></span>Dikembalikan</span>
        <span class="status-count mono"><?= $lKembali ?></span>
      </a>
      <a href="peminjaman.php?status=terlambat" class="status-row">
        <span class="status-left"><span class="status-dot" style="background:var(--err);"></span>Terlambat</span>
        <span class="status-count mono"><?= $lTerlambat ?></span>
      </a>
    </div>

    <?php if ($upcomingDue): ?>
      <div class="due-mini" aria-label="Jatuh tempo terdekat">
        <div class="due-mini-head">
          <span>Jatuh tempo terdekat</span>
        </div>
        <div class="due-mini-list">
          <?php foreach ($upcomingDue as $due):
              $dueOv = is_overdue($due);
              $dueOvDays = overdue_days($due);
              $dueDiff = $calcDueDiff($due);
              if ($dueOv && $dueOvDays > 0) {
                  $dueTag = "Terlambat {$dueOvDays} hari";
                  $dueTagCls = 'is-overdue';
              } elseif ($dueDiff === 0) {
                  $dueTag = 'Hari ini';
                  $dueTagCls = 'is-soon';
              } elseif ($dueDiff === 1) {
                  $dueTag = 'Besok';
                  $dueTagCls = 'is-soon';
              } else {
                  $dueTag = fmt_date($due['due_date']);
                  $dueTagCls = '';
              }
          ?>
            <a href="peminjaman.php?status=<?= $dueOv ? 'terlambat' : 'dipinjam' ?>" class="due-mini-item">
              <div class="due-mini-copy">
                <div class="due-mini-title"><?= e($due['device_name']) ?></div>
                <div class="due-mini-sub"><?= $u['role'] === 'admin' ? e($due['borrower']) : e($due['loan_code']) ?></div>
              </div>
              <span class="due-mini-tag mono <?= $dueTagCls ?>"><?= e($dueTag) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </section>
</div>

<section class="card">
  <div class="card-head">
    <div>
      <h2 class="card-title">Peminjaman terbaru</h2>
      <p class="card-sub">Proses persetujuan atau cetak bukti langsung dari transaksi terakhir</p>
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
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$recent): ?>
          <tr><td colspan="<?= $colCount ?>" class="empty-state">Belum ada peminjaman tercatat</td></tr>
        <?php else: ?>
          <?php foreach ($recent as $row):
              [$lbl, $cls] = loan_badge($row);
              $ov = is_overdue($row);
              $ovDays = overdue_days($row);
              $dueDiff = $calcDueDiff($row);
          ?>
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
              <td class="mono nowrap">
                <span style="<?= $ov ? 'color:#f38b8e;' : '' ?>"><?= e(fmt_date($row['due_date'])) ?></span>
                <?php if ($ov && $ovDays > 0): ?>
                  <div class="due-note-err mono">Terlambat <?= $ovDays ?> hari</div>
                <?php elseif ($row['status'] === 'disetujui' && $dueDiff === 0): ?>
                  <div class="due-note-warn mono">Jatuh tempo hari ini</div>
                <?php elseif ($row['status'] === 'disetujui' && $dueDiff === 1): ?>
                  <div class="due-note-warn mono">Besok</div>
                <?php endif; ?>
              </td>
              <td><span class="badge <?= $cls ?>"><span class="badge-dot"></span><?= e($lbl) ?></span></td>
              <td>
                <div class="action-group">
                  <a href="cetak_bukti.php?id=<?= (int)$row['id'] ?>" target="_blank" class="btn-secondary btn-sm">
                    <?= ui_icon('pdf', 'ico') ?><span>PDF</span>
                  </a>
                  <?php if ($u['role'] === 'admin' && $row['status'] === 'menunggu'): ?>
                    <form method="post" action="peminjaman.php" style="display:inline-flex;gap:8px;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                      <input type="hidden" name="return_to" value="dashboard.php">
                      <button name="action" value="approve" class="btn-primary btn-sm">Setujui</button>
                      <button name="action" value="reject" class="btn-danger btn-sm">Tolak</button>
                    </form>
                  <?php elseif ($u['role'] === 'admin' && $row['status'] === 'menunggu_konfirmasi'): ?>
                    <form method="post" action="peminjaman.php" style="display:inline-flex;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                      <input type="hidden" name="return_to" value="dashboard.php">
                      <button name="action" value="confirm_return" class="btn-primary btn-sm">Konfirmasi kembali</button>
                    </form>
                  <?php elseif ($row['status'] === 'disetujui' && ($u['role'] === 'admin' || (int)$row['user_id'] === (int)$u['id'])): ?>
                    <form method="post" action="peminjaman.php" style="display:inline-flex;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                      <input type="hidden" name="return_to" value="dashboard.php">
                      <button name="action" value="return" class="btn-primary btn-sm">Mengembalikan</button>
                    </form>
                  <?php elseif ($u['role'] !== 'admin' && $row['status'] === 'menunggu'): ?>
                    <form method="post" action="peminjaman.php" style="display:inline-flex;" onsubmit="return confirm('Batalkan pengajuan <?= e($row['loan_code']) ?>?');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                      <input type="hidden" name="return_to" value="dashboard.php">
                      <button name="action" value="cancel" class="btn-danger btn-sm">Batalkan</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php render_foot();
