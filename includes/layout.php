<?php
require_once __DIR__ . '/auth.php';

function render_head(string $title, string $active): void
{
    $u = require_login();
    $f = get_flash();
    $nav = [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'dashboard.php'],
        ['key' => 'katalog', 'label' => 'Katalog Perangkat', 'href' => 'katalog.php'],
        ['key' => 'ajukan', 'label' => 'Ajukan Pinjam', 'href' => 'ajukan.php'],
        ['key' => 'peminjaman', 'label' => 'Data Peminjaman', 'href' => 'peminjaman.php'],
    ];
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($title) ?> - Peminjaman Perangkat TI PT KAI Divre III</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <div class="shell">
    <aside class="sidebar">
      <div class="brand">
        <div class="brand-mark">KAI</div>
        <div>
          <div class="brand-title">Pinjam TI</div>
          <div class="brand-sub">Divre III Palembang</div>
        </div>
      </div>

      <div class="nav-label">Menu</div>
      <nav class="nav-list">
        <?php foreach ($nav as $item): ?>
          <a class="nav-item <?= $active === $item['key'] ? 'active' : '' ?>" href="<?= e($item['href']) ?>">
            <?= e($item['label']) ?>
          </a>
        <?php endforeach; ?>
      </nav>

      <div class="sidebar-foot">
        <div class="user-box">
          <div class="user-name"><?= e($u['name']) ?></div>
          <div class="user-role"><?= $u['role'] === 'admin' ? 'Admin TI' : 'Pegawai' ?></div>
        </div>
        <a href="logout.php" class="btn-outline btn-sm" style="width:100%;">Keluar</a>
      </div>
    </aside>

    <div class="main">
      <header class="topbar">
        <div class="topbar-title"><?= e($title) ?></div>
        <div class="topbar-meta mono"><?= e(fmt_date(date('Y-m-d'))) ?></div>
      </header>

      <main class="content">
        <?php if ($f): ?>
          <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
        <?php endif; ?>
<?php
}

function render_foot(): void
{
    ?>
      </main>
    </div>
  </div>
</body>
</html>
<?php
}
