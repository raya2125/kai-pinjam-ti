<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/icons.php';

if (current_user()) {
    redirect('dashboard.php');
}

$error = '';
$emailVal = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!check_csrf()) {
        $error = 'Sesi formulir tidak valid. Silakan muat ulang halaman.';
    } else {
        $emailVal = trim((string)($_POST['email'] ?? ''));
        $pw = (string)($_POST['password'] ?? '');
        $st = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $st->execute([$emailVal]);
        $u = $st->fetch();
        if ($u && verify_pw($pw, $u['password_hash'])) {
            if (strpos($u['password_hash'], 'sha256:') === 0) {
                db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($pw, PASSWORD_DEFAULT), $u['id']]);
            }
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$u['id'];
            redirect('dashboard.php');
        }
        $error = 'Email atau kata sandi tidak sesuai.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Masuk - Pinjam TI PT KAI Divre III Palembang</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css?v=2">
</head>
<body class="login-page">
  <section class="login-hero">
    <div class="login-hero-inner">
      <div class="login-brand-row">
        <span class="login-kai-box"><?= kai_logo_svg(28) ?></span>
        <span class="login-app-name">Pinjam TI</span>
      </div>
    </div>

    <div class="login-hero-inner">
      <span class="login-kicker">PT Kereta Api Indonesia (Persero) &bull; Divre III Palembang</span>
      <h1>Sistem Peminjaman &amp; Pengembalian Perangkat TI</h1>
      <p>Kelola peminjaman laptop operasional, proyektor, modem, scanner boarding, dan aksesoris TI secara transparan, cepat, dan tercatat otomatis.</p>

      <div class="login-highlights">
        <div class="login-hl-item">
          <strong>Stok Real-time</strong>
          <span>Pantau unit tersedia di tiap lokasi Divre III</span>
        </div>
        <div class="login-hl-item">
          <strong>Persetujuan Cepat</strong>
          <span>Alur persetujuan &amp; deteksi keterlambatan</span>
        </div>
        <div class="login-hl-item">
          <strong>Bukti PDF Resmi</strong>
          <span>Cetak formulir serah terima ber-kop PT KAI</span>
        </div>
      </div>
    </div>

    <div class="login-corridor-bar">
      <?= ui_icon('train', 'ico-sm') ?>
      <span>Koridor Divre III:</span>
      <span>PLG</span> &rarr; <span>KPT</span> &rarr; <span>PBM</span> &rarr; <span>ME</span> &rarr; <span>LT</span> &rarr; <span>LLG</span>
    </div>
  </section>

  <main class="login-panel">
    <div class="login-box">
      <h2>Selamat Datang</h2>
      <p class="sub">Masuk menggunakan akun dinas PT KAI Divre III Palembang untuk melanjutkan.</p>

      <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="login.php">
        <?= csrf_field() ?>
        <div class="form-group">
          <label for="email">Email Dinas</label>
          <div class="input-icon-group">
            <span class="lead-ico"><?= ui_icon('mail', 'ico-sm') ?></span>
            <input type="email" id="email" name="email" value="<?= e($emailVal) ?>" class="form-control" placeholder="nama@kai.id" required>
          </div>
        </div>

        <div class="form-group">
          <label for="password">Kata Sandi</label>
          <div class="input-icon-group">
            <span class="lead-ico"><?= ui_icon('lock', 'ico-sm') ?></span>
            <input type="password" id="password" name="password" class="form-control" placeholder="Masukkan kata sandi" required>
            <button type="button" class="eye-btn" id="pwEyeBtn" aria-label="Tampilkan kata sandi">
              <?= ui_icon('eye', 'ico-sm') ?>
            </button>
          </div>
        </div>

        <button type="submit" class="btn-cta" style="width:100%;height:42px;margin-top:6px;">
          <span>Masuk ke Pinjam TI</span>
          <?= ui_icon('arrow-right', 'ico-sm') ?>
        </button>
      </form>

      <div style="margin-top:24px;padding-top:18px;border-top:1px solid var(--border);">
        <div style="font-size:12px;font-weight:700;color:var(--muted);">Akun Demo Siap Pakai (klik untuk isi otomatis)</div>
        <div class="demo-cards">
          <button type="button" class="demo-card-btn" onclick="fillDemo('pegawai@kai.id','pegawai123')">
            <strong>Pegawai</strong>
            <span>pegawai@kai.id</span>
          </button>
          <button type="button" class="demo-card-btn" onclick="fillDemo('admin@kai.id','admin123')">
            <strong>Admin TI</strong>
            <span>admin@kai.id</span>
          </button>
        </div>
      </div>

      <div style="margin-top:22px;font-size:11.5px;color:var(--muted);text-align:center;">
        Unit Sistem Informasi &bull; PT KAI (Persero) Divre III Palembang
      </div>
    </div>
  </main>

  <script>
    const pw = document.getElementById('password');
    document.getElementById('pwEyeBtn').addEventListener('click', () => {
      pw.type = pw.type === 'password' ? 'text' : 'password';
    });
    function fillDemo(e, p) {
      document.getElementById('email').value = e;
      document.getElementById('password').value = p;
    }
  </script>
</body>
</html>
