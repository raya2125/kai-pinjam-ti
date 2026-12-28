<?php
require_once __DIR__ . '/includes/layout.php';
$u = require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $u['role'] === 'admin') {
    if (!check_csrf()) {
        flash('error', 'Token keamanan tidak valid.');
        redirect('peminjaman.php');
    }
    $id = (int)($_POST['id'] ?? 0);
    $act = $_POST['action'] ?? '';
    $note = trim((string)($_POST['admin_note'] ?? ''));

    $st = $pdo->prepare('SELECT * FROM loans WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $loan = $st->fetch();

    if ($loan) {
        if ($act === 'approve' && $loan['status'] === 'menunggu') {
            $dst = $pdo->prepare('SELECT available_stock FROM devices WHERE id = ?');
            $dst->execute([$loan['device_id']]);
            $avail = (int)$dst->fetchColumn();
            if ($avail < (int)$loan['qty']) {
                flash('error', 'Stok tersedia tidak cukup untuk menyetujui peminjaman ini.');
            } else {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE devices SET available_stock = available_stock - ? WHERE id = ?')->execute([$loan['qty'], $loan['device_id']]);
                $pdo->prepare("UPDATE loans SET status = 'disetujui', admin_note = ? WHERE id = ?")->execute([$note ?: 'Disetujui dan diserahkan oleh Admin TI.', $id]);
                $pdo->commit();
                flash('success', "Peminjaman {$loan['loan_code']} disetujui & stok otomatis diperbarui.");
            }
        } elseif ($act === 'reject' && $loan['status'] === 'menunggu') {
            $pdo->prepare("UPDATE loans SET status = 'ditolak', admin_note = ? WHERE id = ?")->execute([$note ?: 'Pengajuan tidak disetujui oleh Admin TI.', $id]);
            flash('success', "Peminjaman {$loan['loan_code']} ditolak.");
        } elseif ($act === 'return' && $loan['status'] === 'disetujui') {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE devices SET available_stock = LEAST(total_stock, available_stock + ?) WHERE id = ?')->execute([$loan['qty'], $loan['device_id']]);
            $pdo->prepare("UPDATE loans SET status = 'dikembalikan', return_date = ?, admin_note = ? WHERE id = ?")->execute([date('Y-m-d'), $note ?: 'Dikembalikan lengkap dalam kondisi baik.', $id]);
            $pdo->commit();
            flash('success', "Pengembalian {$loan['loan_code']} berhasil dicatat & stok dikembalikan.");
        }
    }
    redirect('peminjaman.php');
}

$tab = trim((string)($_GET['status'] ?? 'semua'));
$q = trim((string)($_GET['q'] ?? ''));

$baseWhere = $u['role'] === 'admin' ? '1=1' : 'l.user_id = ?';
$baseParams = $u['role'] === 'admin' ? [] : [$u['id']];

$cntStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS semua,
        SUM(l.status = 'menunggu') AS menunggu,
        SUM(l.status = 'disetujui' AND l.due_date >= CURDATE()) AS dipinjam,
        SUM(l.status = 'disetujui' AND l.due_date < CURDATE()) AS terlambat,
        SUM(l.status = 'dikembalikan') AS dikembalikan,
        SUM(l.status = 'ditolak') AS ditolak
    FROM loans l WHERE {$baseWhere}
");
$cntStmt->execute($baseParams);
$cnts = $cntStmt->fetch() ?: [];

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
    SELECT l.*, u.name AS borrower, u.unit_kerja, d.name AS device_name, d.code AS device_code, d.category
    FROM loans l
    JOIN users u ON u.id = l.user_id
    JOIN devices d ON d.id = l.device_id
    WHERE ' . implode(' AND ', $where) . '
    ORDER BY FIELD(l.status, "menunggu", "disetujui", "dikembalikan", "ditolak"), l.created_at DESC
';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

render_head('Data Peminjaman', 'peminjaman', $q);
render_hero(
    'Riwayat & Persetujuan',
    'Data Peminjaman & Pengembalian',
    $u['role'] === 'admin'
        ? 'Kelola persetujuan pengajuan, catat pengembalian unit, pantau keterlambatan, dan cetak bukti serah terima.'
        : 'Pantau perkembangan status pengajuan peminjaman perangkat TI Anda dan cetak bukti serah terima resmi.',
    '<a href="ajukan.php" class="btn-cta">' . ui_icon('plus', 'ico-sm') . '<span>Ajukan Pinjam</span></a>'
);
?>

<section class="card">
  <div class="tabs">
    <a class="tab-link <?= $tab === 'semua' ? 'active' : '' ?>" href="peminjaman.php?status=semua">
      Semua <span class="tab-cnt"><?= (int)($cnts['semua'] ?? 0) ?></span>
    </a>
    <a class="tab-link <?= $tab === 'menunggu' ? 'active' : '' ?>" href="peminjaman.php?status=menunggu">
      Menunggu <span class="tab-cnt"><?= (int)($cnts['menunggu'] ?? 0) ?></span>
    </a>
    <a class="tab-link <?= $tab === 'dipinjam' ? 'active' : '' ?>" href="peminjaman.php?status=dipinjam">
      Dipinjam <span class="tab-cnt"><?= (int)($cnts['dipinjam'] ?? 0) ?></span>
    </a>
    <a class="tab-link <?= $tab === 'terlambat' ? 'active' : '' ?>" href="peminjaman.php?status=terlambat">
      Terlambat <span class="tab-cnt" style="<?= (int)($cnts['terlambat'] ?? 0) > 0 ? 'background:var(--err-bg);color:var(--err);' : '' ?>"><?= (int)($cnts['terlambat'] ?? 0) ?></span>
    </a>
    <a class="tab-link <?= $tab === 'dikembalikan' ? 'active' : '' ?>" href="peminjaman.php?status=dikembalikan">
      Dikembalikan <span class="tab-cnt"><?= (int)($cnts['dikembalikan'] ?? 0) ?></span>
    </a>
    <a class="tab-link <?= $tab === 'ditolak' ? 'active' : '' ?>" href="peminjaman.php?status=ditolak">
      Ditolak <span class="tab-cnt"><?= (int)($cnts['ditolak'] ?? 0) ?></span>
    </a>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Kode</th>
          <th>Perangkat &amp; Keperluan</th>
          <?php if ($u['role'] === 'admin'): ?><th>Peminjam</th><?php endif; ?>
          <th>Qty</th>
          <th>Pinjam</th>
          <th>Kembali</th>
          <th>Status</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="8" style="text-align:center;color:var(--muted);padding:28px;">Belum ada data peminjaman pada kategori ini.</td></tr>
        <?php else: ?>
          <?php foreach ($rows as $r): [$lbl, $cls] = loan_badge($r); $ov = is_overdue($r); ?>
            <tr class="<?= $ov ? 'row-overdue' : '' ?>">
              <td class="mono" style="font-weight:600;color:var(--kai-navy);"><?= e($r['loan_code']) ?></td>
              <td>
                <div style="display:flex;align-items:flex-start;gap:10px;">
                  <span class="tone-tile <?= e(category_theme_class($r['category'])) ?>" style="width:32px;height:32px;border-radius:8px;margin-top:2px;">
                    <?= ui_icon(category_icon_key($r['category']), 'ico-sm') ?>
                  </span>
                  <div>
                    <div style="font-weight:700;"><?= e($r['device_name']) ?> <span class="mono" style="font-size:11px;color:var(--muted);font-weight:500;">(<?= e($r['device_code']) ?>)</span></div>
                    <div style="font-size:12px;color:var(--text-2);margin-top:2px;"><?= e($r['purpose']) ?></div>
                    <?php if (!empty($r['admin_note'])): ?>
                      <div style="font-size:11.5px;color:var(--muted);margin-top:3px;">Catatan: <?= e($r['admin_note']) ?></div>
                    <?php endif; ?>
                  </div>
                </div>
              </td>
              <?php if ($u['role'] === 'admin'): ?>
                <td>
                  <div style="font-weight:600;"><?= e($r['borrower']) ?></div>
                  <div style="font-size:11.5px;color:var(--muted);"><?= e($r['unit_kerja']) ?></div>
                </td>
              <?php endif; ?>
              <td class="mono"><?= (int)$r['qty'] ?></td>
              <td class="mono"><?= e(fmt_date($r['borrow_date'])) ?></td>
              <td class="mono" style="<?= $ov ? 'color:var(--err);font-weight:700;' : '' ?>">
                <?= e(fmt_date($r['return_date'] ?: $r['due_date'])) ?>
                <?php if (!$r['return_date']): ?><div style="font-size:11px;color:var(--muted);font-weight:400;">Batas</div><?php endif; ?>
              </td>
              <td><span class="badge <?= $cls ?>"><span class="dot" style="background:currentColor;"></span><?= e($lbl) ?></span></td>
              <td style="white-space:nowrap;">
                <a href="cetak_bukti.php?id=<?= (int)$r['id'] ?>" target="_blank" class="btn-outline btn-sm">
                  <?= ui_icon('pdf', 'ico-sm') ?><span>PDF</span>
                </a>
                <?php if ($u['role'] === 'admin' && $r['status'] === 'menunggu'): ?>
                  <form method="post" action="peminjaman.php" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <button name="action" value="approve" class="btn btn-sm">Setujui</button>
                    <button name="action" value="reject" class="btn-danger-outline btn-sm">Tolak</button>
                  </form>
                <?php elseif ($u['role'] === 'admin' && $r['status'] === 'disetujui'): ?>
                  <form method="post" action="peminjaman.php" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <button name="action" value="return" class="btn-cta btn-sm">Tandai Kembali</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php render_foot();
