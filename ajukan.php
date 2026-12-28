<?php
require_once __DIR__ . '/includes/layout.php';
$u = require_login();
$pdo = db();

$devices = $pdo->query('SELECT * FROM devices WHERE available_stock > 0 ORDER BY name ASC')->fetchAll();
$selectedId = (int)($_GET['device_id'] ?? $_POST['device_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!check_csrf()) {
        flash('error', 'Token tidak valid.');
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
        flash('error', 'Stok perangkat tidak mencukupi.');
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
?>
<div class="page-head">
  <div>
    <h1>Ajukan peminjaman perangkat</h1>
    <p>Isi form untuk mengajukan peminjaman perangkat TI kepada Admin</p>
  </div>
</div>

<section class="card" style="max-width:720px;">
  <form method="post" action="ajukan.php">
    <?= csrf_field() ?>
    <div class="form-group">
      <label>Pilih perangkat</label>
      <select name="device_id" class="form-control" required>
        <option value="">-- Pilih perangkat tersedia --</option>
        <?php foreach ($devices as $d): ?>
          <option value="<?= (int)$d['id'] ?>" <?= $selectedId === (int)$d['id'] ? 'selected' : '' ?>>
            <?= e($d['code']) ?> - <?= e($d['name']) ?> (<?= (int)$d['available_stock'] ?> tersedia)
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-grid">
      <div class="form-group">
        <label>Jumlah unit</label>
        <input type="number" name="qty" class="form-control" min="1" value="1" required>
      </div>
      <div class="form-group">
        <label>Tanggal pinjam</label>
        <input type="date" name="borrow_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
      </div>
      <div class="form-group">
        <label>Rencana tanggal kembali</label>
        <input type="date" name="due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+3 days')) ?>" required>
      </div>
    </div>

    <div class="form-group">
      <label>Keperluan peminjaman</label>
      <textarea name="purpose" rows="3" class="form-control" placeholder="Contoh: Rapat koordinasi di Stasiun Prabumulih" required></textarea>
    </div>

    <div style="display:flex;gap:8px;justify-content:flex-end;">
      <a href="katalog.php" class="btn-outline">Batal</a>
      <button type="submit" class="btn-cta">Kirim pengajuan</button>
    </div>
  </form>
</section>
<?php render_foot();
