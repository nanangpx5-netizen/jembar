<?php
if (!function_exists('e')) {
    function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
$title = isset($title) ? $title : 'JEMBAR — Jejaring Elektronik Manajemen Berkas & Arsip';
$error = isset($error) ? $error : '';
$csrf_token = isset($csrf_token) ? $csrf_token : '';
$host = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : 'jembar.test';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($title) ?></title>
<link rel="stylesheet" href="/assets/jembar.css?v=<?= (int) @filemtime(__DIR__ . '/../../public/assets/jembar.css') ?>">
<link rel="icon" href="/favicon.svg">
<style>
  *, *::before, *::after { box-sizing: border-box; }
  body.login-body {
    margin: 0;
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background:
      radial-gradient(circle at 12% 18%, rgba(37, 99, 235, 0.14), transparent 38%),
      radial-gradient(circle at 88% 82%, rgba(14, 165, 233, 0.12), transparent 40%),
      linear-gradient(135deg, #eef2ff 0%, #f8fafc 55%, #e2e8f0 100%);
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    color: #0f172a;
  }
  .auth-shell {
    width: 100%;
    max-width: 900px;
    background: #ffffff;
    border-radius: 18px;
    border: 1px solid rgba(203, 213, 225, 0.8);
    box-shadow: 0 24px 55px rgba(15, 23, 42, 0.12);
    display: grid;
    grid-template-columns: 1.05fr 1fr;
    overflow: hidden;
  }
  .auth-brand {
    background: linear-gradient(155deg, #0b1630 0%, #172554 55%, #1d4ed8 100%);
    color: #ffffff;
    padding: 40px 36px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    position: relative;
  }
  .auth-pill {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: rgba(255, 255, 255, 0.13);
    border: 1px solid rgba(255, 255, 255, 0.24);
    padding: 6px 12px;
    border-radius: 999px;
    font-size: 0.74rem;
    font-weight: 600;
    letter-spacing: 0.5px;
    text-transform: uppercase;
    width: fit-content;
  }
  .auth-logo-row {
    display: flex;
    align-items: center;
    gap: 14px;
    margin-top: 26px;
  }
  .auth-logo-icon {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    background: rgba(255, 255, 255, 0.15);
    border: 1px solid rgba(255, 255, 255, 0.28);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
  }
  .auth-brand h1 {
    margin: 0;
    font-size: 1.75rem;
    font-weight: 800;
    letter-spacing: -0.4px;
    line-height: 1.15;
  }
  .auth-brand-sub {
    margin: 6px 0 0 0;
    font-size: 0.92rem;
    color: #dbeafe;
    line-height: 1.45;
  }
  .auth-features {
    list-style: none;
    padding: 0;
    margin: 28px 0 24px 0;
    display: grid;
    gap: 12px;
  }
  .auth-features li {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    font-size: 0.87rem;
    color: #e2e8f0;
    line-height: 1.45;
  }
  .auth-features svg { flex-shrink: 0; margin-top: 2px; color: #60a5fa; }
  .auth-brand-foot {
    border-top: 1px solid rgba(255, 255, 255, 0.18);
    padding-top: 14px;
    font-size: 0.78rem;
    color: #bfdbfe;
  }
  .auth-form-pane {
    padding: 42px 38px;
    display: flex;
    flex-direction: column;
    justify-content: center;
  }
  .auth-form-pane h2 {
    margin: 0 0 6px 0;
    font-size: 1.4rem;
    font-weight: 700;
    color: #0f172a;
  }
  .auth-form-desc {
    margin: 0 0 24px 0;
    font-size: 0.88rem;
    color: #64748b;
  }
  .auth-alert {
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #991b1b;
    padding: 10px 13px;
    border-radius: 8px;
    font-size: 0.86rem;
    margin-bottom: 18px;
  }
  .auth-field { margin-bottom: 16px; }
  .auth-field label {
    display: block;
    font-size: 0.83rem;
    font-weight: 600;
    color: #334155;
    margin-bottom: 6px;
  }
  .input-icon-wrap {
    position: relative;
    display: flex;
    align-items: center;
  }
  .input-icon-left {
    position: absolute;
    left: 12px;
    color: #94a3b8;
    pointer-events: none;
    display: flex;
  }
  .input-icon-wrap input {
    width: 100%;
    padding: 11px 40px 11px 38px;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    font-size: 0.94rem;
    color: #0f172a;
    background: #f8fafc;
    transition: border-color .15s, background .15s, box-shadow .15s;
  }
  .input-icon-wrap input:focus {
    outline: none;
    background: #ffffff;
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
  }
  .pw-toggle-btn {
    position: absolute;
    right: 8px;
    background: transparent;
    border: none;
    color: #64748b;
    cursor: pointer;
    padding: 6px;
    border-radius: 6px;
    display: flex;
    align-items: center;
    justify-content: center;
  }
  .pw-toggle-btn:hover { color: #0f172a; background: #e2e8f0; }
  .auth-submit {
    width: 100%;
    padding: 12px 16px;
    border: none;
    border-radius: 10px;
    background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
    color: #ffffff;
    font-size: 0.95rem;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    box-shadow: 0 6px 16px rgba(37, 99, 235, 0.25);
    transition: transform .1s, box-shadow .15s;
    margin-top: 6px;
  }
  .auth-submit:hover { box-shadow: 0 8px 20px rgba(37, 99, 235, 0.34); }
  .auth-submit:active { transform: translateY(1px); }
  .auth-foot {
    margin-top: 20px;
    padding-top: 14px;
    border-top: 1px solid #f1f5f9;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    font-size: 0.78rem;
    color: #64748b;
  }
  .lan-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: #065f46;
    background: #ecfdf5;
    padding: 3px 9px;
    border-radius: 999px;
    font-weight: 600;
  }
  .lan-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #10b981;
  }
  @media (max-width: 768px) {
    .auth-shell { grid-template-columns: 1fr; max-width: 440px; }
    .auth-brand { padding: 26px 24px; }
    .auth-features { display: none; }
    .auth-brand-foot { display: none; }
    .auth-form-pane { padding: 28px 24px; }
  }
</style>
</head>
<body class="login-body">
<div class="auth-shell">
  <aside class="auth-brand">
    <div>
      <span class="auth-pill">BPS Kabupaten Jember &bull; Jaringan LAN</span>
      <div class="auth-logo-row">
        <div class="auth-logo-icon" aria-hidden="true">
          <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M4 20h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.93a2 2 0 0 1-1.66-.9l-.82-1.2A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13c0 1.1.9 2 2 2Z"/>
            <path d="M12 10v6"/>
            <path d="m9 13 3 3 3-3"/>
          </svg>
        </div>
        <div>
          <h1>JEMBAR</h1>
          <p class="auth-brand-sub">Jejaring Elektronik Manajemen Berkas &amp; Arsip</p>
        </div>
      </div>
      <ul class="auth-features">
        <li>
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
          <span>Penyimpanan arsip kegiatan terpusat di jaringan lokal kantor tanpa cloud publik.</span>
        </li>
        <li>
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
          <span>Hak akses terstruktur untuk 7 Tim Kerja dan Folder Bersama.</span>
        </li>
        <li>
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
          <span>Pratinjau dokumen langsung, Editor CSV, serta Edit Lokal Office.</span>
        </li>
      </ul>
    </div>
    <div class="auth-brand-foot">
      Patuh SOP Internal &amp; UU No. 16 Tahun 1997 tentang Statistik
    </div>
  </aside>

  <main class="auth-form-pane">
    <h2>Selamat Datang</h2>
    <p class="auth-form-desc">Masuk menggunakan akun JEMBAR Anda untuk mengakses berkas.</p>

    <?php if ($error !== ''): ?>
      <div class="auth-alert" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <form action="/login" method="post">
      <input type="hidden" name="csrf_token" value="<?= e($csrf_token) ?>">
      <div class="auth-field">
        <label for="username">Username</label>
        <div class="input-icon-wrap">
          <span class="input-icon-left" aria-hidden="true">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          </span>
          <input type="text" id="username" name="username" placeholder="Masukkan username" required autofocus autocomplete="username">
        </div>
      </div>

      <div class="auth-field">
        <label for="password">Password</label>
        <div class="input-icon-wrap">
          <span class="input-icon-left" aria-hidden="true">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
          </span>
          <input type="password" id="password" name="password" placeholder="Masukkan kata sandi" required autocomplete="current-password">
          <button type="button" class="pw-toggle-btn" aria-label="Tampilkan atau sembunyikan password" title="Tampilkan/sembunyikan password" onclick="togglePw(this)">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
          </button>
        </div>
      </div>

      <button type="submit" class="auth-submit">
        <span>Masuk ke JEMBAR</span>
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
      </button>
    </form>

    <div class="auth-foot">
      <span>Hubungi admin bila lupa kata sandi</span>
      <span class="lan-badge"><span class="lan-dot"></span><?= e($host) ?></span>
    </div>
  </main>
</div>

<script>
function togglePw(btn) {
  var p = document.getElementById('password');
  if (!p) return;
  var show = p.type === 'password';
  p.type = show ? 'text' : 'password';
  btn.setAttribute('aria-pressed', show ? 'true' : 'false');
}
</script>
</body>
</html>
