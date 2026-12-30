<?php
if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
$title = 'JEMBAR — Ganti Password';
$active = 'account';
$user = (string)($user['full_name'] ?? $_SESSION['full_name'] ?? $_SESSION['username'] ?? '');
$role = (string)($user['role'] ?? $_SESSION['role'] ?? '');
$error = isset($error) ? (string)$error : '';
$mustChange = (int)($user['must_change_password'] ?? $_SESSION['must_change_password'] ?? 0) === 1;
$csrf_token = isset($csrf_token) ? (string)$csrf_token : '';

ob_start();
?>
<?php if ($mustChange): ?>
  <div class="alert alert-error" style="margin-bottom:12px;">Anda wajib mengganti password sebelum menggunakan JEMBAR.</div>
<?php endif; ?>
<?php if ($error !== ''): ?>
  <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<section style="max-width:480px;">
  <h2 style="margin:0 0 12px;">Ganti Password</h2>
  <p style="font-size:.85rem;color:var(--muted);margin:0 0 14px;">Halaman ini hanya mengubah password akun Anda sendiri. Ketua Tim tidak dapat mengubah password Ketua Tim lain; reset password akun lain hanya dapat dilakukan admin/superadmin melalui menu Kelola Pengguna.</p>
  <form action="/account/password" method="post">
    <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
    <div class="form-group">
      <label for="old_password">Password saat ini</label>
      <input type="password" id="old_password" name="old_password" required autocomplete="current-password">
    </div>
    <div class="form-group">
      <label for="new_password">Password baru (minimal 10 karakter)</label>
      <input type="password" id="new_password" name="new_password" required minlength="10" autocomplete="new-password">
    </div>
    <div class="form-group">
      <label for="confirm_password">Konfirmasi password baru</label>
      <input type="password" id="confirm_password" name="confirm_password" required minlength="10" autocomplete="new-password">
    </div>
    <button type="submit" class="btn btn-primary">Simpan Password Baru</button>
  </form>
</section>
<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
