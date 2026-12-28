<?php
require_once __DIR__ . '/includes/auth.php';

if (current_user()) {
    redirect('dashboard.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!check_csrf()) {
        $error = 'Sesi formulir tidak valid.';
    } else {
        $email = trim((string)($_POST['email'] ?? ''));
        $pw = (string)($_POST['password'] ?? '');
        $st = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $st->execute([$email]);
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
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500&family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <div class="login-wrap">
    <div class="login-box">
      <div class="brand" style="border-bottom:none;padding:0 0 20px;">
        <div class="brand-mark">KAI</div>
        <div>
          <div class="brand-title">Pinjam TI</div>
          <div class="brand-sub">PT KAI Divre III Palembang</div>
        </div>
      </div>

      <h1 style="margin:0 0 6px;font-size:20px;font-weight:500;">Masuk ke sistem</h1>
      <p style="margin:0 0 20px;font-size:13.5px;color:#4b5565;">Aplikasi peminjaman dan pengembalian perangkat TI.</p>

      <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="login.php">
        <?= csrf_field() ?>
        <div class="form-group">
          <label for="email">Email</label>
          <input type="email" id="email" name="email" class="form-control" placeholder="nama@kai.id" required>
        </div>
        <div class="form-group">
          <label for="password">Kata sandi</label>
          <input type="password" id="password" name="password" class="form-control" placeholder="Masukkan kata sandi" required>
        </div>
        <button type="submit" class="btn" style="width:100%;">Masuk</button>
      </form>

      <div style="margin-top:20px;padding-top:16px;border-top:1px solid rgba(17,24,39,0.08);font-size:12px;color:#6b7487;">
        <div>Akun demo</div>
        <div class="demo-row">
          <button type="button" class="btn-outline btn-sm" onclick="fillDemo('pegawai@kai.id','pegawai123')">Pegawai</button>
          <button type="button" class="btn-outline btn-sm" onclick="fillDemo('admin@kai.id','admin123')">Admin TI</button>
        </div>
      </div>
    </div>
  </div>
  <script>
    function fillDemo(e, p) {
      document.getElementById('email').value = e;
      document.getElementById('password').value = p;
    }
  </script>
</body>
</html>
