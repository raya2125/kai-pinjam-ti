<?php
require_once __DIR__ . '/includes/layout.php';
$u = require_login();
$pdo = db();

$devices = $pdo->query('SELECT * FROM devices WHERE available_stock > 0 ORDER BY name ASC')->fetchAll();
$selectedId = (int)($_GET['device_id'] ?? $_POST['device_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!check_csrf()) {
        flash('error', 'Token keamanan tidak valid.');
        redirect('ajukan.php');
    }
    $devId = (int)($_POST['device_id'] ?? 0);
    $qty = max(1, (int)($_POST['qty'] ?? 1));
    $bDate = trim((string)($_POST['borrow_date'] ?? date('Y-m-d')));
    $dDate = trim((string)($_POST['due_date'] ?? ''));
    $purpose = trim((string)($_POST['purpose'] ?? ''));

    $st = $pdo->prepare('SELECT * FROM devices WHERE id = ? LIMIT 1');
    $st->execute([$devId]);
    $dev = $st->fetch();

    if (!$dev || $qty > (int)$dev['available_stock']) {
        flash('error', 'Stok perangkat tidak mencukupi untuk jumlah yang diminta.');
        redirect('ajukan.php');
    }
    if ($dDate === '' || strtotime($dDate) < strtotime($bDate)) {
        flash('error', 'Tanggal pengembalian harus sama atau setelah tanggal pinjam.');
        redirect('ajukan.php');
    }
    if ($purpose === '') {
        flash('error', 'Keperluan peminjaman wajib diisi.');
        redirect('ajukan.php');
    }

    $next = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) + 1 FROM loans')->fetchColumn();
    $code = sprintf('PIN-%s-%04d', date('Y'), $next);
    $pdo->prepare('INSERT INTO loans (loan_code, user_id, device_id, qty, borrow_date, due_date, purpose, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$code, $u['id'], $devId, $qty, $bDate, $dDate, $purpose, 'menunggu']);

    flash('success', "Pengajuan {$code} terkirim dan menunggu persetujuan Admin TI.");
    redirect('peminjaman.php');
}

render_head('Ajukan pinjam', 'ajukan');
render_page_head(
    'Ajukan peminjaman',
    'Pilih perangkat, pilih durasi, lalu kirim pengajuan dalam satu langkah'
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

    <form method="post" action="ajukan.php">
      <?= csrf_field() ?>
      <div class="form-grid">
        <div class="form-group">
          <label for="ajukanDeviceSelect">Perangkat TI</label>
          <select name="device_id" id="ajukanDeviceSelect" class="form-control" required>
            <option value="">Pilih perangkat</option>
            <?php foreach ($devices as $d): ?>
              <option value="<?= (int)$d['id'] ?>" <?= $selectedId === (int)$d['id'] ? 'selected' : '' ?>>
                <?= e($d['name']) ?> (<?= (int)$d['available_stock'] ?> tersedia)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="ajukanQtyInput">Jumlah unit</label>
          <div class="stepper" data-stepper>
            <button type="button" class="stepper-btn" data-step="-1" aria-label="Kurangi">-</button>
            <input type="number" id="ajukanQtyInput" name="qty" class="mono" min="1" value="1" required>
            <button type="button" class="stepper-btn" data-step="1" aria-label="Tambah">+</button>
          </div>
        </div>

        <div class="form-group">
          <label for="borrowDate">Tanggal pinjam</label>
          <input type="date" id="borrowDate" name="borrow_date" class="form-control mono" value="<?= date('Y-m-d') ?>" required>
        </div>

        <div class="form-group">
          <label for="dueDate">Rencana kembali</label>
          <input type="date" id="dueDate" name="due_date" class="form-control mono" value="<?= date('Y-m-d', strtotime('+3 days')) ?>" required>
        </div>
      </div>

      <div class="form-group">
        <label>Durasi cepat</label>
        <div class="preset-row" data-duration-group data-start="#borrowDate" data-end="#dueDate">
          <button type="button" class="preset-chip" data-days="1">1 hari</button>
          <button type="button" class="preset-chip active" data-days="3">3 hari</button>
          <button type="button" class="preset-chip" data-days="7">7 hari</button>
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

      <div class="form-foot">
        <a href="katalog.php" class="btn-secondary">Batal</a>
        <button type="submit" class="btn-primary">
          <span>Kirim pengajuan</span>
          <?= ui_icon('arrow-right', 'ico') ?>
        </button>
      </div>
    </form>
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
        <li>Peminjam bertanggung jawab atas kelengkapan aksesori seperti pengisi daya, kabel, dan tas.</li>
        <li>Unit yang melewati tanggal rencana kembali akan ditandai terlambat secara otomatis.</li>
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
</script>
<?php render_foot();
