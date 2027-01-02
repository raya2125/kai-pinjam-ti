<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/gsheet.php';
$u = require_login();
$pdo = db();

$devices = $pdo->query('SELECT * FROM devices WHERE available_stock > 0 ORDER BY name ASC')->fetchAll();
$selectedId = (int)($_GET['device_id'] ?? $_POST['device_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!check_csrf()) {
        flash('error', 'Token keamanan tidak valid');
        redirect('ajukan.php');
    }
    $devId = (int)($_POST['device_id'] ?? 0);
    $qty = (int)($_POST['qty'] ?? 1);
    $bDate = trim((string)($_POST['borrow_date'] ?? date('Y-m-d')));
    $dDate = trim((string)($_POST['due_date'] ?? ''));
    $purpose = trim((string)($_POST['purpose'] ?? ''));

    $validDate = static function (string $val): bool {
        if ($val === '') {
            return false;
        }
        $dt = DateTime::createFromFormat('Y-m-d', $val);
        return $dt !== false && $dt->format('Y-m-d') === $val;
    };

    $backUrl = $devId > 0 ? 'ajukan.php?device_id=' . $devId : 'ajukan.php';

    $st = $pdo->prepare('SELECT * FROM devices WHERE id = ? LIMIT 1');
    $st->execute([$devId]);
    $dev = $st->fetch();

    if (!$dev) {
        flash('error', 'Pilih perangkat TI yang valid sebelum mengajukan');
        redirect('ajukan.php');
    }
    if ($qty < 1) {
        flash('error', 'Jumlah unit yang dipinjam minimal 1');
        redirect($backUrl);
    }
    if ($qty > (int)$dev['available_stock']) {
        flash('error', "Stok {$dev['name']} tersisa {$dev['available_stock']} unit");
        redirect($backUrl);
    }
    if (!$validDate($bDate) || !$validDate($dDate)) {
        flash('error', 'Format tanggal pinjam atau tanggal kembali tidak valid');
        redirect($backUrl);
    }
    if (strtotime($dDate) < strtotime($bDate)) {
        flash('error', 'Tanggal kembali harus sama atau setelah tanggal pinjam');
        redirect($backUrl);
    }
    if ($purpose === '') {
        flash('error', 'Keperluan peminjaman wajib diisi');
        redirect($backUrl);
    }

    $next = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) + 1 FROM loans')->fetchColumn();
    $code = sprintf('PIN-%s-%04d', date('Y'), $next);
    $photoBefore = null;
    try {
        $photoBefore = save_condition_photo($_FILES['photo_before'] ?? null, 'sebelum');
    } catch (Throwable $ex) {
        flash('error', $ex->getMessage());
        redirect($backUrl);
    }
    $pdo->prepare('INSERT INTO loans (loan_code, user_id, device_id, qty, borrow_date, due_date, purpose, status, photo_before) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$code, $u['id'], $devId, $qty, $bDate, $dDate, $purpose, 'menunggu', $photoBefore]);
    sync_loan_to_gsheet((int)$pdo->lastInsertId(), 'upsert');

    $msg = "Pengajuan {$code} terkirim dan menunggu persetujuan Admin TI";
    if ($photoBefore !== null) {
        $msg .= ' (dengan foto kondisi sebelum dipinjam)';
    }
    flash('success', $msg);
    redirect('peminjaman.php');
}

$todayStr = date('Y-m-d');
$defaultDueStr = date('Y-m-d', strtotime('+3 days'));
$selectedMax = 999;
foreach ($devices as $d) {
    if ((int)$d['id'] === $selectedId) {
        $selectedMax = (int)$d['available_stock'];
        break;
    }
}

render_head('Ajukan pinjam', 'ajukan');
render_page_head(
    'Ajukan peminjaman',
    'Pilih perangkat dan durasi peminjaman, lalu kirim pengajuan'
);
?>

<div class="form-split">
  <section class="card">
    <div class="card-head">
      <div>
        <h2 class="card-title">Formulir peminjaman</h2>
        <p class="card-sub">Atas nama <?= e($u['name']) ?>, <?= e($u['unit_kerja']) ?></p>
      </div>
    </div>

    <?php if (!$devices): ?>
      <div class="empty-state">
        <div>Seluruh unit perangkat sedang dipinjam saat ini</div>
        <div style="margin-top:16px;">
          <a href="katalog.php" class="btn-secondary btn-sm">Lihat katalog</a>
        </div>
      </div>
    <?php else: ?>
      <form method="post" action="ajukan.php" id="ajukanForm" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="form-error" id="ajukanFormError" role="alert" hidden></div>

        <div class="form-grid">
          <div class="form-group">
            <label for="ajukanDeviceSelect">Perangkat TI</label>
            <select name="device_id" id="ajukanDeviceSelect" class="form-control" required>
              <option value="">Pilih perangkat</option>
              <?php foreach ($devices as $d): ?>
                <option value="<?= (int)$d['id'] ?>" data-max="<?= (int)$d['available_stock'] ?>" <?= $selectedId === (int)$d['id'] ? 'selected' : '' ?>>
                  <?= e($d['name']) ?> (<?= (int)$d['available_stock'] ?> tersedia)
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label for="ajukanQtyInput">Jumlah unit</label>
            <div class="stepper" data-stepper>
              <button type="button" class="stepper-btn" data-step="-1" aria-label="Kurangi">-</button>
              <input type="number" id="ajukanQtyInput" name="qty" class="mono" min="1" max="<?= $selectedMax ?>" value="1" required>
              <button type="button" class="stepper-btn" data-step="1" aria-label="Tambah">+</button>
            </div>
          </div>

          <div class="form-group">
            <label for="borrowDate">Tanggal pinjam</label>
            <input type="date" id="borrowDate" name="borrow_date" class="form-control mono" value="<?= e($todayStr) ?>" required>
          </div>

          <div class="form-group">
            <label for="dueDate">Rencana kembali</label>
            <input type="date" id="dueDate" name="due_date" class="form-control mono" min="<?= e($todayStr) ?>" value="<?= e($defaultDueStr) ?>" required>
          </div>
        </div>

        <div class="form-group">
          <label>Durasi cepat</label>
          <div class="preset-row" data-duration-group data-start="#borrowDate" data-end="#dueDate" data-output="#ajukanDuration" data-due-preview="#ajukanDuePreview">
            <button type="button" class="preset-chip" data-days="1">1 hari</button>
            <button type="button" class="preset-chip active" data-days="3">3 hari</button>
            <button type="button" class="preset-chip" data-days="7">7 hari</button>
            <button type="button" class="preset-chip" data-days="14">14 hari</button>
          </div>
          <div class="duration-meta">
            <span id="ajukanDuration" class="duration-readout mono">Durasi: 3 hari</span>
            <span id="ajukanDuePreview" class="due-preview mono">Kembali <?= e(fmt_date($defaultDueStr)) ?></span>
          </div>
        </div>

        <div class="form-group">
          <label for="purposeInput">Keperluan dinas</label>
          <textarea id="purposeInput" name="purpose" rows="3" class="form-control" placeholder="Tulis keperluan dinas atau pilih contoh di bawah" required></textarea>
          <div class="preset-row" data-purpose-group data-target="#purposeInput">
            <button type="button" class="preset-chip" data-purpose-val="Rapat koordinasi dinas di Kantor Divre III Palembang">Rapat dinas</button>
            <button type="button" class="preset-chip" data-purpose-val="Dukungan posko operasional stasiun">Posko stasiun</button>
            <button type="button" class="preset-chip" data-purpose-val="Inspeksi dan pemeliharaan lapangan">Tugas lapangan</button>
            <button type="button" class="preset-chip" data-purpose-val="Presentasi dan paparan unit kerja">Presentasi</button>
          </div>
        </div>

        <div class="form-group">
          <label for="photoBeforeInput">Foto kondisi sebelum dipinjam <span style="color:var(--text-muted);font-weight:400;">(opsional, JPG/PNG/WEBP, maks. 5 MB)</span></label>
          <input type="file" id="photoBeforeInput" name="photo_before" accept=".jpg,.jpeg,.png,.webp,image/*" class="form-control" onchange="previewPhotoInput(this, 'photoBeforePreview')">
          <div id="photoBeforePreview" style="margin-top:10px;display:none;">
            <img src="" alt="Pratinjau foto sebelum" style="max-height:140px;border-radius:8px;border:1px solid var(--border);object-fit:cover;">
          </div>
        </div>

        <div class="form-foot">
          <a href="katalog.php" class="btn-secondary">Batal</a>
          <button type="submit" class="btn-primary">
            <span>Kirim pengajuan</span>
            <?= ui_icon('arrow-right', 'ico') ?>
          </button>
        </div>
      </form>
    <?php endif; ?>
  </section>

  <div class="form-stack">
    <section class="card">
      <div class="card-head" style="margin-bottom:12px;">
        <h2 class="card-title">Pratinjau perangkat</h2>
      </div>
      <div id="devicePreviewBox"></div>
    </section>

    <section class="card">
      <div class="card-head" style="margin-bottom:12px;">
        <h2 class="card-title">Ketentuan peminjaman</h2>
      </div>
      <ul class="rules-list">
        <li>Pengambilan perangkat dilakukan setelah status disetujui Admin TI.</li>
        <li>Peminjam bertanggung jawab atas kelengkapan aksesori seperti pengisi daya dan tas perangkat.</li>
        <li>Unit yang melewati batas tanggal kembali ditandai terlambat secara otomatis.</li>
        <li>Berita acara serah terima dapat dicetak sebagai PDF melalui halaman Data peminjaman.</li>
      </ul>
    </section>
  </div>
</div>

<script>
  window.LOAN_DEVICES = <?= json_encode(array_map(function ($d) {
      return [
          'id' => (int)$d['id'],
          'code' => $d['code'],
          'name' => $d['name'],
          'category' => $d['category'],
          'brand_model' => $d['brand_model'],
          'location' => $d['location'],
          'total_stock' => (int)$d['total_stock'],
          'available_stock' => (int)$d['available_stock'],
          'condition_note' => $d['condition_note'],
      ];
  }, $devices), JSON_UNESCAPED_UNICODE) ?>;
  function previewPhotoInput(input, previewId) {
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
</script>
<?php render_foot();
