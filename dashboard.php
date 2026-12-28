<?php
require_once __DIR__ . '/includes/layout.php';
$u = require_login();
$pdo = db();

$devStats = $pdo->query('SELECT COUNT(*) AS jenis, COALESCE(SUM(total_stock),0) AS total, COALESCE(SUM(available_stock),0) AS tersedia FROM devices')->fetch();

if ($u['role'] === 'admin') {
    $loanStats = $pdo->query("
        SELECT
            SUM(status = 'menunggu') AS menunggu,
            SUM(status = 'disetujui') AS dipinjam,
            SUM(status = 'disetujui' AND due_date < CURDATE()) AS terlambat
        FROM loans
    ")->fetch();
    $recent = $pdo->query('
        SELECT l.*, u.name AS borrower, d.name AS device_name, d.code AS device_code
        FROM loans l
        JOIN users u ON u.id = l.user_id
        JOIN devices d ON d.id = l.device_id
        ORDER BY l.created_at DESC
        LIMIT 8
    ')->fetchAll();
} else {
    $st = $pdo->prepare("
        SELECT
            SUM(status = 'menunggu') AS menunggu,
            SUM(status = 'disetujui') AS dipinjam,
            SUM(status = 'disetujui' AND due_date < CURDATE()) AS terlambat
        FROM loans WHERE user_id = ?
    ");
    $st->execute([$u['id']]);
    $loanStats = $st->fetch();

    $r = $pdo->prepare('
        SELECT l.*, u.name AS borrower, d.name AS device_name, d.code AS device_code
        FROM loans l
        JOIN users u ON u.id = l.user_id
        JOIN devices d ON d.id = l.device_id
        WHERE l.user_id = ?
        ORDER BY l.created_at DESC
        LIMIT 8
    ');
    $r->execute([$u['id']]);
    $recent = $r->fetchAll();
}

render_head('Dashboard', 'dashboard');
?>
<div class="page-head">
  <div>
    <h1>Peminjaman perangkat TI</h1>
    <p>Ringkasan stok dan status peminjaman perangkat pada PT KAI Divre III Palembang</p>
  </div>
  <a href="ajukan.php" class="btn-cta">Ajukan pinjam</a>
</div>

<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">Total unit perangkat</div>
    <div class="kpi-val"><?= (int)$devStats['total'] ?></div>
    <div class="kpi-foot"><?= (int)$devStats['jenis'] ?> jenis perangkat</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Unit tersedia</div>
    <div class="kpi-val" style="color:var(--ok);"><?= (int)$devStats['tersedia'] ?></div>
    <div class="kpi-foot">Siap dipinjam</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Sedang dipinjam</div>
    <div class="kpi-val" style="color:var(--info);"><?= (int)$loanStats['dipinjam'] ?></div>
    <div class="kpi-foot"><?= (int)$loanStats['menunggu'] ?> menunggu persetujuan</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Terlambat kembali</div>
    <div class="kpi-val" style="color:var(--err);"><?= (int)$loanStats['terlambat'] ?></div>
    <div class="kpi-foot">Melewati batas tanggal kembali</div>
  </div>
</div>

<section class="card">
  <div class="card-head">
    <div>
      <h2 class="card-title">Peminjaman terbaru</h2>
      <p class="card-sub">Daftar pengajuan dan perangkat yang sedang digunakan</p>
    </div>
    <a href="peminjaman.php" class="btn-outline btn-sm">Lihat semua</a>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Kode</th>
          <th>Perangkat</th>
          <?php if ($u['role'] === 'admin'): ?><th>Peminjam</th><?php endif; ?>
          <th>Jumlah</th>
          <th>Tgl pinjam</th>
          <th>Batas kembali</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$recent): ?>
          <tr><td colspan="7" style="text-align:center;color:var(--muted);padding:24px;">Belum ada data peminjaman.</td></tr>
        <?php else: ?>
          <?php foreach ($recent as $row): [$lbl, $cls] = loan_badge($row); ?>
            <tr>
              <td class="mono"><?= e($row['loan_code']) ?></td>
              <td>
                <div style="font-weight:500;"><?= e($row['device_name']) ?></div>
                <div class="mono" style="font-size:12px;color:var(--muted);"><?= e($row['device_code']) ?></div>
              </td>
              <?php if ($u['role'] === 'admin'): ?><td><?= e($row['borrower']) ?></td><?php endif; ?>
              <td class="mono"><?= (int)$row['qty'] ?></td>
              <td class="mono"><?= e(fmt_date($row['borrow_date'])) ?></td>
              <td class="mono"><?= e(fmt_date($row['due_date'])) ?></td>
              <td><span class="badge <?= $cls ?>"><?= e($lbl) ?></span></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php render_foot();
