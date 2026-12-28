<?php
require_once __DIR__ . '/includes/layout.php';
$u = require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $returnTo = in_array($_POST['return_to'] ?? '', ['dashboard.php', 'peminjaman.php'], true)
        ? $_POST['return_to']
        : 'peminjaman.php';

    if (!check_csrf()) {
        flash('error', 'Token keamanan tidak valid');
        redirect($returnTo);
    }
    $id = (int)($_POST['id'] ?? 0);
    $act = $_POST['action'] ?? '';
    $note = trim((string)($_POST['admin_note'] ?? ''));

    $st = $pdo->prepare('SELECT * FROM loans WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $loan = $st->fetch();

    if ($loan) {
        if ($act === 'cancel' && $loan['status'] === 'menunggu' && ((int)$loan['user_id'] === (int)$u['id'] || $u['role'] === 'admin')) {
            $pdo->prepare('DELETE FROM loans WHERE id = ?')->execute([$id]);
            flash('success', "Pengajuan {$loan['loan_code']} dibatalkan");
        } elseif ($u['role'] === 'admin') {
            if ($act === 'approve' && $loan['status'] === 'menunggu') {
                $dst = $pdo->prepare('SELECT available_stock FROM devices WHERE id = ?');
                $dst->execute([$loan['device_id']]);
                $avail = (int)$dst->fetchColumn();
                if ($avail < (int)$loan['qty']) {
                    flash('error', 'Stok tersedia tidak cukup untuk menyetujui peminjaman ini');
                } else {
                    $pdo->beginTransaction();
                    try {
                        $pdo->prepare('UPDATE devices SET available_stock = available_stock - ? WHERE id = ?')->execute([$loan['qty'], $loan['device_id']]);
                        $pdo->prepare("UPDATE loans SET status = 'disetujui', admin_note = ? WHERE id = ?")->execute([$note !== '' ? $note : 'Disetujui dan diserahkan oleh Admin TI', $id]);
                        $pdo->commit();
                        flash('success', "Peminjaman {$loan['loan_code']} disetujui dan stok diperbarui");
                    } catch (Throwable $ex) {
                        $pdo->rollBack();
                        flash('error', 'Gagal memproses persetujuan peminjaman');
                    }
                }
            } elseif ($act === 'reject' && $loan['status'] === 'menunggu') {
                $pdo->prepare("UPDATE loans SET status = 'ditolak', admin_note = ? WHERE id = ?")->execute([$note !== '' ? $note : 'Pengajuan tidak disetujui Admin TI', $id]);
                flash('success', "Peminjaman {$loan['loan_code']} ditolak");
            } elseif ($act === 'return' && $loan['status'] === 'disetujui') {
                $pdo->beginTransaction();
                try {
                    $pdo->prepare('UPDATE devices SET available_stock = LEAST(total_stock, available_stock + ?) WHERE id = ?')->execute([$loan['qty'], $loan['device_id']]);
                    $pdo->prepare("UPDATE loans SET status = 'dikembalikan', return_date = ?, admin_note = ? WHERE id = ?")->execute([date('Y-m-d'), $note !== '' ? $note : 'Lengkap, kondisi baik', $id]);
                    $pdo->commit();
                    flash('success', "Pengembalian {$loan['loan_code']} dicatat dan stok dikembalikan");
                } catch (Throwable $ex) {
                    $pdo->rollBack();
                    flash('error', 'Gagal mencatat pengembalian perangkat');
                }
            }
        }
    }
    redirect($returnTo);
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

$exportParams = ['status' => $tab];
if ($q !== '') {
    $exportParams['q'] = $q;
}
$exportHref = 'export_csv.php?' . http_build_query($exportParams);
$colCount = $u['role'] === 'admin' ? 8 : 7;

render_head('Data peminjaman', 'peminjaman', $q);
render_page_head(
    'Data peminjaman',
    $u['role'] === 'admin'
        ? 'Persetujuan pengajuan dan pencatatan pengembalian unit TI Divre III'
        : 'Pantau status pengajuan dan unduh berita acara peminjaman Anda',
    (int)($cnts['semua'] ?? 0) . ' transaksi',
    '<a href="' . e($exportHref) . '" class="btn-secondary">' . ui_icon('download', 'ico') . '<span>Unduh CSV</span></a>' .
    '<a href="ajukan.php" class="btn-primary">' . ui_icon('plus', 'ico') . '<span>Ajukan pinjam</span></a>'
);
?>

<section class="card">
  <div class="tabs-head-row">
    <div class="tabs-wrap">
      <a class="tab-link <?= $tab === 'semua' ? 'active' : '' ?>" href="peminjaman.php?status=semua">
        <span>Semua</span><span class="tab-cnt mono"><?= (int)($cnts['semua'] ?? 0) ?></span>
      </a>
      <a class="tab-link <?= $tab === 'menunggu' ? 'active' : '' ?>" href="peminjaman.php?status=menunggu">
        <span>Menunggu</span><span class="tab-cnt mono"><?= (int)($cnts['menunggu'] ?? 0) ?></span>
      </a>
      <a class="tab-link <?= $tab === 'dipinjam' ? 'active' : '' ?>" href="peminjaman.php?status=dipinjam">
        <span>Dipinjam</span><span class="tab-cnt mono"><?= (int)($cnts['dipinjam'] ?? 0) ?></span>
      </a>
      <a class="tab-link <?= $tab === 'terlambat' ? 'active' : '' ?>" href="peminjaman.php?status=terlambat">
        <span>Terlambat</span><span class="tab-cnt mono <?= (int)($cnts['terlambat'] ?? 0) > 0 ? 'is-err' : '' ?>"><?= (int)($cnts['terlambat'] ?? 0) ?></span>
      </a>
      <a class="tab-link <?= $tab === 'dikembalikan' ? 'active' : '' ?>" href="peminjaman.php?status=dikembalikan">
        <span>Dikembalikan</span><span class="tab-cnt mono"><?= (int)($cnts['dikembalikan'] ?? 0) ?></span>
      </a>
      <a class="tab-link <?= $tab === 'ditolak' ? 'active' : '' ?>" href="peminjaman.php?status=ditolak">
        <span>Ditolak</span><span class="tab-cnt mono"><?= (int)($cnts['ditolak'] ?? 0) ?></span>
      </a>
    </div>

    <div class="inline-search">
      <span class="search-ico"><?= ui_icon('search', 'ico') ?></span>
      <input type="text" id="loanLiveSearch" value="<?= e($q) ?>" placeholder="Saring transaksi" autocomplete="off">
    </div>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Kode</th>
          <th>Perangkat dan keperluan</th>
          <?php if ($u['role'] === 'admin'): ?><th>Peminjam</th><?php endif; ?>
          <th class="num-col">Jumlah</th>
          <th>Pinjam</th>
          <th>Kembali</th>
          <th>Status</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="<?= $colCount ?>" class="empty-state">Tidak ada data peminjaman pada kategori ini</td></tr>
        <?php else: ?>
          <?php foreach ($rows as $r):
              [$lbl, $cls] = loan_badge($r);
              $ov = is_overdue($r);
              $ovDays = overdue_days($r);
              $dueDiff = $calcDueDiff($r);
              $hay = $r['loan_code'] . ' ' . $r['device_name'] . ' ' . $r['device_code'] . ' ' . $r['category'] . ' ' . $r['borrower'] . ' ' . $r['unit_kerja'] . ' ' . $r['purpose'];
              $retPayload = htmlspecialchars(json_encode([
                  'id' => (int)$r['id'],
                  'loan_code' => $r['loan_code'],
                  'device_name' => $r['device_name'],
                  'device_code' => $r['device_code'],
                  'borrower' => $r['borrower'],
                  'qty' => (int)$r['qty'],
                  'return_to' => 'peminjaman.php',
              ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
          ?>
            <tr class="<?= $ov ? 'row-overdue' : '' ?>" data-loan-row data-search="<?= e($hay) ?>">
              <td class="mono nowrap"><?= e($r['loan_code']) ?></td>
              <td>
                <div class="cell-main"><?= e($r['device_name']) ?></div>
                <div class="cell-sub mono"><?= e($r['device_code']) ?></div>
                <div class="cell-note"><?= e($r['purpose']) ?></div>
                <?php if (!empty($r['admin_note'])): ?>
                  <div class="cell-sub">Catatan: <?= e($r['admin_note']) ?></div>
                <?php endif; ?>
              </td>
              <?php if ($u['role'] === 'admin'): ?>
                <td>
                  <div class="cell-main nowrap"><?= e($r['borrower']) ?></div>
                  <div class="cell-sub"><?= e($r['unit_kerja']) ?></div>
                </td>
              <?php endif; ?>
              <td class="mono num-col"><?= (int)$r['qty'] ?></td>
              <td class="mono nowrap"><?= e(fmt_date($r['borrow_date'])) ?></td>
              <td class="mono nowrap">
                <span style="<?= $ov ? 'color:#f38b8e;' : '' ?>"><?= e(fmt_date($r['return_date'] ?: $r['due_date'])) ?></span>
                <?php if ($ov && $ovDays > 0): ?>
                  <div class="due-note-err mono">Terlambat <?= $ovDays ?> hari</div>
                <?php elseif ($r['status'] === 'disetujui' && $dueDiff === 0): ?>
                  <div class="due-note-warn mono">Jatuh tempo hari ini</div>
                <?php elseif ($r['status'] === 'disetujui' && $dueDiff === 1): ?>
                  <div class="due-note-warn mono">Besok</div>
                <?php elseif (!$r['return_date']): ?>
                  <div class="cell-sub">Batas kembali</div>
                <?php endif; ?>
              </td>
              <td><span class="badge <?= $cls ?>"><span class="badge-dot"></span><?= e($lbl) ?></span></td>
              <td>
                <div class="action-group">
                  <a href="cetak_bukti.php?id=<?= (int)$r['id'] ?>" target="_blank" class="btn-secondary btn-sm">
                    <?= ui_icon('pdf', 'ico') ?><span>PDF</span>
                  </a>
                  <?php if ($u['role'] === 'admin' && $r['status'] === 'menunggu'): ?>
                    <form method="post" action="peminjaman.php" style="display:inline-flex;gap:8px;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                      <button name="action" value="approve" class="btn-primary btn-sm">Setujui</button>
                      <button name="action" value="reject" class="btn-danger btn-sm">Tolak</button>
                    </form>
                  <?php elseif ($u['role'] === 'admin' && $r['status'] === 'disetujui'): ?>
                    <button type="button" class="btn-primary btn-sm" onclick='openReturnModal(<?= $retPayload ?>)'>Kembali</button>
                  <?php elseif ($u['role'] !== 'admin' && $r['status'] === 'menunggu'): ?>
                    <form method="post" action="peminjaman.php" style="display:inline-flex;" onsubmit="return confirm('Batalkan pengajuan <?= e($r['loan_code']) ?>?');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                      <button name="action" value="cancel" class="btn-danger btn-sm">Batalkan</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          <tr id="loanNoMatch" hidden>
            <td colspan="<?= $colCount ?>" class="empty-state">Tidak ada transaksi yang cocok dengan kata kunci pencarian</td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<?php if ($u['role'] === 'admin'): ?>
<div class="modal-backdrop" id="returnModal" aria-hidden="true">
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="returnModalTitle">
    <div class="modal-head">
      <h3 id="returnModalTitle">Konfirmasi pengembalian</h3>
      <button type="button" class="modal-close" onclick="closeModal('returnModal')" aria-label="Tutup">&times;</button>
    </div>
    <form method="post" action="peminjaman.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="return">
      <input type="hidden" name="id" id="retLoanId" value="">
      <input type="hidden" name="return_to" id="retReturnTo" value="peminjaman.php">

      <div class="quick-device-pill">
        <div>
          <div id="retDeviceName" class="cell-main"></div>
          <div id="retLoanMeta" class="cell-sub mono"></div>
        </div>
        <span id="retLoanCode" class="badge badge-info mono"></span>
      </div>

      <div class="form-group">
        <label for="retNote">Kondisi saat dikembalikan</label>
        <input type="text" id="retNote" name="admin_note" class="form-control" value="Lengkap, kondisi baik" placeholder="Catat kondisi perangkat atau pilih di bawah">
        <div class="preset-row" data-purpose-group data-target="#retNote">
          <button type="button" class="preset-chip active" data-purpose-val="Lengkap, kondisi baik">Lengkap, kondisi baik</button>
          <button type="button" class="preset-chip" data-purpose-val="Charger/kabel perlu dicek">Charger/kabel perlu dicek</button>
          <button type="button" class="preset-chip" data-purpose-val="Ada goresan ringan">Ada goresan ringan</button>
        </div>
      </div>

      <div class="form-foot">
        <button type="button" class="btn-secondary" onclick="closeModal('returnModal')">Batal</button>
        <button type="submit" class="btn-primary">Konfirmasi kembali</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php render_foot();
