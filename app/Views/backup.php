<?php
if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
$title = 'JEMBAR — Manajemen Backup';
$active = 'backup';
$backups = isset($backups) ? (array)$backups : [];
$csrf_token = isset($csrf_token) ? (string)$csrf_token : '';
$error = isset($error) ? (string)$error : '';
$success = isset($success) ? (string)$success : '';

function jembar_format_size(int $bytes): string {
    if ($bytes < 1024) { return $bytes . ' B'; }
    if ($bytes < 1048576) { return number_format($bytes / 1024, 1, ',', '.') . ' KB'; }
    if ($bytes < 1073741824) { return number_format($bytes / 1048576, 1, ',', '.') . ' MB'; }
    return number_format($bytes / 1073741824, 1, ',', '.') . ' GB';
}
?>
<?php if ($error !== ''): ?>
  <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>
<?php if (isset($_SESSION['flash']) && is_array($_SESSION['flash']) && (($_SESSION['flash']['type'] ?? '') === 'success')): ?>
  <div class="alert alert-success"><?= e((string)($_SESSION['flash']['msg'] ?? '')) ?></div>
<?php unset($_SESSION['flash']); endif; ?>

<section style="max-width:980px;">
  <h2 style="margin:0 0 12px;">Manajemen Backup</h2>
  <p style="font-size:.88rem;color:var(--muted);margin-bottom:16px;">Backup mencakup dump database MySQL dan salinan berkas storage. Simpan di luar direktori web root.</p>

  <div style="display:flex;gap:8px;margin-bottom:16px;align-items:flex-start;">
    <form action="/backup/create" method="post" style="display:flex;gap:8px;align-items:center;">
      <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
      <input type="text" name="label" placeholder="Label backup (opsional)" style="padding:6px 10px;font-size:.88rem;border:1px solid var(--border);border-radius:6px;min-width:220px;">
      <button type="submit" class="btn btn-primary">Buat Backup Sekarang</button>
    </form>
    <span style="font-size:.82rem;color:var(--muted);">Simpan maksimal <?= (int)(getenv('JEMBAR_BACKUP_KEEP') ?: 10) ?> backup terbaru; yang lebih lama dihapus otomatis.</span>
  </div>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th style="white-space:nowrap;">Nama Backup</th>
          <th style="white-space:nowrap;">Dibuat</th>
          <th style="white-space:nowrap;">Status</th>
          <th style="white-space:nowrap;">DB</th>
          <th style="white-space:nowrap;">Storage</th>
          <th style="white-space:nowrap;">Berkas</th>
          <th style="white-space:nowrap;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($backups)): ?>
          <tr><td colspan="7" style="text-align:center;color:var(--muted);padding:24px;">Belum ada backup.</td></tr>
        <?php endif; ?>
        <?php foreach ($backups as $b): ?>
          <?php $isOk = (string)($b['status'] ?? '') === 'ok'; ?>
          <tr>
            <td style="font-weight:600;white-space:nowrap;"><?= e((string)($b['name'] ?? '')) ?></td>
            <td style="white-space:nowrap;font-size:.85rem;color:var(--muted);"><?= e((string)($b['created_at'] ?? '-')) ?></td>
            <td style="white-space:nowrap;">
              <span class="badge <?= $isOk ? 'badge-active' : 'badge-inactive' ?>"><?= e((string)($b['status'] ?? '-')) ?></span>
            </td>
            <td style="white-space:nowrap;font-size:.85rem;"><?= e(jembar_format_size((int)($b['db_size'] ?? 0))) ?></td>
            <td style="white-space:nowrap;font-size:.85rem;"><?= e(jembar_format_size((int)($b['storage_size'] ?? 0))) ?></td>
            <td style="white-space:nowrap;font-size:.85rem;"><?= e((string)($b['files_count'] ?? 0)) ?></td>
            <td style="white-space:nowrap;">
              <form action="/backup/download/<?= e((string)($b['name'] ?? '')) ?>" method="get" style="display:inline;margin:0;">
                <button type="submit" class="btn" style="background:#eff6ff;color:#1d4ed8;padding:4px 8px;font-size:.8rem;">Unduh ZIP</button>
              </form>
              <?php if ($isOk): ?>
                <form action="/backup/restore" method="post" style="display:inline;margin:0;" onsubmit="return confirm('Peringatan: restore akan menimpa database dan berkas storage saat ini. Pastikan Anda telah mencadangkan data terbaru. Lanjutkan?');">
                  <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
                  <input type="hidden" name="backup_name" value="<?= e((string)($b['name'] ?? '')) ?>">
                  <button type="submit" class="btn" style="background:#fdeff0;color:#991b1b;border:1px solid #fecaca;padding:4px 8px;font-size:.8rem;">Restore</button>
                </form>
              <?php endif; ?>
              <form action="/backup/delete" method="post" style="display:inline;margin:0;" onsubmit="return confirm('Hapus backup ini? Tindakan tidak dapat dibatalkan.');">
                <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
                <input type="hidden" name="backup_name" value="<?= e((string)($b['name'] ?? '')) ?>">
                <button type="submit" class="btn btn-danger" style="padding:4px 8px;font-size:.8rem;">Hapus</button>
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
