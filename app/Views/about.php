<?php
if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
$active = 'about';
$title = 'JEMBAR / Tentang & Aduan';
$breadcrumb = 'Tentang & Aduan';
$user = isset($full_name) ? (string)$full_name : '';
$role = isset($role) ? (string)$role : '';
$csrf_token = isset($csrf_token) ? (string)$csrf_token : '';
$isManager = in_array($role, ['superadmin', 'admin'], true);
$reports = isset($reports) && is_array($reports) ? $reports : [];
$flash = isset($flash) && is_array($flash) ? $flash : null;

$statusLabels = [
    'open' => ['label' => 'Terbuka', 'bg' => '#fef2f2', 'color' => '#991b1b'],
    'in_progress' => ['label' => 'Diproses', 'bg' => '#fffbeb', 'color' => '#92400e'],
    'resolved' => ['label' => 'Selesai', 'bg' => '#f0fdf4', 'color' => '#166534'],
];

ob_start();
?>
<style>
  .about-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px;margin-bottom:20px}
  .about-card{background:#fff;border:1px solid var(--border-subtle,#e2e8f0);border-radius:12px;padding:18px 20px;box-shadow:var(--shadow-soft,0 1px 3px rgba(0,0,0,.05))}
  .about-card h2{margin:0 0 10px 0;font-size:1.05rem;color:#0f172a}
  .about-kv{display:grid;grid-template-columns:130px 1fr;gap:8px 12px;font-size:.88rem;line-height:1.5}
  .about-kv dt{color:#64748b;font-weight:600}
  .about-kv dd{margin:0;color:#0f172a}
  .about-pill{display:inline-block;padding:3px 9px;border-radius:999px;font-size:.76rem;font-weight:600}
  .toast-box{padding:10px 14px;border-radius:8px;font-size:.9rem;margin-bottom:14px}
  .toast-err{background:#fef2f2;border:1px solid #fecaca;color:#991b1b}
  .toast-ok{background:#f0fdf4;border:1px solid #86efac;color:#166534}
</style>

<?php if ($flash !== null): ?>
  <div class="toast-box <?= ($flash['type'] ?? '') === 'error' ? 'toast-err' : 'toast-ok' ?>" role="alert">
    <?= e($flash['msg'] ?? '') ?>
  </div>
<?php endif; ?>

<section class="about-grid">
  <div class="about-card">
    <h2>Tentang Aplikasi JEMBAR</h2>
    <p style="margin:0 0 12px 0;font-size:.89rem;color:#334155;line-height:1.55;">
      <strong>JEMBAR</strong> (<em>Jejaring Elektronik Manajemen Berkas &amp; Arsip</em>) adalah sistem drive kegiatan internal berbasis jaringan LAN untuk mendukung kolaborasi dokumen antar Tim Kerja di <strong>BPS Kabupaten Jember</strong> secara aman, cepat, dan teraudit.
    </p>
    <dl class="about-kv">
      <dt>Versi Sistem</dt><dd>1.2.0 (LAN Production)</dd>
      <dt>Arsitektur</dt><dd>PHP <?= e(PHP_VERSION) ?> Native MVC + MySQL (PDO)</dd>
      <dt>Fitur Utama</dt><dd>RBAC 7 Tim Kerja, Pratinjau Dokumen Universal, Editor CSV, Edit Lokal Office (WebDAV), Backup &amp; Restore, Audit Logs</dd>
      <dt>Kepatuhan</dt><dd>SOP Internal &amp; UU No. 16 Tahun 1997 tentang Statistik (penyimpanan fisik terisolasi di luar web root, tanpa cloud publik)</dd>
    </dl>
  </div>

  <div class="about-card">
    <h2>Informasi Pengembang</h2>
    <p style="margin:0 0 12px 0;font-size:.89rem;color:#334155;line-height:1.55;">
      Dikembangkan dan dikelola secara internal untuk menunjang tata kelola arsip digital dan Zona Integritas BPS Kabupaten Jember.
    </p>
    <dl class="about-kv">
      <dt>Unit Pengelola</dt><dd>Tim Pengolahan dan Layanan Statistik (IT) — BPS Kabupaten Jember</dd>
      <dt>Lingkungan</dt><dd>Laragon Windows Server / LAN Kantor (<code><?= e($_SERVER['HTTP_HOST'] ?? 'jembar.test') ?></code>)</dd>
      <dt>Dukungan Teknis</dt><dd>Hubungi Administrator JEMBAR atau kirim laporan bug melalui formulir aduan di bawah ini.</dd>
    </dl>
  </div>
</section>

<section class="about-card" style="margin-bottom:20px;">
  <h2>Aduan &amp; Laporan Temuan Bug</h2>
  <p style="margin:0 0 14px 0;font-size:.86rem;color:#64748b;">
    Menemukan error, tampilan terpotong, kendala hak akses, atau punya saran perbaikan? Sampaikan di sini agar dapat segera ditindaklanjuti oleh Administrator/Pengembang.
  </p>
  <form action="/about/report" method="post" style="display:grid;gap:12px;max-width:760px;">
    <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;">
      <div class="form-group" style="margin:0;">
        <label for="bug_category">Kategori</label>
        <select id="bug_category" name="category" required style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:6px;">
          <option value="Bug / Error">Bug / Error</option>
          <option value="Tampilan / UI">Tampilan / UI</option>
          <option value="Hak Akses / RBAC">Hak Akses / RBAC</option>
          <option value="Saran Fitur">Saran Fitur</option>
        </select>
      </div>
      <div class="form-group" style="margin:0;">
        <label for="bug_page">Halaman / Lokasi (opsional)</label>
        <input type="text" id="bug_page" name="page_url" placeholder="Mis. /folder/5 atau tombol Edit Lokal" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:6px;">
      </div>
    </div>
    <div class="form-group" style="margin:0;">
      <label for="bug_subject">Judul / Ringkasan Masalah</label>
      <input type="text" id="bug_subject" name="subject" required minlength="4" maxlength="150" placeholder="Contoh: Gagal pratinjau file XLSX di folder Produksi" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:6px;">
    </div>
    <div class="form-group" style="margin:0;">
      <label for="bug_desc">Deskripsi Detail &amp; Langkah Kejadian</label>
      <textarea id="bug_desc" name="description" required minlength="8" rows="4" placeholder="Jelaskan kronologi, pesan error yang muncul, dan nama berkas jika ada..." style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:6px;font-family:inherit;"></textarea>
    </div>
    <div>
      <button type="submit" class="btn btn-primary">Kirim Aduan</button>
    </div>
  </form>
</section>

<section class="about-card">
  <h2><?= $isManager ? 'Daftar Seluruh Aduan Masuk' : 'Riwayat Aduan Anda' ?></h2>
  <?php if (empty($reports)): ?>
    <p style="margin:0;color:#64748b;font-size:.88rem;">Belum ada laporan aduan atau temuan bug yang tercatat.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table style="width:100%;border-collapse:collapse;font-size:.85rem;">
        <thead>
          <tr style="background:#f8fafc;border-bottom:1px solid #e2e8f0;text-align:left;">
            <th style="padding:8px 10px;white-space:nowrap;">WAKTU</th>
            <?php if ($isManager): ?>
              <th style="padding:8px 10px;white-space:nowrap;">PELAPOR</th>
            <?php endif; ?>
            <th style="padding:8px 10px;white-space:nowrap;">KATEGORI</th>
            <th style="padding:8px 10px;">RINGKASAN &amp; DETAIL</th>
            <th style="padding:8px 10px;white-space:nowrap;">STATUS</th>
            <?php if ($isManager): ?>
              <th style="padding:8px 10px;white-space:nowrap;">TINDAK LANJUT</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($reports as $rep): ?>
            <?php
              $stKey = (string)($rep['status'] ?? 'open');
              $stMeta = $statusLabels[$stKey] ?? $statusLabels['open'];
            ?>
            <tr style="border-bottom:1px solid #f1f5f9;vertical-align:top;">
              <td style="padding:10px;white-space:nowrap;color:#64748b;"><?= e((string)($rep['created_at'] ?? '')) ?></td>
              <?php if ($isManager): ?>
                <td style="padding:10px;white-space:nowrap;">
                  <strong><?= e((string)($rep['username'] ?? '-')) ?></strong>
                </td>
              <?php endif; ?>
              <td style="padding:10px;white-space:nowrap;">
                <span class="about-pill" style="background:#eff6ff;color:#1d4ed8;"><?= e((string)($rep['category'] ?? '')) ?></span>
              </td>
              <td style="padding:10px;min-width:260px;">
                <div style="font-weight:600;color:#0f172a;"><?= e((string)($rep['subject'] ?? '')) ?></div>
                <?php if (!empty($rep['page_url'])): ?>
                  <div style="font-size:.78rem;color:#64748b;margin-top:2px;">Lokasi: <?= e((string)$rep['page_url']) ?></div>
                <?php endif; ?>
                <div style="color:#334155;margin-top:4px;white-space:pre-wrap;"><?= e((string)($rep['description'] ?? '')) ?></div>
                <?php if (!empty($rep['admin_note'])): ?>
                  <div style="margin-top:6px;padding:6px 8px;background:#f8fafc;border-left:3px solid #3b82f6;font-size:.8rem;color:#1e293b;">
                    Catatan Admin: <?= e((string)$rep['admin_note']) ?>
                  </div>
                <?php endif; ?>
              </td>
              <td style="padding:10px;white-space:nowrap;">
                <span class="about-pill" style="background:<?= e($stMeta['bg']) ?>;color:<?= e($stMeta['color']) ?>;">
                  <?= e($stMeta['label']) ?>
                </span>
              </td>
              <?php if ($isManager): ?>
                <td style="padding:10px;white-space:nowrap;">
                  <form action="/about/report-status" method="post" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
                    <input type="hidden" name="report_id" value="<?= e((string)($rep['id'] ?? '')) ?>">
                    <select name="status" style="padding:4px 6px;border:1px solid #cbd5e1;border-radius:6px;font-size:.8rem;">
                      <option value="open" <?= $stKey === 'open' ? 'selected' : '' ?>>Terbuka</option>
                      <option value="in_progress" <?= $stKey === 'in_progress' ? 'selected' : '' ?>>Diproses</option>
                      <option value="resolved" <?= $stKey === 'resolved' ? 'selected' : '' ?>>Selesai</option>
                    </select>
                    <input type="text" name="admin_note" value="<?= e((string)($rep['admin_note'] ?? '')) ?>" placeholder="Catatan..." style="padding:4px 7px;border:1px solid #cbd5e1;border-radius:6px;font-size:.8rem;width:130px;">
                    <button type="submit" class="btn btn-primary" style="padding:4px 10px;font-size:.78rem;">Simpan</button>
                  </form>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
