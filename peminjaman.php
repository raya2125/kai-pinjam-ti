<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/gsheet.php';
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
            sync_loan_to_gsheet($id, 'delete', (string)$loan['loan_code']);
            flash('success', "Pengajuan {$loan['loan_code']} dibatalkan");
        } elseif ($act === 'return' && $loan['status'] === 'disetujui' && ($u['role'] === 'admin' || (int)$loan['user_id'] === (int)$u['id'])) {
            $photoAfter = null;
            try {
                $photoAfter = save_condition_photo($_FILES['photo_after'] ?? null, 'sesudah');
            } catch (Throwable $ex) {
                flash('error', $ex->getMessage());
                redirect($returnTo);
            }
            if ($u['role'] === 'admin') {
                $pdo->beginTransaction();
                try {
                    $pdo->prepare('UPDATE devices SET available_stock = LEAST(total_stock, available_stock + ?) WHERE id = ?')->execute([$loan['qty'], $loan['device_id']]);
                    if ($photoAfter !== null) {
                        if (!empty($loan['photo_after'])) {
                            $oldPath = __DIR__ . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, (string)$loan['photo_after']), DIRECTORY_SEPARATOR);
                            if (is_file($oldPath)) {
                                @unlink($oldPath);
                            }
                        }
                        $pdo->prepare("UPDATE loans SET status = 'dikembalikan', return_date = ?, admin_note = ?, photo_after = ? WHERE id = ?")->execute([date('Y-m-d'), $note !== '' ? $note : 'Lengkap, kondisi baik', $photoAfter, $id]);
                    } else {
                        $pdo->prepare("UPDATE loans SET status = 'dikembalikan', return_date = ?, admin_note = ? WHERE id = ?")->execute([date('Y-m-d'), $note !== '' ? $note : 'Lengkap, kondisi baik', $id]);
                    }
                    $pdo->commit();
                    sync_loan_to_gsheet($id, 'upsert');
                    $msg = "Pengembalian {$loan['loan_code']} dikonfirmasi dan stok dikembalikan";
                    if ($photoAfter !== null) {
                        $msg .= ' (dengan foto kondisi sesudah dipinjam)';
                    }
                    flash('success', $msg);
                } catch (Throwable $ex) {
                    $pdo->rollBack();
                    flash('error', 'Gagal mencatat pengembalian perangkat');
                }
            } else {
                try {
                    $reqNote = $note !== '' ? $note : 'Pegawai mengajukan pengembalian, menunggu konfirmasi Admin TI';
                    if ($photoAfter !== null) {
                        if (!empty($loan['photo_after'])) {
                            $oldPath = __DIR__ . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, (string)$loan['photo_after']), DIRECTORY_SEPARATOR);
                            if (is_file($oldPath)) {
                                @unlink($oldPath);
                            }
                        }
                        $pdo->prepare("UPDATE loans SET status = 'menunggu_konfirmasi', admin_note = ?, photo_after = ? WHERE id = ?")->execute([$reqNote, $photoAfter, $id]);
                    } else {
                        $pdo->prepare("UPDATE loans SET status = 'menunggu_konfirmasi', admin_note = ? WHERE id = ?")->execute([$reqNote, $id]);
                    }
                    sync_loan_to_gsheet($id, 'upsert');
                    $msg = "Pengembalian {$loan['loan_code']} dikirim dan menunggu konfirmasi Admin TI";
                    if ($photoAfter !== null) {
                        $msg .= ' (dengan foto kondisi sesudah dipinjam)';
                    }
                    flash('success', $msg);
                } catch (Throwable $ex) {
                    flash('error', 'Gagal mengirim pengajuan pengembalian perangkat');
                }
            }
        } elseif ($act === 'confirm_return' && $loan['status'] === 'menunggu_konfirmasi' && $u['role'] === 'admin') {
            $pdo->beginTransaction();
            try {
                $finalNote = $note !== '' ? $note : (!empty($loan['admin_note']) ? (string)$loan['admin_note'] : 'Pengembalian dikonfirmasi Admin TI');
                $pdo->prepare('UPDATE devices SET available_stock = LEAST(total_stock, available_stock + ?) WHERE id = ?')->execute([$loan['qty'], $loan['device_id']]);
                $pdo->prepare("UPDATE loans SET status = 'dikembalikan', return_date = ?, admin_note = ? WHERE id = ?")->execute([date('Y-m-d'), $finalNote, $id]);
                $pdo->commit();
                sync_loan_to_gsheet($id, 'upsert');
                flash('success', "Pengembalian {$loan['loan_code']} dikonfirmasi dan stok dikembalikan");
            } catch (Throwable $ex) {
                $pdo->rollBack();
                flash('error', 'Gagal mengkonfirmasi pengembalian perangkat');
            }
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
                        sync_loan_to_gsheet($id, 'upsert');
                        flash('success', "Peminjaman {$loan['loan_code']} disetujui dan stok diperbarui");
                    } catch (Throwable $ex) {
                        $pdo->rollBack();
                        flash('error', 'Gagal memproses persetujuan peminjaman');
                    }
                }
            } elseif ($act === 'reject' && $loan['status'] === 'menunggu') {
                $pdo->prepare("UPDATE loans SET status = 'ditolak', admin_note = ? WHERE id = ?")->execute([$note !== '' ? $note : 'Pengajuan tidak disetujui Admin TI', $id]);
                sync_loan_to_gsheet($id, 'upsert');
                flash('success', "Peminjaman {$loan['loan_code']} ditolak");
            }
        }
        if ($act === 'upload_photo' && ($u['role'] === 'admin' || (int)$loan['user_id'] === (int)$u['id'])) {
            $phase = ($_POST['phase'] ?? '') === 'sesudah' ? 'sesudah' : 'sebelum';
            $col = $phase === 'sesudah' ? 'photo_after' : 'photo_before';
            try {
                $path = save_condition_photo($_FILES['photo'] ?? null, $phase);
                if ($path === null) {
                    flash('error', 'Pilih file foto terlebih dahulu.');
                } else {
                    if (!empty($loan[$col])) {
                        $oldPath = __DIR__ . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, (string)$loan[$col]), DIRECTORY_SEPARATOR);
                        if (is_file($oldPath)) {
                            @unlink($oldPath);
                        }
                    }
                    $pdo->prepare("UPDATE loans SET {$col} = ? WHERE id = ?")->execute([$path, $id]);
                    flash('success', "Foto kondisi {$phase} dipinjam untuk {$loan['loan_code']} berhasil diunggah.");
                }
            } catch (Throwable $ex) {
                flash('error', $ex->getMessage());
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

$colCount = $u['role'] === 'admin' ? 9 : 8;

render_head('Data peminjaman', 'peminjaman', $q);
render_page_head(
    'Data peminjaman',
    $u['role'] === 'admin'
        ? 'Persetujuan pengajuan dan pencatatan pengembalian unit TI Divre III'
        : 'Pantau status pengajuan dan unduh berita acara peminjaman Anda',
    (int)($cnts['semua'] ?? 0) . ' transaksi',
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
          <th>Foto kondisi</th>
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
              <td>
                <div style="display:flex;gap:6px;align-items:center;">
                  <?php if (!empty($r['photo_before'])): ?>
                    <img src="<?= e($r['photo_before']) ?>" alt="Foto sebelum" title="Sebelum dipinjam — klik untuk perbesar"
                         style="width:36px;height:36px;border-radius:6px;object-fit:cover;border:1px solid var(--border);cursor:zoom-in;"
                         onclick="openPhotoLightbox('<?= e($r['photo_before']) ?>', 'Sebelum dipinjam — <?= e($r['loan_code']) ?>')">
                  <?php else: ?>
                    <button type="button" class="btn-secondary btn-sm" style="height:36px;padding:0 7px;font-size:11px;opacity:.8;"
                            title="Unggah foto sebelum dipinjam"
                            onclick="openUploadPhotoModal(<?= (int)$r['id'] ?>, '<?= e($r['loan_code']) ?>', 'sebelum')">+ Awal</button>
                  <?php endif; ?>
                  <?php if (!empty($r['photo_after'])): ?>
                    <img src="<?= e($r['photo_after']) ?>" alt="Foto sesudah" title="Sesudah dipinjam — klik untuk perbesar"
                         style="width:36px;height:36px;border-radius:6px;object-fit:cover;border:1px solid var(--border);cursor:zoom-in;"
                         onclick="openPhotoLightbox('<?= e($r['photo_after']) ?>', 'Sesudah dipinjam — <?= e($r['loan_code']) ?>')">
                  <?php else: ?>
                    <button type="button" class="btn-secondary btn-sm" style="height:36px;padding:0 7px;font-size:11px;opacity:.8;"
                            title="Unggah foto sesudah dipinjam"
                            onclick="openUploadPhotoModal(<?= (int)$r['id'] ?>, '<?= e($r['loan_code']) ?>', 'sesudah')">+ Akhir</button>
                  <?php endif; ?>
                </div>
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
                  <?php elseif ($u['role'] === 'admin' && $r['status'] === 'menunggu_konfirmasi'): ?>
                    <form method="post" action="peminjaman.php" style="display:inline-flex;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                      <button name="action" value="confirm_return" class="btn-primary btn-sm">Konfirmasi kembali</button>
                    </form>
                  <?php elseif ($r['status'] === 'disetujui' && ($u['role'] === 'admin' || (int)$r['user_id'] === (int)$u['id'])): ?>
                    <button type="button" class="btn-primary btn-sm" onclick='openReturnModal(<?= $retPayload ?>)'>Mengembalikan</button>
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

<div class="modal-backdrop" id="returnModal" aria-hidden="true">
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="returnModalTitle">
    <div class="modal-head">
      <h3 id="returnModalTitle">Konfirmasi pengembalian</h3>
      <button type="button" class="modal-close" onclick="closeModal('returnModal')" aria-label="Tutup">&times;</button>
    </div>
    <form method="post" action="peminjaman.php" enctype="multipart/form-data">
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

      <div class="form-group">
        <label for="retPhotoAfter">Foto kondisi sesudah dipinjam <span style="color:var(--text-muted);font-weight:400;">(opsional, maks. 5 MB)</span></label>
        <input type="file" id="retPhotoAfter" name="photo_after" accept=".jpg,.jpeg,.png,.webp,image/*" class="form-control" onchange="previewReturnPhoto(this, 'retPhotoPreview')">
        <div id="retPhotoPreview" style="margin-top:8px;display:none;">
          <img src="" alt="Pratinjau foto sesudah" style="max-height:120px;border-radius:8px;border:1px solid var(--border);object-fit:cover;">
        </div>
      </div>

      <div class="form-foot">
        <button type="button" class="btn-secondary" onclick="closeModal('returnModal')">Batal</button>
        <button type="submit" class="btn-primary">Konfirmasi kembali</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-backdrop" id="uploadPhotoModal" aria-hidden="true">
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="uploadPhotoTitle">
    <div class="modal-head">
      <h3 id="uploadPhotoTitle">Unggah foto kondisi barang</h3>
      <button type="button" class="modal-close" onclick="closeModal('uploadPhotoModal')" aria-label="Tutup">&times;</button>
    </div>
    <form method="post" action="peminjaman.php" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="upload_photo">
      <input type="hidden" name="id" id="upLoanId" value="">
      <input type="hidden" name="phase" id="upPhase" value="sebelum">
      <div class="form-group">
        <label for="upPhotoInput">Pilih foto kondisi <span id="upPhaseLabel">sebelum dipinjam</span> (JPG/PNG/WEBP, maks. 5 MB)</label>
        <input type="file" id="upPhotoInput" name="photo" accept=".jpg,.jpeg,.png,.webp,image/*" class="form-control" required onchange="previewReturnPhoto(this, 'upPhotoPreview')">
        <div id="upPhotoPreview" style="margin-top:10px;display:none;">
          <img src="" alt="Pratinjau" style="max-height:160px;border-radius:8px;border:1px solid var(--border);object-fit:cover;">
        </div>
      </div>
      <div class="form-foot">
        <button type="button" class="btn-secondary" onclick="closeModal('uploadPhotoModal')">Batal</button>
        <button type="submit" class="btn-primary">Unggah foto</button>
      </div>
    </form>
  </div>
</div>

<div id="photoLightbox" onclick="if (event.target === this) closePhotoLightbox();" style="position:fixed;inset:0;background:rgba(9,11,16,.88);display:none;align-items:center;justify-content:center;padding:24px;z-index:9999;">
  <button type="button" onclick="closePhotoLightbox()" aria-label="Tutup" style="position:fixed;top:18px;right:22px;width:38px;height:38px;border:none;border-radius:50%;background:rgba(255,255,255,.14);color:#fff;font-size:24px;line-height:1;cursor:pointer;">&times;</button>
  <div style="text-align:center;max-width:92vw;max-height:90vh;">
    <img id="photoLightboxImg" src="" alt="Foto kondisi" style="max-width:92vw;max-height:82vh;border-radius:10px;box-shadow:0 20px 50px rgba(0,0,0,.5);">
    <div id="photoLightboxCap" style="margin-top:10px;color:#e2e8f0;font-size:13px;"></div>
  </div>
</div>

<script>
  function previewReturnPhoto(input, previewId) {
    const wrap = document.getElementById(previewId);
    if (!wrap) return;
    const img = wrap.querySelector('img');
    if (input.files && input.files[0]) {
      const url = URL.createObjectURL(input.files[0]);
      img.src = url;
      img.onload = () => URL.revokeObjectURL(url);
      wrap.style.display = 'block';
    } else {
      img.src = '';
      wrap.style.display = 'none';
    }
  }
  function openUploadPhotoModal(id, code, phase) {
    document.getElementById('upLoanId').value = id;
    document.getElementById('upPhase').value = phase;
    document.getElementById('uploadPhotoTitle').textContent = 'Unggah foto (' + code + ')';
    document.getElementById('upPhaseLabel').textContent = phase === 'sesudah' ? 'sesudah dipinjam' : 'sebelum dipinjam';
    const inp = document.getElementById('upPhotoInput');
    if (inp) inp.value = '';
    const prev = document.getElementById('upPhotoPreview');
    if (prev) prev.style.display = 'none';
    openModal('uploadPhotoModal');
  }
  function openPhotoLightbox(src, caption) {
    const box = document.getElementById('photoLightbox');
    document.getElementById('photoLightboxImg').src = src;
    document.getElementById('photoLightboxCap').textContent = caption || '';
    box.style.display = 'flex';
  }
  function closePhotoLightbox() {
    const box = document.getElementById('photoLightbox');
    box.style.display = 'none';
    document.getElementById('photoLightboxImg').src = '';
  }
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closePhotoLightbox();
  });
</script>

<?php render_foot();
