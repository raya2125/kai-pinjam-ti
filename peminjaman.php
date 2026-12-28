<?php
require_once __DIR__ . '/includes/layout.php';
$u = require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $u['role'] === 'admin') {
    if (!check_csrf()) {
        flash('error', 'Token tidak valid.');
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
                $pdo->prepare("UPDATE loans SET status = 'disetujui', admin_note = ? WHERE id = ?")->execute([$note ?: 'Disetujui oleh Admin TI.', $id]);
                $pdo->commit();
                flash('success', "Peminjaman {$loan['loan_code']} disetujui.");
            }
        } elseif ($act === 'reject' && $loan['status'] === 'menunggu') {
            $pdo->prepare("UPDATE loans SET status = 'ditolak', admin_note = ? WHERE id = ?")->execute([$note ?: 'Ditolak oleh Admin TI.', $id]);
            flash('success', "Peminjaman {$loan['loan_code']} ditolak.");
        } elseif ($act === 'return' && $loan['status'] === 'disetujui') {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE devices SET available_stock = LEAST(total_stock, available_stock + ?) WHERE id = ?')->execute([$loan['qty'], $loan['device_id']]);
            $pdo->prepare("UPDATE loans SET status = 'dikembalikan', return_date = ?, admin_note = ? WHERE id = ?")->execute([date('Y-m-d'), $note ?: 'Dikembalikan dalam kondisi baik.', $id]);
            $pdo->commit();
            flash('success', "Pengembalian {$loan['loan_code']} telah dicatat.");
        }
    }
    redirect('peminjaman.php');
}

if ($u['role'] === 'admin') {
    $rows = $pdo->query('
        SELECT l.*, u.name AS borrower, u.unit_kerja, d.name AS device_name, d.code AS device_code
        FROM loans l
        JOIN users u ON u.id = l.user_id
        JOIN devices d ON d.id = l.device_id
        ORDER BY FIELD(l.status, "menunggu", "disetujui", "dikembalikan", "ditolak"), l.created_at DESC
    ')->fetchAll();
} else {
    $st = $pdo->prepare('
        SELECT l.*, u.name AS borrower, u.unit_kerja, d.name AS device_name, d.code AS device_code
        FROM loans l
        JOIN users u ON u.id = l.user_id
        JOIN devices d ON d.id = l.device_id
        WHERE l.user_id = ?
        ORDER BY l.created_at DESC
    ');
    $st->execute([$u['id']]);
    $rows = $st->fetchAll();
}

render_head('Data Peminjaman', 'peminjaman');
?>
<div class="page-head">
  <div>
    <h1>Data peminjaman &amp; pengembalian</h1>
    <p><?= $u['role'] === 'admin' ? 'Kelola persetujuan, pengembalian, dan cetak bukti serah terima' : 'Pantau status pengajuan dan cetak bukti peminjaman Anda' ?></p>
  </div>
  <a href="ajukan.php" class="btn-cta">Ajukan pinjam</a>
</div>

<section class="card">
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Kode</th>
          <th>Perangkat</th>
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
          <tr><td colspan="8" style="text-align:center;color:var(--muted);padding:24px;">Belum ada data peminjaman.</td></tr>
        <?php else: ?>
          <?php foreach ($rows as $r): [$lbl, $cls] = loan_badge($r); ?>
            <tr>
              <td class="mono"><?= e($r['loan_code']) ?></td>
              <td>
                <div style="font-weight:500;"><?= e($r['device_name']) ?></div>
                <div style="font-size:12px;color:var(--muted);"><?= e($r['purpose']) ?></div>
              </td>
              <?php if ($u['role'] === 'admin'): ?>
                <td>
                  <div><?= e($r['borrower']) ?></div>
                  <div style="font-size:12px;color:var(--muted);"><?= e($r['unit_kerja']) ?></div>
                </td>
              <?php endif; ?>
              <td class="mono"><?= (int)$r['qty'] ?></td>
              <td class="mono"><?= e(fmt_date($r['borrow_date'])) ?></td>
              <td class="mono">
                <?= e(fmt_date($r['return_date'] ?: $r['due_date'])) ?>
                <?php if (!$r['return_date']): ?><div style="font-size:11px;color:var(--muted);">Batas</div><?php endif; ?>
              </td>
              <td><span class="badge <?= $cls ?>"><?= e($lbl) ?></span></td>
              <td style="white-space:nowrap;">
                <a href="cetak_bukti.php?id=<?= (int)$r['id'] ?>" target="_blank" class="btn-outline btn-sm">PDF</a>
                <?php if ($u['role'] === 'admin' && $r['status'] === 'menunggu'): ?>
                  <form method="post" action="peminjaman.php" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <button name="action" value="approve" class="btn btn-sm">Setujui</button>
                    <button name="action" value="reject" class="btn-outline btn-sm">Tolak</button>
                  </form>
                <?php elseif ($u['role'] === 'admin' && $r['status'] === 'disetujui'): ?>
                  <form method="post" action="peminjaman.php" style="display:inline;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <button name="action" value="return" class="btn-cta btn-sm">Tandai kembali</button>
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
