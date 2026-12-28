<?php
require_once __DIR__ . '/includes/layout.php';
$u = require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $u['role'] === 'admin') {
    if (!check_csrf()) {
        flash('error', 'Token keamanan tidak valid');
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
        $cond = trim((string)($_POST['condition_note'] ?? ''));
        if ($cond === '') {
            $cond = 'Baik, siap pakai';
        }
        if ($code === '' || $name === '' || $cat === '' || $brand === '' || $loc === '') {
            flash('error', 'Lengkapi seluruh data perangkat sebelum menyimpan');
            redirect('katalog.php');
        }
        try {
            $pdo->prepare('INSERT INTO devices (code, name, category, brand_model, location, total_stock, available_stock, condition_note) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$code, $name, $cat, $brand, $loc, $qty, $qty, $cond]);
            flash('success', "Perangkat {$code} ({$name}) ditambahkan ke katalog");
        } catch (PDOException $e) {
            flash('error', 'Gagal menambah perangkat. Pastikan kode barang belum terdaftar.');
        }
        redirect('katalog.php');
    }
    if ($act === 'edit') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $cat = trim((string)($_POST['category'] ?? ''));
        $brand = trim((string)($_POST['brand_model'] ?? ''));
        $loc = trim((string)($_POST['location'] ?? ''));
        $reqTotal = (int)($_POST['total_stock'] ?? 1);
        $cond = trim((string)($_POST['condition_note'] ?? ''));
        if ($cond === '') {
            $cond = 'Baik, siap pakai';
        }

        $st = $pdo->prepare('SELECT id, code, name, total_stock, available_stock FROM devices WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $dev = $st->fetch();

        if (!$dev) {
            flash('error', 'Perangkat tidak ditemukan');
            redirect('katalog.php');
        }
        if ($name === '' || $cat === '' || $brand === '' || $loc === '') {
            flash('error', 'Lengkapi data perangkat sebelum menyimpan perubahan');
            redirect('katalog.php');
        }

        $loaned = max(0, (int)$dev['total_stock'] - (int)$dev['available_stock']);
        $minTotal = max(1, $loaned);
        $wasClamped = $reqTotal < $minTotal;
        $newTotal = max($minTotal, $reqTotal);
        $newAvail = $newTotal - $loaned;

        $pdo->prepare('UPDATE devices SET name = ?, category = ?, brand_model = ?, location = ?, total_stock = ?, available_stock = ?, condition_note = ? WHERE id = ?')
            ->execute([$name, $cat, $brand, $loc, $newTotal, $newAvail, $cond, $id]);

        if ($wasClamped && $loaned > 0) {
            flash('success', "Perangkat {$dev['code']} ({$name}) diperbarui. Total stok disesuaikan menjadi {$newTotal} unit karena {$loaned} unit sedang dipinjam.");
        } else {
            flash('success', "Perangkat {$dev['code']} ({$name}) diperbarui ({$newAvail}/{$newTotal} tersedia)");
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
                flash('success', "Stok {$dev['name']} diperbarui menjadi {$newAvail}/{$newTotal} unit");
            } else {
                flash('error', 'Stok tidak bisa dikurangi karena unit sedang dipinjam');
            }
        }
        redirect('katalog.php');
    }
    if ($act === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare('DELETE FROM devices WHERE id = ?')->execute([$id]);
            flash('success', 'Perangkat dihapus dari katalog');
        }
        redirect('katalog.php');
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$catParam = trim((string)($_GET['cat'] ?? ''));
$availParam = trim((string)($_GET['avail'] ?? 'all'));
if (!in_array($availParam, ['all', 'available', 'restock'], true)) {
    $availParam = 'all';
}

$devices = $pdo->query('SELECT * FROM devices ORDER BY name ASC')->fetchAll();

$allCodes = array_column($devices, 'code');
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
            if ($n > $maxNum) {
                $maxNum = $n;
            }
        }
    }
    $nextCodes[$catName] = sprintf('%s-%03d', $pref, $maxNum + 1);
}

$categories = array_values(array_unique(array_column($devices, 'category')));
sort($categories);
$activeCat = ($catParam !== '' && in_array($catParam, $categories, true)) ? $catParam : 'all';

$standardCategories = ['Laptop', 'Proyektor', 'Jaringan', 'Scanner', 'Tablet', 'Multimedia', 'Aksesoris'];
$categoryOptions = array_values(array_unique(array_merge($standardCategories, $categories)));

$qLower = function_exists('mb_strtolower') ? mb_strtolower($q, 'UTF-8') : strtolower($q);
$preparedDevices = [];
$visibleCount = 0;
foreach ($devices as $d) {
    $avail = (int)$d['available_stock'];
    $tot = max(1, (int)$d['total_stock']);
    $loaned = max(0, $tot - $avail);
    $pct = round(($avail / $tot) * 100);
    $loanPct = 100 - $pct;
    $needsRestock = ($avail === 0 || $avail <= 1 || ($avail / $tot) <= 0.5);
    $searchStr = $d['code'] . ' ' . $d['name'] . ' ' . $d['category'] . ' ' . $d['brand_model'] . ' ' . $d['location'];
    $searchLower = function_exists('mb_strtolower') ? mb_strtolower($searchStr, 'UTF-8') : strtolower($searchStr);
    $catOk = ($activeCat === 'all' || $d['category'] === $activeCat);
    $availOk = ($availParam === 'all')
        || ($availParam === 'available' && $avail > 0)
        || ($availParam === 'restock' && $needsRestock);
    $qOk = ($qLower === '' || strpos($searchLower, $qLower) !== false);
    $isMatch = ($catOk && $availOk && $qOk);
    if ($isMatch) {
        $visibleCount++;
    }
    $d['_avail'] = $avail;
    $d['_tot'] = $tot;
    $d['_loaned'] = $loaned;
    $d['_pct'] = $pct;
    $d['_loanPct'] = $loanPct;
    $d['_restock'] = $needsRestock;
    $d['_search'] = $searchStr;
    $d['_match'] = $isMatch;
    $preparedDevices[] = $d;
}

$todayStr = date('Y-m-d');
$defaultDueStr = date('Y-m-d', strtotime('+3 days'));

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
    <button type="button" class="tab-btn<?= $activeCat === 'all' ? ' active' : '' ?>" data-cat-filter="all">Semua</button>
    <?php foreach ($categories as $cat): ?>
      <button type="button" class="tab-btn<?= $activeCat === $cat ? ' active' : '' ?>" data-cat-filter="<?= e($cat) ?>"><?= e($cat) ?></button>
    <?php endforeach; ?>
  </div>
  <div class="filter-controls">
    <div class="avail-pills" role="group" aria-label="Filter ketersediaan">
      <button type="button" class="avail-pill<?= $availParam === 'all' ? ' active' : '' ?>" data-avail-filter="all">Semua</button>
      <button type="button" class="avail-pill<?= $availParam === 'available' ? ' active' : '' ?>" data-avail-filter="available">Tersedia saja</button>
      <button type="button" class="avail-pill<?= $availParam === 'restock' ? ' active' : '' ?>" data-avail-filter="restock">Perlu restok</button>
    </div>
    <div class="inline-search">
      <span class="search-ico"><?= ui_icon('search', 'ico') ?></span>
      <input type="text" id="catalogLiveSearch" value="<?= e($q) ?>" placeholder="Saring cepat" autocomplete="off">
    </div>
    <div id="catalogVisibleCount" class="mono nowrap" style="font-size:12px;color:var(--muted);"><?= $visibleCount ?> perangkat</div>
  </div>
</div>

<?php if (!$preparedDevices): ?>
  <section class="card empty-state">
    <div>Belum ada perangkat yang tercatat di katalog</div>
    <?php if ($u['role'] === 'admin'): ?>
      <div style="margin-top:16px;">
        <button type="button" class="btn-primary btn-sm" onclick="openModal('addDeviceModal')">Tambah perangkat</button>
      </div>
    <?php endif; ?>
  </section>
<?php else: ?>
  <div class="device-grid">
    <?php foreach ($preparedDevices as $d):
        $avail = $d['_avail'];
        $tot = $d['_tot'];
        $loaned = $d['_loaned'];
        $pct = $d['_pct'];
        $loanPct = $d['_loanPct'];
        $devPayload = htmlspecialchars(json_encode([
            'id' => (int)$d['id'],
            'code' => $d['code'],
            'name' => $d['name'],
            'location' => $d['location'],
            'available_stock' => $avail,
        ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
        $editPayload = htmlspecialchars(json_encode([
            'id' => (int)$d['id'],
            'code' => $d['code'],
            'name' => $d['name'],
            'category' => $d['category'],
            'brand_model' => $d['brand_model'],
            'location' => $d['location'],
            'total_stock' => $tot,
            'available_stock' => $avail,
            'loaned' => $loaned,
            'condition_note' => $d['condition_note'],
        ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
        $delConfirm = htmlspecialchars(json_encode('Hapus perangkat ' . $d['name'] . '?', JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
    ?>
      <article class="device-card" data-device-card data-cat="<?= e($d['category']) ?>" data-avail="<?= $avail ?>" data-total="<?= $tot ?>" data-restock="<?= $d['_restock'] ? '1' : '0' ?>" data-search="<?= e($d['_search']) ?>"<?= !$d['_match'] ? ' style="display:none;"' : '' ?>>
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
                    <button type="submit" class="mini-step-btn" title="Kurangi 1 stok" aria-label="Kurangi stok <?= e($d['name']) ?>" <?= ($avail <= 0 || $tot <= 1) ? 'disabled' : '' ?>>-</button>
                  </form>
                  <span class="device-meter-val mono" style="min-width:36px;text-align:center;"><?= $pct ?>%</span>
                  <form method="post" action="katalog.php" style="margin:0;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="stock">
                    <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                    <input type="hidden" name="delta" value="1">
                    <button type="submit" class="mini-step-btn" title="Tambah 1 stok" aria-label="Tambah stok <?= e($d['name']) ?>">+</button>
                  </form>
                </div>
              <?php else: ?>
                <span class="device-meter-val mono"><?= $pct ?>%</span>
              <?php endif; ?>
            </div>
            <div class="bar-track">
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
              <button type="button" class="btn-secondary btn-sm btn-icon" title="Edit perangkat" aria-label="Edit <?= e($d['name']) ?>" onclick='openEditDevice(<?= $editPayload ?>)'>
                <?= ui_icon('edit', 'ico') ?>
              </button>
              <form method="post" action="katalog.php" style="margin:0;" onsubmit="return confirm(<?= $delConfirm ?>);">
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

  <section class="card empty-state" id="catalogNoMatch"<?= $visibleCount > 0 ? ' hidden' : '' ?>>
    <div>Tidak ada perangkat yang cocok dengan filter saat ini</div>
    <div style="margin-top:16px;">
      <button type="button" class="btn-secondary btn-sm" data-reset-catalog>Tampilkan semua</button>
    </div>
  </section>
<?php endif; ?>

<div class="modal-backdrop" id="quickLoanModal" aria-hidden="true">
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="quickLoanTitle">
    <div class="modal-head">
      <h3 id="quickLoanTitle">Pinjam perangkat</h3>
      <button type="button" class="modal-close" onclick="closeModal('quickLoanModal')" aria-label="Tutup">&times;</button>
    </div>
    <form method="post" action="ajukan.php" id="quickLoanForm">
      <?= csrf_field() ?>
      <input type="hidden" name="device_id" id="qlDeviceId" value="">
      <input type="hidden" name="borrow_date" id="qlBorrowDate" value="<?= e($todayStr) ?>">

      <div class="quick-device-pill">
        <div>
          <div id="qlDeviceName" class="cell-main"></div>
          <div id="qlDeviceMeta" class="cell-sub mono"></div>
        </div>
        <span id="qlAvailText" class="badge badge-ok mono"></span>
      </div>

      <div class="form-error" id="qlFormError" role="alert" hidden></div>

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
          <input type="date" id="qlDueDate" name="due_date" class="form-control mono" min="<?= e($todayStr) ?>" value="<?= e($defaultDueStr) ?>" required>
        </div>
      </div>

      <div class="form-group">
        <label>Durasi cepat</label>
        <div class="preset-row" data-duration-group data-start="#qlBorrowDate" data-end="#qlDueDate" data-output="#qlDuration" data-due-preview="#qlDuePreview">
          <button type="button" class="preset-chip" data-days="1">1 hari</button>
          <button type="button" class="preset-chip active" data-days="3">3 hari</button>
          <button type="button" class="preset-chip" data-days="7">7 hari</button>
          <button type="button" class="preset-chip" data-days="14">14 hari</button>
        </div>
        <div class="duration-meta">
          <span id="qlDuration" class="duration-readout mono">Durasi: 3 hari</span>
          <span id="qlDuePreview" class="due-preview mono">Kembali <?= e(fmt_date($defaultDueStr)) ?></span>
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
<div class="modal-backdrop" id="addDeviceModal" aria-hidden="true">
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
            <?php foreach ($categoryOptions as $opt): ?>
              <option value="<?= e($opt) ?>"><?= e($opt) ?></option>
            <?php endforeach; ?>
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

<div class="modal-backdrop" id="editDeviceModal" aria-hidden="true">
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="editDeviceTitle">
    <div class="modal-head">
      <h3 id="editDeviceTitle">Edit perangkat TI</h3>
      <button type="button" class="modal-close" onclick="closeModal('editDeviceModal')" aria-label="Tutup">&times;</button>
    </div>
    <form method="post" action="katalog.php" id="editDeviceForm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="edit">
      <input type="hidden" name="id" id="edId" value="">
      <div class="form-grid">
        <div class="form-group">
          <label for="edCat">Kategori</label>
          <select id="edCat" name="category" class="form-control" required>
            <?php foreach ($categoryOptions as $opt): ?>
              <option value="<?= e($opt) ?>"><?= e($opt) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="edCode">Kode barang</label>
          <input id="edCode" class="form-control mono" readonly>
        </div>
        <div class="form-group">
          <label for="edName">Nama perangkat</label>
          <input id="edName" name="name" class="form-control" placeholder="Laptop operasional" required>
        </div>
        <div class="form-group">
          <label for="edBrand">Merek dan model</label>
          <input id="edBrand" name="brand_model" class="form-control" placeholder="Lenovo ThinkPad E14" required>
        </div>
        <div class="form-group">
          <label for="edLoc">Lokasi penyimpanan</label>
          <input id="edLoc" name="location" class="form-control" required>
        </div>
        <div class="form-group">
          <label for="edStock">Total stok</label>
          <div class="stepper" data-stepper>
            <button type="button" class="stepper-btn" data-step="-1" aria-label="Kurangi">-</button>
            <input id="edStock" type="number" name="total_stock" class="mono" min="1" value="1" required>
            <button type="button" class="stepper-btn" data-step="1" aria-label="Tambah">+</button>
          </div>
          <div id="edMinStockHint" class="field-hint mono">Minimal 1 unit</div>
        </div>
      </div>
      <div class="form-group">
        <label for="edCond">Catatan kondisi</label>
        <input id="edCond" name="condition_note" class="form-control" placeholder="Baik, lengkap dan siap pakai">
      </div>
      <div class="form-foot">
        <button type="button" class="btn-secondary" onclick="closeModal('editDeviceModal')">Batal</button>
        <button type="submit" class="btn-primary">Simpan perubahan</button>
      </div>
    </form>
  </div>
</div>
<script>
  window.NEXT_CODES = <?= json_encode($nextCodes, JSON_UNESCAPED_UNICODE) ?>;
</script>
<?php endif; ?>

<?php render_foot();
