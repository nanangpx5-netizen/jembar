<?php
if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
$title = 'JEMBAR — Folder Hapus (Trash)';
$active = 'dashboard';
$user = isset($full_name) ? (string)$full_name : '';
$role = isset($role) ? (string)$role : '';
$csrf_token = isset($csrf_token) ? (string)$csrf_token : '';
$error = isset($error) ? (string)$error : '';
$success = isset($success) ? (string)$success : '';
$trashed = isset($trashed) ? (array)$trashed : [];
?>
<?php if ($error !== ''): ?>
  <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>
<?php if ($success !== ''): ?>
  <div class="alert alert-success"><?= e($success) ?></div>
<?php endif; ?>

<section style="max-width:980px;">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
    <h2 style="margin:0;font-size:1.05rem;font-weight:700;">Folder Hapus (Trash)</h2>
    <a href="/dashboard" class="btn" style="background:#f1f5f9;color:#334155;padding:6px 12px;font-size:.85rem;">Kembali ke Dashboard</a>
  </div>
  <p style="font-size:.88rem;color:var(--muted);margin-bottom:16px;">Berkas yang dihapus dipindahkan ke sini dan dapat dipulihkan kembali ke folder asal oleh administrator atau pemilik folder yang berwenang.</p>

  <div class="table-wrap">
    <table id="trashTable">
      <thead>
        <tr>
          <th style="white-space:nowrap;">Nama Berkas</th>
          <th style="white-space:nowrap;">Folder Asal</th>
          <th style="white-space:nowrap;">Path Asal</th>
          <th style="white-space:nowrap;">Ukuran</th>
          <th style="white-space:nowrap;">Dipindahkan ke Hapus</th>
          <th style="white-space:nowrap;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($trashed)): ?>
          <tr><td colspan="6" style="text-align:center;color:var(--muted);padding:24px;">Folder hapus kosong.</td></tr>
        <?php endif; ?>
        <?php foreach ($trashed as $t): ?>
          <?php
            $mtime = (int)($t['mtime'] ?? 0);
            $delTime = $mtime > 0 ? date('d M Y H:i', $mtime) : '-';
          ?>
          <tr>
            <td style="font-weight:600;white-space:nowrap;">📄 <?= e((string)($t['name'] ?? '')) ?></td>
            <td style="white-space:nowrap;font-size:.85rem;"><?= e((string)($t['folder_name'] ?? '')) ?></td>
            <td style="white-space:nowrap;font-size:.82rem;color:var(--muted);"><?= e((string)($t['path'] !== '' ? $t['path'] : '/')) ?></td>
            <td style="white-space:nowrap;font-size:.85rem;"><?php $b=(float)($t['size'] ?? 0); if($b<1024){echo number_format($b,0,',','.').' B';}elseif($b<1048576){echo number_format($b/1024,1,',','.').' KB';}else{echo number_format($b/1048576,1,',','.').' MB';} ?></td>
            <td style="white-space:nowrap;font-size:.82rem;color:var(--muted);"><?= e($delTime) ?></td>
            <td style="white-space:nowrap;">
              <form action="/restore" method="post" style="display:inline;margin:0;" onsubmit="return confirm('Pulihkan berkas ini kembali ke folder asal?');">
                <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
                <input type="hidden" name="folder_id" value="<?= e((string)($t['folder_id'] ?? '')) ?>">
                <input type="hidden" name="physical_name" value="<?= e((string)($t['physical_name'] ?? '')) ?>">
                <input type="hidden" name="path" value="<?= e((string)($t['parent'] ?? '')) ?>">
                <input type="hidden" name="file_name" value="<?= e((string)($t['name'] ?? '')) ?>">
                <button type="submit" class="btn" style="background:#eff6ff;color:#1d4ed8;padding:4px 8px;font-size:.8rem;">Pulihkan</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
