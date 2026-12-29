<?php
if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
$title = isset($title) ? $title : 'JEMBAR — Jejaring Elektronik Manajemen Berkas & Arsip';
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
} elseif ($active === 'account') {
    $breadcrumbText = 'Ganti Password';
}
$host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'jembar.test';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($title) ?></title>
<link rel="stylesheet" href="/assets/jembar.css?v=<?= (int) @filemtime(__DIR__ . '/../../public/assets/jembar.css') ?>">
<style>
@media (max-width: 768px) {
  .topbar .host-indicator { display: none; }
  .topbar .topbar-title { font-size: 1rem; }
}
</style>
</head>
<body>
<div class="app-shell">
  <aside class="sidebar">
  <button type="button" class="btn close-menu-btn" onclick="document.querySelector('.sidebar').classList.remove('open')">✕ Tutup</button>
    <div class="brand">JEMBAR — Jejaring Elektronik Manajemen Berkas & Arsip</div>
    <nav>
      <a href="/dashboard" class="<?= $active === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
      <a href="/account/password" class="<?= $active === 'account' ? 'active' : '' ?>">Ganti Password</a>
      <?php if ($showUsers): ?>
        <a href="/users" class="<?= $active === 'users' ? 'active' : '' ?>">Kelola Pengguna</a>
      <?php endif; ?>
      <?php if ($role === 'superadmin'): ?>
        <a href="/backup" class="<?= $active === 'backup' ? 'active' : '' ?>">Backup &amp; Restore</a>
      <?php endif; ?>
      <a href="/trash" class="<?= $active === 'trash' ? 'active' : '' ?>">Folder Hapus</a>
      <a href="/about" class="<?= $active === 'about' ? 'active' : '' ?>">Tentang &amp; Aduan</a>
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
  <div class="sidebar-overlay" style="position:fixed;display:none;" onclick="document.querySelector('.sidebar').classList.remove('open'); document.querySelector('.sidebar-overlay').classList.add('hidden')"></div>
  <div>
<header class="topbar">
  <div class="topbar-meta">
    <button type="button" class="btn mobile-menu-btn" title="Tampilkan/Sembunyikan Sidebar">☰ Menu</button>
    <strong class="topbar-title"><?= e($title) ?></strong>
  </div>
  <div class="topbar-actions">
    <span class="host-indicator"><span class="host-dot"></span><?= e($host) ?></span>
    <div class="user"><?= e($user) ?> <span class="badge badge-<?= e($role) ?>"><?= e($role) ?></span></div>
    <form action="/logout" method="post">
      <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
      <button type="submit" class="btn btn-primary" style="padding:6px 12px;font-size:.82rem;">Logout</button>
    </form>
  </div>
</header>
    <main class="content">
      <?= isset($content) ? $content : '' ?>
    </main>
  </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
  var shell = document.querySelector('.app-shell');
  var sidebar = document.querySelector('.sidebar');
  var overlay = document.querySelector('.sidebar-overlay');
  var mobileMenuBtn = document.querySelector('.mobile-menu-btn');

  function toggleSidebar() {
    if (!shell || !sidebar) return;
    if (window.innerWidth <= 768) {
      sidebar.classList.toggle('open');
      if (overlay) {
        if (sidebar.classList.contains('open')) {
          overlay.classList.remove('hidden');
        } else {
          overlay.classList.add('hidden');
        }
      }
    } else {
      shell.classList.toggle('sidebar-collapsed');
      localStorage.setItem('jembar_sidebar_collapsed', shell.classList.contains('sidebar-collapsed') ? '1' : '0');
    }
  }

  if (mobileMenuBtn) {
    mobileMenuBtn.addEventListener('click', toggleSidebar);
  }

  if (overlay) {
    overlay.addEventListener('click', function() {
      sidebar.classList.remove('open');
      overlay.classList.add('hidden');
    });
  }

  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape' && sidebar && sidebar.classList.contains('open')) {
      sidebar.classList.remove('open');
      if (overlay) overlay.classList.add('hidden');
    }
  });

  (function () {
    if (shell && window.innerWidth > 768 && localStorage.getItem('jembar_sidebar_collapsed') === '1') {
      shell.classList.add('sidebar-collapsed');
    }
  })();
});
</script>
</body>
</html>
