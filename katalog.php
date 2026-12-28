<?php
require_once __DIR__ . '/includes/layout.php';
$u = require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $u['role'] === 'admin') {
    if (!check_csrf()) {
        flash('error', 'Token tidak valid.');
        redirect('katalog.php');
    }
    $act = $_POST['action'] ?? '';
    if ($act === 'add') {
        $code = strtoupper(trim((string)($_POST['code'] ?? '')));
        $name = trim((string)($_POST['name'] ?? ''));
        $cat = trim((string)($_POST['category'] ?? ''));
        $brand = trim((string)($_POST['brand_model'] ?? ''));
        $loc = trim((string)($_POST['location'] ?? ''));
        $qty = max(1, (int)($_POST['total_stock'] ?? 1));
        $cond = trim((string)($_POST['condition_note'] ?? 'Baik'));
        try {
            $pdo->prepare('INSERT INTO devices (code, name, category, brand_model, location, total_stock, available_stock, condition_note) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$code, $name, $cat, $brand, $loc, $qty, $qty, $cond]);
            flash('success', "Perangkat {$code} berhasil ditambahkan.");
        } catch (PDOException $e) {
            flash('error', 'Gagal menambah perangkat. Pastikan kode unik.');
        }
        redirect('katalog.php');
    }
    if ($act === 'delete') {
        $pdo->prepare('DELETE FROM devices WHERE id = ?')->execute([(int)$_POST['id']]);
        flash('success', 'Perangkat dihapus.');
        redirect('katalog.php');
    }
}

$devices = $pdo->query('SELECT * FROM devices ORDER BY name ASC')->fetchAll();
render_head('Katalog Perangkat', 'katalog');
?>
<div class="page-head">
  <div>
    <h1>Katalog perangkat TI</h1>
    <p>Daftar perangkat yang dapat dipinjam beserta ketersediaan stok</p>
  </div>
  <a href="ajukan.php" class="btn-cta">Ajukan pinjam</a>
</div>

<?php if ($u['role'] === 'admin'): ?>
<section class="card">
  <div class="card-head">
    <h2 class="card-title">Tambah perangkat baru</h2>
  </div>
  <form method="post" action="katalog.php">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add">
    <div class="form-grid">
      <div class="form-group">
        <label>Kode barang</label>
        <input name="code" class="form-control" placeholder="PJM-LPT-002" required>
      </div>
      <div class="form-group">
        <label>Nama perangkat</label>
        <input name="name" class="form-control" placeholder="Laptop Cadangan" required>
      </div>
      <div class="form-group">
        <label>Kategori</label>
        <input name="category" class="form-control" placeholder="Laptop / Proyektor / Jaringan" required>
      </div>
      <div class="form-group">
        <label>Merek / model</label>
        <input name="brand_model" class="form-control" placeholder="Lenovo ThinkPad" required>
      </div>
      <div class="form-group">
        <label>Lokasi penyimpanan</label>
        <input name="location" class="form-control" placeholder="Kantor Divre III Palembang" required>
      </div>
      <div class="form-group">
        <label>Jumlah stok</label>
        <input type="number" name="total_stock" class="form-control" min="1" value="1" required>
      </div>
    </div>
    <div class="form-group">
      <label>Catatan kondisi</label>
      <input name="condition_note" class="form-control" value="Baik, siap pakai">
    </div>
    <button type="submit" class="btn">Simpan perangkat</button>
  </form>
</section>
<?php endif; ?>

<section class="card">
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Kode</th>
          <th>Perangkat</th>
          <th>Kategori</th>
          <th>Lokasi</th>
          <th>Stok</th>
          <th>Kondisi</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($devices as $d): ?>
          <tr>
            <td class="mono"><?= e($d['code']) ?></td>
            <td>
              <div style="font-weight:500;"><?= e($d['name']) ?></div>
              <div style="font-size:12px;color:var(--muted);"><?= e($d['brand_model']) ?></div>
            </td>
            <td><?= e($d['category']) ?></td>
            <td><?= e($d['location']) ?></td>
            <td class="mono">
              <span class="badge <?= (int)$d['available_stock'] > 0 ? 'badge-ok' : 'badge-err' ?>">
                <?= (int)$d['available_stock'] ?>/<?= (int)$d['total_stock'] ?> tersedia
              </span>
            </td>
            <td><?= e($d['condition_note']) ?></td>
            <td style="white-space:nowrap;">
              <?php if ((int)$d['available_stock'] > 0): ?>
                <a href="ajukan.php?device_id=<?= (int)$d['id'] ?>" class="btn btn-sm">Pinjam</a>
              <?php endif; ?>
              <?php if ($u['role'] === 'admin'): ?>
                <form method="post" action="katalog.php" style="display:inline;" onsubmit="return confirm('Hapus perangkat ini?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                  <button type="submit" class="btn-outline btn-sm">Hapus</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php render_foot();
