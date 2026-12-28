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
        ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'dashboard.php', 'icon' => 'home', 'badge' => ''],
        ['key' => 'katalog', 'label' => 'Katalog Perangkat', 'href' => 'katalog.php', 'icon' => 'grid', 'badge' => (string)$devCount],
        ['key' => 'ajukan', 'label' => 'Ajukan Pinjam', 'href' => 'ajukan.php', 'icon' => 'plus-circle', 'badge' => ''],
        ['key' => 'peminjaman', 'label' => 'Data Peminjaman', 'href' => 'peminjaman.php', 'icon' => 'clipboard', 'badge' => $pendingCount > 0 ? (string)$pendingCount : ''],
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
  <title><?= e($title) ?> - Pinjam TI PT KAI Divre III Palembang</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css?v=2">
</head>
<body>
  <div class="shell">
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <aside class="sidebar" id="appSidebar">
      <div class="sidebar-train-bg" aria-hidden="true"></div>
      <div class="sidebar-inner">
        <a href="dashboard.php" class="brand">
          <div class="brand-top">
            <span class="kai-logo-pill"><?= kai_logo_svg(21) ?></span>
            <span class="brand-title">Pinjam TI</span>
          </div>
          <div class="brand-sub">Peminjaman Perangkat TI<br>PT KAI Divre III Palembang</div>
        </a>

        <div class="nav-label">Menu Utama</div>
        <nav class="nav-list">
          <?php foreach ($nav as $item): ?>
            <a class="nav-item <?= $active === $item['key'] ? 'active' : '' ?>" href="<?= e($item['href']) ?>">
              <?= ui_icon($item['icon'], 'ico') ?>
              <span><?= e($item['label']) ?></span>
              <?php if ($item['badge'] !== ''): ?>
                <span class="nav-pill"><?= e($item['badge']) ?></span>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        </nav>

        <div class="corridor-card">
          <div class="corridor-title">
            <?= ui_icon('train', 'ico-sm') ?>
            <span>Wilayah Divre III</span>
          </div>
          <div class="corridor-stops">
            <span class="corridor-chip">PLG</span>
            <span class="corridor-chip">KPT</span>
            <span class="corridor-chip">PBM</span>
            <span class="corridor-chip">ME</span>
            <span class="corridor-chip">LT</span>
            <span class="corridor-chip">LLG</span>
          </div>
        </div>

        <div class="sidebar-foot">
          <div class="sidebar-user">
            <span class="avatar"><?= e($initial) ?></span>
            <div style="min-width:0;">
              <div class="user-name" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e($u['name']) ?></div>
              <div class="user-role"><?= e($roleLabel) ?></div>
            </div>
          </div>
          <a href="logout.php" class="logout-btn">
            <?= ui_icon('logout', 'ico-sm') ?>
            <span>Keluar</span>
          </a>
        </div>
      </div>
    </aside>

    <div class="main">
      <header class="topbar">
        <div class="topbar-left">
          <button type="button" class="mobile-toggle" id="mobileToggle" aria-label="Menu">
            <span></span><span></span><span></span>
          </button>
          <form action="<?= $active === 'peminjaman' ? 'peminjaman.php' : 'katalog.php' ?>" method="get" class="search-box">
            <span class="search-ico"><?= ui_icon('search', 'ico-sm') ?></span>
            <input type="text" name="q" value="<?= e($qVal) ?>" placeholder="Cari perangkat, kode aset, atau lokasi..." autocomplete="off">
          </form>
        </div>

        <div class="topbar-right">
          <div class="clock-pill">
            <span class="live-dot"></span>
            <span><?= e(fmt_date(date('Y-m-d'))) ?></span>
            <span>&bull;</span>
            <span id="liveWibClock"><?= e(date('H:i')) ?> WIB</span>
          </div>
          <div class="top-user-chip">
            <span class="avatar navy" style="width:30px;height:30px;font-size:12px;border-radius:8px;"><?= e($initial) ?></span>
            <div>
              <div class="top-user-name"><?= e($u['name']) ?></div>
              <div class="top-user-role"><?= e($roleLabel) ?></div>
            </div>
          </div>
        </div>
      </header>

      <main class="content animate-in">
        <?php if ($f): ?>
          <div class="alert alert-<?= e($f['type']) ?>">
            <span><?= e($f['msg']) ?></span>
            <button type="button" onclick="this.parentElement.remove()" style="background:none;border:none;font-size:18px;color:inherit;cursor:pointer;">&times;</button>
          </div>
        <?php endif; ?>
<?php
}

function render_hero(string $eyebrow, string $title, string $subtitle, string $actionsHtml = ''): void
{
    ?>
<section class="hero-banner">
  <div class="hero-overlay"></div>
  <div class="hero-left">
    <div class="hero-eyebrow"><?= ui_icon('train', 'ico-sm') ?> <span><?= e($eyebrow) ?></span></div>
    <h1><?= e($title) ?></h1>
    <p><?= e($subtitle) ?></p>
  </div>
  <?php if ($actionsHtml !== ''): ?>
    <div class="hero-actions"><?= $actionsHtml ?></div>
  <?php endif; ?>
</section>
<?php
}

function render_foot(): void
{
    ?>
      </main>
    </div>

    <div class="kai-livery-corner" aria-hidden="true">
      <svg width="240" height="106" viewBox="0 0 240 106" fill="none" xmlns="http://www.w3.org/2000/svg">
        <polygon points="74,106 240,28 240,54 128,106" fill="#F15A22"/>
        <polygon points="138,106 240,59 240,106" fill="#0C2254"/>
      </svg>
    </div>
  </div>
  <script src="assets/js/app.js?v=2"></script>
</body>
</html>
<?php
}
