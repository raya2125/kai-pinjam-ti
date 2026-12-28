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
            flash('success', "Perangkat {$code} ({$name}) ditambahkan ke katalog.");
        } catch (PDOException $e) {
            flash('error', 'Gagal menambah perangkat. Pastikan kode barang belum terdaftar.');
        }
        redirect('katalog.php');
    }
    if ($act === 'delete') {
        $pdo->prepare('DELETE FROM devices WHERE id = ?')->execute([(int)$_POST['id']]);
        flash('success', 'Perangkat dihapus dari katalog.');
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

$pageActions = '<a href="ajukan.php" class="btn-primary">' . ui_icon('plus', 'ico') . '<span>Ajukan pinjam</span></a>';
if ($u['role'] === 'admin') {
    $pageActions = '<button type="button" class="btn-secondary" onclick="openModal(\'addDeviceModal\')">Tambah perangkat</button>' . $pageActions;
}

render_head('Katalog perangkat', 'katalog', $q);
render_page_head(
    'Katalog perangkat',
    'Daftar unit TI yang tersedia di Kantor Divre III dan stasiun wilayah Palembang',
    count($devices) . ' jenis',
    $pageActions
);
?>

<div class="filter-bar">
  <div class="filter-tabs" role="tablist" aria-label="Filter kategori">
    <button type="button" class="tab-btn active" data-cat-filter="all">Semua</button>
    <?php foreach ($categories as $cat): ?>
      <button type="button" class="tab-btn" data-cat-filter="<?= e($cat) ?>"><?= e($cat) ?></button>
    <?php endforeach; ?>
  </div>
  <div id="catalogVisibleCount" class="mono" style="font-size:12px;color:var(--muted);"><?= count($devices) ?> perangkat</div>
</div>

<?php if (!$devices): ?>
  <section class="card empty-state">
    Tidak ada perangkat yang cocok dengan kata kunci "<?= e($q) ?>".
    <div style="margin-top:16px;"><a href="katalog.php" class="btn-secondary btn-sm">Tampilkan semua</a></div>
  </section>
<?php else: ?>
  <div class="device-grid">
    <?php foreach ($devices as $d):
        $avail = (int)$d['available_stock'];
        $tot = max(1, (int)$d['total_stock']);
        $pct = round(($avail / $tot) * 100);
        $loanPct = 100 - $pct;
    ?>
      <article class="device-card" data-device-card data-cat="<?= e($d['category']) ?>">
        <div>
          <div class="device-top">
            <span class="device-code mono"><?= e($d['code']) ?> · <?= e($d['category']) ?></span>
            <span class="badge <?= $avail > 0 ? 'badge-ok' : 'badge-err' ?>">
              <span class="badge-dot"></span>
              <span class="mono"><?= $avail > 0 ? "{$avail}/{$tot} tersedia" : 'Habis' ?></span>
            </span>
          </div>

          <h3 class="device-title"><?= e($d['name']) ?></h3>
          <div class="device-model"><?= e($d['brand_model']) ?></div>

          <div class="device-loc">
            <?= ui_icon('pin', 'ico') ?>
            <span><?= e($d['location']) ?></span>
          </div>
        </div>

        <div class="form-stack">
          <div class="device-meter">
            <div class="device-meter-row">
              <span>Ketersediaan</span>
              <span class="device-meter-val mono"><?= $pct ?>%</span>
            </div>
            <div class="bar-track" style="height:6px;">
              <div class="bar-avail" style="width:<?= $pct ?>%;"></div>
              <?php if ($loanPct > 0): ?>
                <div class="bar-loan" style="width:<?= $loanPct ?>%;"></div>
              <?php endif; ?>
            </div>
            <div class="device-cond">Kondisi: <?= e($d['condition_note']) ?></div>
          </div>

          <div class="device-actions">
            <?php if ($avail > 0): ?>
              <a href="ajukan.php?device_id=<?= (int)$d['id'] ?>" class="btn-secondary btn-sm" style="flex:1;">
                <span>Pinjam perangkat</span>
                <?= ui_icon('arrow-right', 'ico') ?>
              </a>
            <?php else: ?>
              <button type="button" class="btn-secondary btn-sm" style="flex:1;opacity:0.5;cursor:not-allowed;" disabled>Semua unit dipinjam</button>
            <?php endif; ?>

            <?php if ($u['role'] === 'admin'): ?>
              <form method="post" action="katalog.php" style="margin:0;" onsubmit="return confirm('Hapus perangkat <?= e($d['name']) ?>?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                <button type="submit" class="btn-danger btn-sm btn-icon" title="Hapus perangkat" aria-label="Hapus <?= e($d['name']) ?>">
                  <?= ui_icon('trash', 'ico') ?>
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
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="addDeviceTitle">
    <div class="modal-head">
      <h3 id="addDeviceTitle">Tambah perangkat TI</h3>
      <button type="button" class="modal-close" onclick="closeModal('addDeviceModal')" aria-label="Tutup">&times;</button>
    </div>
    <form method="post" action="katalog.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <div class="form-grid">
        <div class="form-group">
          <label for="fCode">Kode barang</label>
          <input id="fCode" name="code" class="form-control mono" placeholder="PJM-LPT-002" required>
        </div>
        <div class="form-group">
          <label for="fName">Nama perangkat</label>
          <input id="fName" name="name" class="form-control" placeholder="Laptop operasional" required>
        </div>
        <div class="form-group">
          <label for="fCat">Kategori</label>
          <select id="fCat" name="category" class="form-control" required>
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
          <label for="fBrand">Merek dan model</label>
          <input id="fBrand" name="brand_model" class="form-control" placeholder="Lenovo ThinkPad E14" required>
        </div>
        <div class="form-group">
          <label for="fLoc">Lokasi penyimpanan</label>
          <input id="fLoc" name="location" class="form-control" placeholder="Kantor Divre III Palembang" required>
        </div>
        <div class="form-group">
          <label for="fStock">Jumlah stok</label>
          <input id="fStock" type="number" name="total_stock" class="form-control mono" min="1" value="1" required>
        </div>
      </div>
      <div class="form-group">
        <label for="fCond">Catatan kondisi</label>
        <input id="fCond" name="condition_note" class="form-control" value="Baik, lengkap dan siap pakai">
      </div>
      <div class="form-foot">
        <button type="button" class="btn-secondary" onclick="closeModal('addDeviceModal')">Batal</button>
        <button type="submit" class="btn-primary">Simpan perangkat</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php render_foot();
