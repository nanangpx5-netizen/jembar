<?php
if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
$title = isset($title) ? $title : 'JEMBAR — Drive Kegiatan LAN BPS Kabupaten Jember';
$active = isset($active) ? $active : '';
$user = isset($user) ? $user : '';
$role = isset($role) ? $role : '';
$csrf_token = isset($csrf_token) ? $csrf_token : '';
$showUsers = in_array($role, ['superadmin', 'admin'], true);
$breadcrumbText = '';
if (isset($breadcrumb) && $breadcrumb !== '') {
    $breadcrumbText = $breadcrumb;
} elseif ($active === 'dashboard') {
    $breadcrumbText = 'Dashboard';
} elseif ($active === 'users') {
    $breadcrumbText = 'Manajemen Pengguna';
}
$host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'jembar.test';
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
<div class="app-shell">
  <aside class="sidebar">
  <button type="button" class="btn close-menu-btn" onclick="document.querySelector('.sidebar').classList.remove('open')">✕ Tutup</button>
    <div class="brand">JEMBAR — Drive Kegiatan LAN BPS Kabupaten Jember</div>
    <nav>
      <a href="/dashboard" class="<?= $active === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
      <?php if ($showUsers): ?>
        <a href="/users" class="<?= $active === 'users' ? 'active' : '' ?>">Kelola Pengguna</a>
      <?php endif; ?>
    </nav>
    <div class="status">LAN Aktif (<?= e($host) ?>)</div>
    <div style="margin-top:auto;">
      <div class="user" style="color:#cbd5e1;font-size:.85rem;"><?= e($user) ?> <span class="badge badge-<?= e($role) ?>"><?= e($role) ?></span></div>
      <form action="/logout" method="post" style="margin-top:8px;">
        <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
        <button type="submit" class="btn btn-primary" style="width:100%;">Logout</button>
      </form>
    </div>
  </aside>
  <div>
<header class="topbar">
  <button type="button" class="btn mobile-menu-btn" onclick="toggleJembarSidebar()" title="Tampilkan/Sembunyikan Sidebar">☰ Menu</button>
  <div class="topbar-meta">
    <div class="breadcrumb">JEMBAR<?= $breadcrumbText !== '' ? ' / ' . e($breadcrumbText) : '' ?></div>
    <span class="host-indicator"><span class="host-dot"></span><?= e($host) ?></span>
  </div>
  <div class="topbar-actions">
    <strong><?= e($title) ?></strong>
    <div class="user"><?= e($user) ?> <span class="badge badge-<?= e($role) ?>"><?= e($role) ?></span></div>
    <form action="/logout" method="post">
      <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
      <button type="submit" class="btn btn-primary">Logout</button>
    </form>
  </div>
</header>
    <main class="content">
      <?= isset($content) ? $content : '' ?>
    </main>
  </div>
</div>
<script>
(function () {
  var shell = document.querySelector('.app-shell');
  if (shell && window.innerWidth > 768 && localStorage.getItem('jembar_sidebar_collapsed') === '1') {
    shell.classList.add('sidebar-collapsed');
  }
})();
function toggleJembarSidebar() {
  var shell = document.querySelector('.app-shell');
  var sidebar = document.querySelector('.sidebar');
  if (!shell || !sidebar) return;
  if (window.innerWidth <= 768) {
    sidebar.classList.toggle('open');
  } else {
    shell.classList.toggle('sidebar-collapsed');
    localStorage.setItem('jembar_sidebar_collapsed', shell.classList.contains('sidebar-collapsed') ? '1' : '0');
  }
}
</script>
</body>
</html>
