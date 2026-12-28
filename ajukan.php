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

    flash('success', "Pengajuan {$code} berhasil dikirim dan menunggu persetujuan Admin TI.");
    redirect('peminjaman.php');
}

render_head('Ajukan Pinjam', 'ajukan');
render_hero(
    'Formulir Pengajuan',
    'Ajukan Peminjaman Perangkat TI',
    'Pilih perangkat dari inventaris tersedia, tentukan durasi pinjam, dan tuliskan keperluan dinas Anda.'
);
?>

<div class="form-layout-2">
  <section class="card">
    <div class="card-head">
      <div>
        <h2 class="card-title">Detail Pengajuan Peminjaman</h2>
        <p class="card-sub">Pengajuan akan diteruskan langsung ke Admin TI Divre III Palembang</p>
      </div>
    </div>

    <form method="post" action="ajukan.php">
      <?= csrf_field() ?>
      <div class="form-group">
        <label for="ajukanDeviceSelect">Perangkat TI yang Dipinjam</label>
        <select name="device_id" id="ajukanDeviceSelect" class="form-control" required>
          <option value="">-- Pilih perangkat tersedia --</option>
          <?php foreach ($devices as $d): ?>
            <option value="<?= (int)$d['id'] ?>" <?= $selectedId === (int)$d['id'] ? 'selected' : '' ?>>
              <?= e($d['code']) ?> &mdash; <?= e($d['name']) ?> (<?= (int)$d['available_stock'] ?> unit tersedia)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-grid">
        <div class="form-group">
          <label for="ajukanQtyInput">Jumlah Unit</label>
          <input type="number" id="ajukanQtyInput" name="qty" class="form-control" min="1" value="1" required>
        </div>
        <div class="form-group">
          <label>Unit Kerja Peminjam</label>
          <input type="text" class="form-control" value="<?= e($u['unit_kerja']) ?>" readonly style="background:var(--bg);color:var(--text-2);">
        </div>
        <div class="form-group">
          <label for="borrowDate">Tanggal Pinjam</label>
          <input type="date" id="borrowDate" name="borrow_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="form-group">
          <label for="dueDate">Rencana Tanggal Kembali</label>
          <input type="date" id="dueDate" name="due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+3 days')) ?>" required>
        </div>
      </div>

      <div class="form-group">
        <label for="purposeInput">Keperluan Dinas / Lokasi Penggunaan</label>
        <textarea id="purposeInput" name="purpose" rows="4" class="form-control" placeholder="Contoh: Rapat koordinasi operasional angkutan di Stasiun Prabumulih..." required></textarea>
      </div>

      <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:8px;">
        <a href="katalog.php" class="btn-outline">Batal</a>
        <button type="submit" class="btn-cta">
          <span>Kirim Pengajuan</span>
          <?= ui_icon('arrow-right', 'ico-sm') ?>
        </button>
      </div>
    </form>
  </section>

  <div style="display:flex;flex-direction:column;gap:16px;">
    <section class="preview-device-box">
      <div style="display:flex;align-items:center;gap:8px;font-size:13px;font-weight:800;color:var(--kai-navy);margin-bottom:10px;">
        <?= ui_icon('box', 'ico-sm') ?>
        <span>Pratinjau Perangkat Dipilih</span>
      </div>
      <div id="devicePreviewBox"></div>
    </section>

    <section class="card" style="margin-bottom:0;">
      <div style="font-size:14px;font-weight:800;color:var(--kai-navy);margin-bottom:10px;">Ketentuan Peminjaman TI</div>
      <ul style="margin:0;padding-left:18px;font-size:12.5px;color:var(--text-2);line-height:1.75;">
        <li>Pengambilan unit dilakukan setelah status disetujui oleh Admin TI.</li>
        <li>Peminjam wajib menjaga kelengkapan aksesoris (charger, kabel, tas).</li>
        <li>Pengembalian melebihi batas tanggal akan otomatis ditandai <strong>Terlambat</strong>.</li>
        <li>Bukti serah terima resmi dapat dicetak dalam format <strong>PDF</strong> di menu Data Peminjaman.</li>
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
