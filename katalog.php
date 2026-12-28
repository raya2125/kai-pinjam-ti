<?php
require_once __DIR__ . '/includes/layout.php';
$u = require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $u['role'] === 'admin') {
    if (!check_csrf()) {
        flash('error', 'Token keamanan tidak valid.');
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
        $cond = trim((string)($_POST['condition_note'] ?? 'Baik, siap pakai'));
        try {
            $pdo->prepare('INSERT INTO devices (code, name, category, brand_model, location, total_stock, available_stock, condition_note) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$code, $name, $cat, $brand, $loc, $qty, $qty, $cond]);
            flash('success', "Perangkat {$code} ({$name}) berhasil ditambahkan ke katalog.");
        } catch (PDOException $e) {
            flash('error', 'Gagal menambah perangkat. Pastikan kode barang unik.');
        }
        redirect('katalog.php');
    }
    if ($act === 'delete') {
        $pdo->prepare('DELETE FROM devices WHERE id = ?')->execute([(int)$_POST['id']]);
        flash('success', 'Perangkat telah dihapus dari katalog.');
        redirect('katalog.php');
    }
}

$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $st = $pdo->prepare('SELECT * FROM devices WHERE code LIKE ? OR name LIKE ? OR category LIKE ? OR brand_model LIKE ? OR location LIKE ? ORDER BY name ASC');
    $like = '%' . $q . '%';
    $st->execute([$like, $like, $like, $like, $like]);
    $devices = $st->fetchAll();
} else {
    $devices = $pdo->query('SELECT * FROM devices ORDER BY name ASC')->fetchAll();
}

$categories = array_values(array_unique(array_column($devices, 'category')));
sort($categories);

$heroActions = '<a href="ajukan.php" class="btn-cta">' . ui_icon('plus', 'ico-sm') . '<span>Ajukan Pinjam</span></a>';
if ($u['role'] === 'admin') {
    $heroActions = '<button type="button" class="hero-glass-btn" onclick="openModal(\'addDeviceModal\')">' . ui_icon('plus-circle', 'ico-sm') . '<span>Tambah Perangkat</span></button>' . $heroActions;
}

render_head('Katalog Perangkat', 'katalog', $q);
render_hero(
    'Inventaris Siap Pinjam',
    'Katalog Perangkat TI Divre III',
    'Pilih perangkat operasional yang tersedia untuk kegiatan rapat, posko stasiun, maupun dukungan teknis lapangan.',
    $heroActions
);
?>

<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
  <div class="filter-chips" style="margin:0;">
    <button type="button" class="chip-btn active" data-cat-filter="all">Semua (<?= count($devices) ?>)</button>
    <?php foreach ($categories as $cat): ?>
      <button type="button" class="chip-btn" data-cat-filter="<?= e($cat) ?>"><?= e($cat) ?></button>
    <?php endforeach; ?>
  </div>
  <div id="catalogVisibleCount" class="mono" style="font-size:12px;color:var(--muted);"><?= count($devices) ?> perangkat ditampilkan</div>
</div>

<?php if (!$devices): ?>
  <section class="card" style="text-align:center;padding:42px 20px;color:var(--muted);">
    Tidak ditemukan perangkat yang cocok dengan kata kunci "<strong><?= e($q) ?></strong>".
    <div style="margin-top:12px;"><a href="katalog.php" class="btn-outline btn-sm">Tampilkan Semua</a></div>
  </section>
<?php else: ?>
  <div class="device-grid">
    <?php foreach ($devices as $d):
        $avail = (int)$d['available_stock'];
        $tot = max(1, (int)$d['total_stock']);
        $pct = round(($avail / $tot) * 100);
        $tone = category_theme_class($d['category']);
        $ico = category_icon_key($d['category']);
    ?>
      <article class="device-card" data-device-card data-cat="<?= e($d['category']) ?>">
        <div>
          <div class="device-card-top">
            <span class="tone-tile <?= e($tone) ?>"><?= ui_icon($ico, 'ico-lg') ?></span>
            <span class="badge <?= $avail > 0 ? 'badge-ok' : 'badge-err' ?>">
              <?= $avail > 0 ? "{$avail}/{$tot} Tersedia" : 'Stok Habis' ?>
            </span>
          </div>

          <div style="margin-top:14px;">
            <div class="device-code"><?= e($d['code']) ?> &bull; <?= e($d['category']) ?></div>
            <h3 class="device-name"><?= e($d['name']) ?></h3>
            <div class="device-model"><?= e($d['brand_model']) ?></div>
            <div class="device-meta-row">
              <?= ui_icon('pin', 'ico-sm') ?>
              <span><?= e($d['location']) ?></span>
            </div>
          </div>
        </div>

        <div style="display:flex;flex-direction:column;gap:12px;">
          <div class="device-stock-box">
            <div class="device-stock-top">
              <span style="color:var(--muted);">Ketersediaan</span>
              <span class="mono" style="color:var(--kai-navy);"><?= $pct ?>%</span>
            </div>
            <div class="bar-track" style="height:6px;">
              <div class="bar-fill-avail" style="width:<?= $pct ?>%;"></div>
              <div class="bar-fill-loan" style="width:<?= 100 - $pct ?>%;"></div>
            </div>
            <div style="font-size:11.5px;color:var(--muted);margin-top:6px;">Kondisi: <?= e($d['condition_note']) ?></div>
          </div>

          <div class="device-card-foot">
            <?php if ($avail > 0): ?>
              <a href="ajukan.php?device_id=<?= (int)$d['id'] ?>" class="btn btn-sm" style="flex:1;">
                <span>Pinjam Perangkat</span>
                <?= ui_icon('arrow-right', 'ico-sm') ?>
              </a>
            <?php else: ?>
              <button type="button" class="btn-outline btn-sm" style="flex:1;opacity:.6;cursor:not-allowed;" disabled>Sedang Dipinjam Semua</button>
            <?php endif; ?>

            <?php if ($u['role'] === 'admin'): ?>
              <form method="post" action="katalog.php" style="margin:0;" onsubmit="return confirm('Hapus perangkat <?= e($d['name']) ?>?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                <button type="submit" class="btn-danger-outline btn-sm" title="Hapus perangkat">
                  <?= ui_icon('trash', 'ico-sm') ?>
                </button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if ($u['role'] === 'admin'): ?>
<div class="modal-backdrop" id="addDeviceModal">
  <div class="modal-card">
    <div class="modal-head">
      <h3 style="margin:0;font-size:18px;font-weight:800;color:var(--kai-navy);">Tambah Perangkat TI Baru</h3>
      <button type="button" class="modal-close" onclick="closeModal('addDeviceModal')">&times;</button>
    </div>
    <form method="post" action="katalog.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <div class="form-grid">
        <div class="form-group">
          <label>Kode Barang</label>
          <input name="code" class="form-control" placeholder="PJM-LPT-002" required>
        </div>
        <div class="form-group">
          <label>Nama Perangkat</label>
          <input name="name" class="form-control" placeholder="Laptop Cadangan Divre III" required>
        </div>
        <div class="form-group">
          <label>Kategori</label>
          <select name="category" class="form-control" required>
            <option value="Laptop">Laptop</option>
            <option value="Proyektor">Proyektor</option>
            <option value="Jaringan">Jaringan</option>
            <option value="Scanner">Scanner</option>
            <option value="Tablet">Tablet</option>
            <option value="Multimedia">Multimedia</option>
            <option value="Aksesoris">Aksesoris</option>
          </select>
        </div>
        <div class="form-group">
          <label>Merek / Model</label>
          <input name="brand_model" class="form-control" placeholder="Lenovo ThinkPad E14" required>
        </div>
        <div class="form-group">
          <label>Lokasi Penyimpanan</label>
          <input name="location" class="form-control" placeholder="Kantor Divre III Palembang" required>
        </div>
        <div class="form-group">
          <label>Jumlah Stok</label>
          <input type="number" name="total_stock" class="form-control" min="1" value="1" required>
        </div>
      </div>
      <div class="form-group">
        <label>Catatan Kondisi</label>
        <input name="condition_note" class="form-control" value="Baik, lengkap & siap pakai">
      </div>
      <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:8px;">
        <button type="button" class="btn-outline" onclick="closeModal('addDeviceModal')">Batal</button>
        <button type="submit" class="btn-cta">Simpan Perangkat</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php render_foot();
