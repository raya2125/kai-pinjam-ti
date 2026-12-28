<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/icons.php';

function layout_state(?array $set = null): array
{
    static $state = [
        'flash' => null,
        'devices' => [],
        'switch_label' => 'Ganti ke Admin TI',
    ];
    if ($set !== null) {
        $state = $set;
    }
    return $state;
}

function render_head(string $title, string $active, string $searchQ = ''): void
{
    $u = require_login();
    $pdo = db();
    $f = get_flash();

    $cmdDevices = $pdo->query('SELECT id, code, name, category, brand_model, location, total_stock, available_stock FROM devices ORDER BY name ASC')->fetchAll();
    $devCount = count($cmdDevices);

    if ($u['role'] === 'admin') {
        $pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM loans WHERE status = 'menunggu'")->fetchColumn();
    } else {
        $st = $pdo->prepare("SELECT COUNT(*) FROM loans WHERE user_id = ? AND status IN ('menunggu','disetujui')");
        $st->execute([$u['id']]);
        $pendingCount = (int)$st->fetchColumn();
    }

    $nav = [
        ['key' => 'dashboard', 'label' => 'Ikhtisar', 'href' => 'dashboard.php', 'icon' => 'home', 'count' => ''],
        ['key' => 'katalog', 'label' => 'Katalog perangkat', 'href' => 'katalog.php', 'icon' => 'grid', 'count' => (string)$devCount],
        ['key' => 'ajukan', 'label' => 'Ajukan pinjam', 'href' => 'ajukan.php', 'icon' => 'plus-circle', 'count' => ''],
        ['key' => 'peminjaman', 'label' => 'Data peminjaman', 'href' => 'peminjaman.php', 'icon' => 'clipboard', 'count' => $pendingCount > 0 ? (string)$pendingCount : ''],
    ];

    $initial = strtoupper(substr((string)$u['name'], 0, 1));
    $roleLabel = $u['role'] === 'admin' ? 'Admin TI' : 'Pegawai';
    $targetRole = $u['role'] === 'admin' ? 'pegawai' : 'admin';
    $switchLabel = $u['role'] === 'admin' ? 'Ganti ke Pegawai' : 'Ganti ke Admin TI';
    $returnPage = match ($active) {
        'katalog' => 'katalog.php',
        'ajukan' => 'ajukan.php',
        'peminjaman' => 'peminjaman.php',
        default => 'dashboard.php',
    };
    $qVal = $searchQ !== '' ? $searchQ : trim((string)($_GET['q'] ?? ''));

    layout_state([
        'flash' => $f,
        'devices' => $cmdDevices,
        'switch_label' => $switchLabel,
    ]);
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($title) ?> | Pinjam TI KAI Divre III</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css?v=7">
</head>
<body class="app-body" data-page="<?= e($active) ?>">
  <canvas id="corridorLiveBg" class="live-bg-canvas" aria-hidden="true"></canvas>

  <div class="shell">
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <aside class="sidebar" id="appSidebar">
      <div class="sidebar-inner">
        <a href="dashboard.php" class="brand">
          <div class="brand-mark">
            <?= kai_logo_svg(20, 'dark') ?>
            <span class="brand-sep" aria-hidden="true"></span>
            <span class="brand-name">Pinjam TI</span>
          </div>
          <div class="brand-sub">PT KAI Divre III Palembang</div>
        </a>

        <div class="nav-group">
          <div class="nav-label">Menu</div>
          <nav class="nav-list" aria-label="Menu utama">
            <?php foreach ($nav as $item): ?>
              <a class="nav-item <?= $active === $item['key'] ? 'active' : '' ?>" href="<?= e($item['href']) ?>">
                <span class="nav-ico"><?= ui_icon($item['icon'], 'ico') ?></span>
                <span class="nav-text"><?= e($item['label']) ?></span>
                <?php if ($item['count'] !== ''): ?>
                  <span class="nav-count mono"><?= e($item['count']) ?></span>
                <?php endif; ?>
              </a>
            <?php endforeach; ?>
          </nav>
        </div>

        <div class="sidebar-foot">
          <div class="sidebar-user">
            <span class="avatar"><?= e($initial) ?></span>
            <div class="user-meta">
              <div class="user-name"><?= e($u['name']) ?></div>
              <div class="user-role"><?= e($roleLabel) ?></div>
            </div>
          </div>
          <form method="post" action="login.php?switch=1" id="switchRoleForm" style="margin:0;">
            <?= csrf_field() ?>
            <input type="hidden" name="target_role" value="<?= e($targetRole) ?>">
            <input type="hidden" name="return_to" value="<?= e($returnPage) ?>">
            <button type="submit" class="role-switch-btn">
              <?= ui_icon('swap', 'ico') ?>
              <span><?= e($switchLabel) ?></span>
            </button>
          </form>
          <a href="logout.php" class="logout-link">
            <?= ui_icon('logout', 'ico') ?>
            <span>Keluar</span>
          </a>
        </div>
      </div>
    </aside>

    <div class="main">
      <header class="topbar">
        <div class="topbar-left">
          <button type="button" class="mobile-toggle" id="mobileToggle" aria-label="Buka navigasi">
            <?= ui_icon('menu', 'ico') ?>
          </button>
          <form action="<?= $active === 'peminjaman' ? 'peminjaman.php' : 'katalog.php' ?>" method="get" class="search-box">
            <span class="search-ico"><?= ui_icon('search', 'ico') ?></span>
            <input type="text" id="globalSearchInput" name="q" value="<?= e($qVal) ?>" placeholder="Cari perangkat atau kode" autocomplete="off">
            <kbd class="keycap" aria-hidden="true">/</kbd>
          </form>
        </div>

        <div class="topbar-right">
          <button type="button" class="cmd-trigger" id="cmdPaletteTrigger" data-cmd-open aria-haspopup="dialog" aria-controls="cmdPaletteModal" title="Buka palet perintah (Ctrl+K)">
            <?= ui_icon('command', 'ico') ?>
            <span class="cmd-trigger-label">Perintah</span>
            <kbd class="keycap-inline" aria-hidden="true">Ctrl K</kbd>
          </button>
          <div class="live-clock mono">
            <span class="signal-dot is-live-pulse" aria-hidden="true"></span>
            <span><?= e(fmt_date(date('Y-m-d'))) ?></span>
            <span class="clock-sep" aria-hidden="true">·</span>
            <span id="liveWibClock"><?= e(date('H:i')) ?> WIB</span>
          </div>
          <div class="topbar-user">
            <span class="topbar-user-name"><?= e($u['name']) ?></span>
            <span class="topbar-user-role"><?= e($roleLabel) ?></span>
          </div>
        </div>
      </header>

      <main class="content">
<?php
}

function render_page_head(string $title, string $subtitle, string $meta = '', string $actionsHtml = ''): void
{
    ?>
<header class="page-head">
  <div class="page-head-copy">
    <div class="page-title-row">
      <h1><?= e($title) ?></h1>
      <?php if ($meta !== ''): ?>
        <span class="page-meta mono"><?= e($meta) ?></span>
      <?php endif; ?>
    </div>
    <?php if ($subtitle !== ''): ?>
      <p class="page-sub"><?= e($subtitle) ?></p>
    <?php endif; ?>
  </div>
  <?php if ($actionsHtml !== ''): ?>
    <div class="page-actions"><?= $actionsHtml ?></div>
  <?php endif; ?>
</header>
<?php
}

function render_foot(): void
{
    $state = layout_state();
    $f = $state['flash'];
    $cmdDevices = $state['devices'];
    $switchLabel = (string)$state['switch_label'];
    ?>
      </main>
    </div>
  </div>

  <div class="modal-backdrop cmd-backdrop" id="cmdPaletteModal" aria-hidden="true">
    <div class="cmd-dialog" role="dialog" aria-modal="true" aria-label="Palet perintah">
      <div class="cmd-head">
        <span class="cmd-search-ico"><?= ui_icon('search', 'ico') ?></span>
        <input type="text" id="cmdPaletteInput" class="cmd-input" placeholder="Cari menu atau perangkat" autocomplete="off" spellcheck="false">
        <kbd class="cmd-esc">Esc</kbd>
      </div>
      <div class="cmd-list" id="cmdPaletteList" role="listbox">
        <div class="cmd-group" data-cmd-group>
          <div class="cmd-group-label">Navigasi</div>
          <a class="cmd-item" role="option" href="dashboard.php" data-cmd-item data-cmd-search="ikhtisar dashboard ringkasan utama">
            <span class="cmd-item-ico"><?= ui_icon('home', 'ico') ?></span>
            <span class="cmd-item-main">
              <span class="cmd-item-title">Ikhtisar</span>
              <span class="cmd-item-meta">Ringkasan stok dan status peminjaman</span>
            </span>
            <span class="cmd-item-right mono">Halaman</span>
          </a>
          <a class="cmd-item" role="option" href="katalog.php" data-cmd-item data-cmd-search="katalog perangkat daftar barang stok inventaris">
            <span class="cmd-item-ico"><?= ui_icon('grid', 'ico') ?></span>
            <span class="cmd-item-main">
              <span class="cmd-item-title">Katalog perangkat</span>
              <span class="cmd-item-meta">Daftar unit tersedia dan pengelolaan stok</span>
            </span>
            <span class="cmd-item-right mono"><?= count($cmdDevices) ?> jenis</span>
          </a>
          <a class="cmd-item" role="option" href="ajukan.php" data-cmd-item data-cmd-search="ajukan pinjam formulir peminjaman baru">
            <span class="cmd-item-ico"><?= ui_icon('plus-circle', 'ico') ?></span>
            <span class="cmd-item-main">
              <span class="cmd-item-title">Ajukan pinjam</span>
              <span class="cmd-item-meta">Buat pengajuan peminjaman perangkat baru</span>
            </span>
            <span class="cmd-item-right mono">Formulir</span>
          </a>
          <a class="cmd-item" role="option" href="peminjaman.php" data-cmd-item data-cmd-search="data peminjaman riwayat transaksi persetujuan pengembalian">
            <span class="cmd-item-ico"><?= ui_icon('clipboard', 'ico') ?></span>
            <span class="cmd-item-main">
              <span class="cmd-item-title">Data peminjaman</span>
              <span class="cmd-item-meta">Daftar pengajuan berjalan dan riwayat</span>
            </span>
            <span class="cmd-item-right mono">Transaksi</span>
          </a>
        </div>

        <div class="cmd-group" data-cmd-group>
          <div class="cmd-group-label">Aksi cepat</div>
          <a class="cmd-item" role="option" href="export_csv.php" data-cmd-item data-cmd-search="ekspor csv unduh excel laporan rekap data peminjaman">
            <span class="cmd-item-ico"><?= ui_icon('download', 'ico') ?></span>
            <span class="cmd-item-main">
              <span class="cmd-item-title">Ekspor CSV</span>
              <span class="cmd-item-meta">Unduh rekap peminjaman dalam berkas CSV</span>
            </span>
            <span class="cmd-item-right mono">CSV</span>
          </a>
          <button type="submit" form="switchRoleForm" class="cmd-item" role="option" data-cmd-item data-cmd-search="ganti peran role akun demo pegawai admin ti">
            <span class="cmd-item-ico"><?= ui_icon('swap', 'ico') ?></span>
            <span class="cmd-item-main">
              <span class="cmd-item-title"><?= e($switchLabel) ?></span>
              <span class="cmd-item-meta">Beralih akun uji coba tanpa keluar sesi</span>
            </span>
            <span class="cmd-item-right mono">Peran</span>
          </button>
        </div>

        <?php if ($cmdDevices): ?>
          <div class="cmd-group" data-cmd-group>
            <div class="cmd-group-label">Perangkat TI</div>
            <?php foreach ($cmdDevices as $cd):
                $cAvail = (int)$cd['available_stock'];
                $cTot = (int)$cd['total_stock'];
                $cHref = $cAvail > 0 ? 'ajukan.php?device_id=' . (int)$cd['id'] : 'katalog.php?q=' . urlencode((string)$cd['code']);
                $cSearch = strtolower($cd['code'] . ' ' . $cd['name'] . ' ' . $cd['category'] . ' ' . $cd['brand_model'] . ' ' . $cd['location']);
            ?>
              <a class="cmd-item" role="option" href="<?= e($cHref) ?>" data-cmd-item data-cmd-search="<?= e($cSearch) ?>">
                <span class="cmd-item-ico"><?= ui_icon(category_icon_key((string)$cd['category']), 'ico') ?></span>
                <span class="cmd-item-main">
                  <span class="cmd-item-title"><?= e($cd['name']) ?></span>
                  <span class="cmd-item-meta mono"><?= e($cd['code']) ?> · <?= e($cd['location']) ?></span>
                </span>
                <span class="cmd-item-right mono <?= $cAvail > 0 ? 'is-ok' : 'is-err' ?>"><?= $cAvail ?>/<?= $cTot ?></span>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      <div class="cmd-empty" id="cmdPaletteEmpty" hidden>Tidak ada menu atau perangkat yang cocok</div>
      <div class="cmd-foot">
        <span><kbd>↑</kbd><kbd>↓</kbd> Pilih</span>
        <span><kbd>Enter</kbd> Buka</span>
        <span><kbd>Esc</kbd> Tutup</span>
      </div>
    </div>
  </div>

  <div id="toastStack" class="toast-stack" aria-live="polite">
    <?php if (is_array($f) && !empty($f['msg'])):
        $tType = in_array($f['type'] ?? '', ['success', 'error', 'info'], true) ? (string)$f['type'] : 'info';
        $tIcon = $tType === 'error' ? 'x' : ($tType === 'info' ? 'info' : 'check');
    ?>
      <div class="toast toast-<?= e($tType) ?>" role="<?= $tType === 'error' ? 'alert' : 'status' ?>" data-toast>
        <span class="toast-ico"><?= ui_icon($tIcon, 'ico') ?></span>
        <span class="toast-msg"><?= e((string)$f['msg']) ?></span>
        <button type="button" class="toast-close" onclick="dismissToast(this.closest('[data-toast]'))" aria-label="Tutup">
          <?= ui_icon('x', 'ico') ?>
        </button>
        <span class="toast-progress" aria-hidden="true"></span>
      </div>
    <?php endif; ?>
  </div>

  <script src="assets/js/live-bg.js?v=7"></script>
  <script src="assets/js/app.js?v=7"></script>
</body>
</html>
<?php
}
