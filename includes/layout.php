<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/icons.php';

function render_head(string $title, string $active, string $searchQ = ''): void
{
    $u = require_login();
    $pdo = db();
    $f = get_flash();

    $devCount = (int)$pdo->query('SELECT COUNT(*) FROM devices')->fetchColumn();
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

    $stations = [
        ['code' => 'PLG', 'name' => 'Palembang', 'active' => true],
        ['code' => 'KPT', 'name' => 'Kertapati', 'active' => true],
        ['code' => 'PBM', 'name' => 'Prabumulih', 'active' => true],
        ['code' => 'ME',  'name' => 'Muara Enim', 'active' => false],
        ['code' => 'LT',  'name' => 'Lahat', 'active' => false],
        ['code' => 'LLG', 'name' => 'Lubuklinggau', 'active' => false],
    ];

    $initial = strtoupper(substr($u['name'], 0, 1));
    $roleLabel = $u['role'] === 'admin' ? 'Admin TI' : 'Pegawai';
    $qVal = $searchQ !== '' ? $searchQ : trim((string)($_GET['q'] ?? ''));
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
  <link rel="stylesheet" href="assets/css/style.css?v=5">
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
          <div class="brand-sub">Divre III Palembang</div>
        </a>

        <div class="nav-group">
          <div class="nav-label">Navigasi</div>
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

        <div class="nav-group corridor-group">
          <div class="nav-label">Koridor Divre III</div>
          <ul class="corridor-track" aria-label="Stasiun wilayah Divre III">
            <?php foreach ($stations as $st): ?>
              <li class="corridor-node <?= $st['active'] ? 'is-live' : '' ?>">
                <span class="node-rail" aria-hidden="true"><span class="node-dot"></span></span>
                <span class="node-code mono"><?= e($st['code']) ?></span>
                <span class="node-name"><?= e($st['name']) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>

        <div class="sidebar-foot">
          <div class="sidebar-user">
            <span class="avatar"><?= e($initial) ?></span>
            <div class="user-meta">
              <div class="user-name"><?= e($u['name']) ?></div>
              <div class="user-role"><?= e($roleLabel) ?></div>
            </div>
          </div>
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
          <div class="live-clock mono">
            <span class="signal-dot" aria-hidden="true"></span>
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
        <?php if ($f): ?>
          <div class="alert alert-<?= e($f['type']) ?>" role="status">
            <span><?= e($f['msg']) ?></span>
            <button type="button" class="alert-close" onclick="this.parentElement.remove()" aria-label="Tutup">&times;</button>
          </div>
        <?php endif; ?>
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
    ?>
      </main>
    </div>
  </div>
  <script src="assets/js/live-bg.js?v=5"></script>
  <script src="assets/js/app.js?v=5"></script>
</body>
</html>
<?php
}
