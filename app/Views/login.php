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
<link rel="stylesheet" href="/assets/jembar.css">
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
        <input type="text" id="username" name="username" required>
      </div>
      <div class="form-group">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" required>
      </div>
      <button type="submit" class="btn btn-primary">Masuk</button>
    </form>
  </div>
</div>
</body>
</html>
