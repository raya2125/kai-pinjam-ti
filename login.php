<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/icons.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['switch'])) {
    $cur = current_user();
    if (!$cur) {
        redirect('login.php');
    }
    $allowedPages = ['dashboard.php', 'katalog.php', 'ajukan.php', 'peminjaman.php'];
    $reqReturn = trim((string)($_POST['return_to'] ?? 'dashboard.php'));
    $returnTo = in_array($reqReturn, $allowedPages, true) ? $reqReturn : 'dashboard.php';

    if (!check_csrf()) {
        flash('error', 'Token keamanan tidak valid');
        redirect($returnTo);
    }

    $reqRole = trim((string)($_POST['target_role'] ?? ''));
    $targetRole = in_array($reqRole, ['pegawai', 'admin'], true)
        ? $reqRole
        : ($cur['role'] === 'admin' ? 'pegawai' : 'admin');

    $switched = switch_demo_role($targetRole);
    if ($switched) {
        $roleText = $switched['role'] === 'admin' ? 'Admin TI' : 'Pegawai';
        flash('success', 'Peran aktif berganti ke ' . $roleText . ' (' . $switched['name'] . ')');
    } else {
        flash('error', 'Akun peran tujuan tidak ditemukan');
    }
    redirect($returnTo);
}

if (current_user()) {
    redirect('dashboard.php');
}

$error = '';
$emailVal = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!check_csrf()) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        $emailVal = trim((string)($_POST['email'] ?? ''));
        $pw = (string)($_POST['password'] ?? '');
        $st = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $st->execute([$emailVal]);
        $u = $st->fetch();
        if (is_array($u) && verify_pw($pw, (string)$u['password_hash'])) {
            if (strpos((string)$u['password_hash'], 'sha256:') === 0) {
                db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
            }
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$u['id'];
            redirect('dashboard.php');
        }
        $error = 'Email atau kata sandi tidak sesuai';
    }
}

$jenisCount = 8;
$unitCount = 26;
try {
    $stat = db()->query('SELECT COUNT(*) AS jenis, COALESCE(SUM(total_stock), 0) AS total FROM devices')->fetch();
    if (is_array($stat)) {
        $jenisCount = (int)$stat['jenis'];
        $unitCount = (int)$stat['total'];
    }
} catch (Throwable $e) {
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Masuk | Pinjam TI KAI Divre III</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css?v=7">
</head>
<body class="login-page">
  <section class="login-scene">
    <canvas id="loginGlyphCanvas" class="login-canvas" data-source="assets/img/hero-train.jpg" aria-hidden="true"></canvas>

    <div class="login-scene-top">
      <div class="brand-mark">
        <?= kai_logo_svg(24, 'dark') ?>
        <span class="brand-sep" aria-hidden="true"></span>
        <span class="brand-name">Pinjam TI</span>
      </div>
    </div>

    <div class="login-scene-copy">
      <h1>Peminjaman perangkat TI Divre III Palembang</h1>
      <p>Kelola stok perangkat kerja serta proses peminjaman di lingkungan PT Kereta Api Indonesia Divre III Palembang.</p>

      <div class="login-facts">
        <div>
          <div class="login-fact-val mono"><?= $unitCount ?></div>
          <div class="login-fact-lbl">Unit terdaftar</div>
        </div>
        <div>
          <div class="login-fact-val mono"><?= $jenisCount ?></div>
          <div class="login-fact-lbl">Jenis perangkat</div>
        </div>
        <div>
          <div class="login-fact-val mono">6</div>
          <div class="login-fact-lbl">Stasiun koridor</div>
        </div>
      </div>
    </div>

    <div class="login-scene-foot mono">
      <span>Koridor operasional Divre III Palembang</span>
      <span id="liveWibClock"><?= e(date('H:i')) ?> WIB</span>
    </div>
  </section>

  <main class="login-panel">
    <div class="login-box">
      <h2>Masuk</h2>
      <p class="sub">Gunakan akun dinas PT KAI Divre III Palembang</p>

      <?php if ($error !== ''): ?>
        <div class="alert alert-error" role="alert">
          <span><?= e($error) ?></span>
        </div>
      <?php endif; ?>

      <form method="post" action="login.php" id="loginForm">
        <?= csrf_field() ?>
        <div class="form-group">
          <label for="email">Email dinas</label>
          <div class="input-icon-group">
            <span class="lead-ico"><?= ui_icon('mail', 'ico') ?></span>
            <input type="email" id="email" name="email" value="<?= e($emailVal) ?>" class="form-control" placeholder="nama@kai.id" autocomplete="username" required>
          </div>
        </div>

        <div class="form-group">
          <label for="password">Kata sandi</label>
          <div class="input-icon-group">
            <span class="lead-ico"><?= ui_icon('lock', 'ico') ?></span>
            <input type="password" id="password" name="password" class="form-control" placeholder="Kata sandi" autocomplete="current-password" required>
            <button type="button" class="eye-btn" id="pwEyeBtn" aria-label="Tampilkan kata sandi" aria-pressed="false">
              <?= ui_icon('eye', 'ico') ?>
            </button>
          </div>
        </div>

        <button type="submit" class="btn-primary btn-lg" style="width:100%;">
          <span>Masuk</span>
          <?= ui_icon('arrow-right', 'ico') ?>
        </button>
      </form>

      <div class="demo-section">
        <div class="demo-hint">Masuk cepat dengan akun uji coba</div>
        <div class="demo-cards">
          <button type="button" class="demo-btn" onclick="quickDemo('pegawai@kai.id','pegawai123')">
            <span class="demo-btn-role">Pegawai</span>
            <span class="demo-btn-mail mono">pegawai@kai.id</span>
          </button>
          <button type="button" class="demo-btn" onclick="quickDemo('admin@kai.id','admin123')">
            <span class="demo-btn-role">Admin TI</span>
            <span class="demo-btn-mail mono">admin@kai.id</span>
          </button>
        </div>
      </div>

      <div class="login-unit-foot">
        Unit Sistem Informasi, PT KAI (Persero) Divre III Palembang
      </div>
    </div>
  </main>

  <script src="assets/js/live-bg.js?v=7"></script>
  <script src="assets/js/app.js?v=7"></script>
  <script>
    const pw = document.getElementById('password');
    const pwEyeBtn = document.getElementById('pwEyeBtn');
    if (pw && pwEyeBtn) {
      pwEyeBtn.addEventListener('click', () => {
        const show = pw.type === 'password';
        pw.type = show ? 'text' : 'password';
        pwEyeBtn.setAttribute('aria-pressed', show ? 'true' : 'false');
        pwEyeBtn.setAttribute('aria-label', show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
      });
    }
    function quickDemo(e, p) {
      document.getElementById('email').value = e;
      document.getElementById('password').value = p;
      document.getElementById('loginForm').submit();
    }
  </script>
</body>
</html>
