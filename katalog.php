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
        $loc = trim((string)($_POST['location'] ?? 'Kantor Divre III Palembang'));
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
    if ($act === 'stock') {
        $id = (int)($_POST['id'] ?? 0);
        $delta = (int)($_POST['delta'] ?? 0);
        $st = $pdo->prepare('SELECT id, name, total_stock, available_stock FROM devices WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $dev = $st->fetch();
        if ($dev && ($delta === 1 || $delta === -1)) {
            $newTotal = (int)$dev['total_stock'] + $delta;
            $newAvail = (int)$dev['available_stock'] + $delta;
            if ($newTotal >= 1 && $newAvail >= 0) {
                $pdo->prepare('UPDATE devices SET total_stock = ?, available_stock = ? WHERE id = ?')
                    ->execute([$newTotal, $newAvail, $id]);
                flash('success', "Stok {$dev['name']} diperbarui menjadi {$newAvail}/{$newTotal} unit.");
            } else {
                flash('error', 'Stok tidak bisa dikurangi karena unit sedang dipinjam.');
            }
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

$allCodes = $pdo->query('SELECT code FROM devices')->fetchAll(PDO::FETCH_COLUMN);
$prefixes = [
    'Laptop' => 'PJM-LPT',
    'Proyektor' => 'PJM-PRJ',
    'Jaringan' => 'PJM-JRG',
    'Scanner' => 'PJM-SCN',
    'Tablet' => 'PJM-TAB',
    'Multimedia' => 'PJM-MMD',
    'Aksesoris' => 'PJM-AKS',
];
$nextCodes = ['default' => sprintf('PJM-DEV-%03d', count($allCodes) + 1)];
foreach ($prefixes as $catName => $pref) {
    $maxNum = 0;
    foreach ($allCodes as $c) {
        if (strpos($c, $pref . '-') === 0) {
            $n = (int)substr($c, strlen($pref) + 1);
            if ($n > $maxNum) $maxNum = $n;
        }
    }
    $nextCodes[$catName] = sprintf('%s-%03d', $pref, $maxNum + 1);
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
    'Klik Pinjam pada perangkat untuk mengajukan langsung tanpa pindah halaman',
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
  <div style="display:flex;align-items:center;gap:12px;">
    <div class="inline-search">
      <span class="search-ico"><?= ui_icon('search', 'ico') ?></span>
      <input type="text" id="catalogLiveSearch" value="<?= e($q) ?>" placeholder="Saring cepat" autocomplete="off">
    </div>
    <div id="catalogVisibleCount" class="mono nowrap" style="font-size:12px;color:var(--muted);"><?= count($devices) ?> perangkat</div>
  </div>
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
        $searchStr = $d['code'] . ' ' . $d['name'] . ' ' . $d['category'] . ' ' . $d['brand_model'] . ' ' . $d['location'];
        $devPayload = htmlspecialchars(json_encode([
            'id' => (int)$d['id'],
            'code' => $d['code'],
            'name' => $d['name'],
            'location' => $d['location'],
            'available_stock' => $avail,
        ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
    ?>
      <article class="device-card" data-device-card data-cat="<?= e($d['category']) ?>" data-search="<?= e($searchStr) ?>">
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
              <?php if ($u['role'] === 'admin'): ?>
                <div class="stock-inline">
                  <form method="post" action="katalog.php" style="margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="stock">
                    <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                    <input type="hidden" name="delta" value="-1">
                    <button type="submit" class="mini-step-btn" title="Kurangi 1 stok" <?= ($avail <= 0 || $tot <= 1) ? 'disabled' : '' ?>>-</button>
                  </form>
                  <span class="device-meter-val mono" style="min-width:34px;text-align:center;"><?= $pct ?>%</span>
                  <form method="post" action="katalog.php" style="margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="stock">
                    <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                    <input type="hidden" name="delta" value="1">
                    <button type="submit" class="mini-step-btn" title="Tambah 1 stok">+</button>
                  </form>
                </div>
              <?php else: ?>
                <span class="device-meter-val mono"><?= $pct ?>%</span>
              <?php endif; ?>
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
              <button type="button" class="btn-secondary btn-sm" style="flex:1;" onclick='openQuickLoan(<?= $devPayload ?>)'>
                <span>Pinjam</span>
                <?= ui_icon('arrow-right', 'ico') ?>
              </button>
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

<div class="modal-backdrop" id="quickLoanModal">
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="quickLoanTitle">
    <div class="modal-head">
      <h3 id="quickLoanTitle">Pinjam perangkat</h3>
      <button type="button" class="modal-close" onclick="closeModal('quickLoanModal')" aria-label="Tutup">&times;</button>
    </div>
    <form method="post" action="ajukan.php">
      <?= csrf_field() ?>
      <input type="hidden" name="device_id" id="qlDeviceId" value="">
      <input type="hidden" name="borrow_date" id="qlBorrowDate" value="<?= date('Y-m-d') ?>">

      <div class="quick-device-pill">
        <div>
          <div id="qlDeviceName" class="cell-main"></div>
          <div id="qlDeviceMeta" class="cell-sub mono"></div>
        </div>
        <span id="qlAvailText" class="badge badge-ok mono"></span>
      </div>

      <div class="form-grid">
        <div class="form-group">
          <label for="qlQty">Jumlah unit</label>
          <div class="stepper" data-stepper>
            <button type="button" class="stepper-btn" data-step="-1" aria-label="Kurangi">-</button>
            <input type="number" id="qlQty" name="qty" class="mono" min="1" value="1" required>
            <button type="button" class="stepper-btn" data-step="1" aria-label="Tambah">+</button>
          </div>
        </div>

        <div class="form-group">
          <label for="qlDueDate">Tanggal kembali</label>
          <input type="date" id="qlDueDate" name="due_date" class="form-control mono" value="<?= date('Y-m-d', strtotime('+3 days')) ?>" required>
        </div>
      </div>

      <div class="form-group">
        <label>Durasi cepat</label>
        <div class="preset-row" data-duration-group data-start="#qlBorrowDate" data-end="#qlDueDate">
          <button type="button" class="preset-chip" data-days="1">1 hari</button>
          <button type="button" class="preset-chip active" data-days="3">3 hari</button>
          <button type="button" class="preset-chip" data-days="7">7 hari</button>
        </div>
      </div>

      <div class="form-group">
        <label for="qlPurpose">Keperluan dinas</label>
        <input type="text" id="qlPurpose" name="purpose" class="form-control" placeholder="Tulis keperluan atau pilih di bawah" required>
        <div class="preset-row" data-purpose-group data-target="#qlPurpose">
          <button type="button" class="preset-chip" data-purpose-val="Rapat koordinasi dinas di Kantor Divre III Palembang">Rapat dinas</button>
          <button type="button" class="preset-chip" data-purpose-val="Dukungan posko operasional stasiun">Posko stasiun</button>
          <button type="button" class="preset-chip" data-purpose-val="Inspeksi dan pemeliharaan lapangan">Tugas lapangan</button>
          <button type="button" class="preset-chip" data-purpose-val="Presentasi dan paparan unit kerja">Presentasi</button>
        </div>
      </div>

      <div class="form-foot">
        <button type="button" class="btn-secondary" onclick="closeModal('quickLoanModal')">Batal</button>
        <button type="submit" class="btn-primary">
          <span>Kirim pengajuan</span>
          <?= ui_icon('arrow-right', 'ico') ?>
        </button>
      </div>
    </form>
  </div>
</div>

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
          <label for="fCode">Kode barang (otomatis)</label>
          <input id="fCode" name="code" class="form-control mono" required>
        </div>
        <div class="form-group">
          <label for="fName">Nama perangkat</label>
          <input id="fName" name="name" class="form-control" placeholder="Laptop operasional" required>
        </div>
        <div class="form-group">
          <label for="fBrand">Merek dan model</label>
          <input id="fBrand" name="brand_model" class="form-control" placeholder="Lenovo ThinkPad E14" required>
        </div>
        <div class="form-group">
          <label for="fLoc">Lokasi penyimpanan</label>
          <input id="fLoc" name="location" class="form-control" value="Kantor Divre III Palembang" required>
        </div>
        <div class="form-group">
          <label for="fStock">Jumlah stok</label>
          <div class="stepper" data-stepper>
            <button type="button" class="stepper-btn" data-step="-1" aria-label="Kurangi">-</button>
            <input id="fStock" type="number" name="total_stock" class="mono" min="1" value="1" required>
            <button type="button" class="stepper-btn" data-step="1" aria-label="Tambah">+</button>
          </div>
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
<script>
  window.NEXT_CODES = <?= json_encode($nextCodes, JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php endif; ?>

<?php render_foot();
