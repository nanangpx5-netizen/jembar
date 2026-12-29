<?php
if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
$title = isset($title) ? $title : 'JEMBAR — Drive Kegiatan LAN BPS Kabupaten Jember';
$error = isset($error) ? $error : '';
$csrf_token = isset($csrf_token) ? $csrf_token : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($title) ?></title>
<link rel="stylesheet" href="/assets/jembar.css?v=<?= (int) @filemtime(__DIR__ . '/../../public/assets/jembar.css') ?>">
<link rel="icon" href="/favicon.svg">
</head>
<body>
<div class="login-wrap">
  <div class="login-card">
    <h1><?= e($title) ?></h1>
    <?php if ($error !== ''): ?>
      <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>
    <form action="/login" method="post">
      <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
      <div class="form-group">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" required autofocus autocomplete="username">
      </div>
      <div class="form-group">
        <label for="password">Password</label>
        <div style="display:flex;align-items:center;gap:6px;">
          <input type="password" id="password" name="password" required autocomplete="current-password" style="flex:1;">
          <button type="button" aria-label="Tampilkan atau sembunyikan password" onclick="var p=document.getElementById('password');p.type=p.type==='password'?'text':'password';this.textContent=p.type==='password'?'Lihat':'Sembunyi';">Lihat</button>
        </div>
      </div>
      <p style="font-size:.8rem;color:var(--muted);margin:8px 0 12px;">Hubungi admin bila lupa kata sandi</p>
      <button type="submit" class="btn btn-primary">Masuk</button>
    </form>
  </div>
</div>
</body>
</html>
