# Rencana Kerja 4 Fase — JEMBAR (BPS Kabupaten Jember)

Dokumen ini memandu eksekusi proyek **JEMBAR** (*Jejaring Elektronik Manajemen Berkas & Arsip*) dengan pola orkestrasi **Leader-Only 90/10** (`agent-orchestra`) agar hemat token, terisolasi per domain, dan terverifikasi.

## Aturan Output Lintas-Agen (Hemat Token)
Setiap worker (via `run-orchestra.ps1 -AllowWrite -MaxParallel 2` atau handoff IDE) **WAJIB** membatasi laporan akhirnya hanya pada:
1. **Daftar File** (dibuat/diubah/dihapus).
2. **Ringkasan Diff** (maksimal 5–10 poin perubahan fungsional per file — DILARANG dump isi file penuh).
3. **Hasil Verifikasi** (output `php -l`, hasil uji query/endpoint, atau catatan error).

---

## Fase 1 — DB & Config (P0)
**Tujuan**: Menyiapkan koneksi PDO aman, konfigurasi aplikasi, normalisasi path storage `"D:\Drive BPS Jember"`, struktur MVC inti, serta eksekusi `schema.sql` dan `seed.php`.

- **Worker 1 (`core-config`)** — *file eksklusif*: `.env.example`, `app/Config/app.php`, `app/Config/database.php`, `app/Core/Database.php`, `app/Core/PathGuard.php`, `public/index.php`, `public/.htaccess`.
  - Kunci `STORAGE_ROOT` = `"D:\Drive BPS Jember"` dengan normalisasi slash & `realpath()`.
  - Konfigurasi PDO (`ATTR_EMULATE_PREPARES => false`, `utf8mb4_0900_ai_ci`).
- **Worker 2 (`db-seeder`)** — *file eksklusif*: `database/seed.php`, `app/Models/User.php`, `app/Models/Folder.php`, `app/Models/FolderPermission.php`.
  - Seed akun `admin`, `tim_a`, `tim_b` (hash `PASSWORD_BCRYPT`) + folder `Tim-A`, `Tim-B`, `Bersama`, `_arsip_2026` + izin awal `folder_permissions`.
- **Verifikasi Leader**: Jalankan `php -l` seluruh file, impor `database/schema.sql`, jalankan `php database/seed.php`, cek baris tabel `users`, `folders`, `folder_permissions`.

## Fase 2 — Auth & RBAC Dashboard (P0)
**Tujuan**: Autentikasi sesi aman, proteksi CSRF, dashboard folder berbasis RBAC (`superadmin` & `admin` melihat semua; `tim` hanya folder izinnya), manajemen akun (`superadmin` mengelola `admin` & `tim`; `admin` dapat membuat akun `tim` dan mengatur `folder_permissions`-nya), serta pencatatan `audit_logs` termasuk `denied`.

- **Worker 1 (`auth-rbac-backend`)** — *file eksklusif*: `app/Core/Session.php`, `app/Core/Csrf.php`, `app/Core/Router.php`, `app/Core/Controller.php`, `app/Models/AuditLog.php`, `app/Controllers/AuthController.php`, `app/Controllers/DashboardController.php`.
  - Login/logout dengan `password_verify()`, `session_regenerate_id(true)`, CSRF validation (`hash_equals()`), dan logging `login`/`login_failed`/`logout`/`denied`.
- **Worker 2 (`auth-rbac-views`)** — *file eksklusif*: `app/Views/layouts/main.php`, `app/Views/auth/login.php`, `app/Views/dashboard/index.php`, `public/assets/css/app.css`.
  - Terapkan branding `"JEMBAR — Jejaring Elektronik Manajemen Berkas & Arsip"`, output escaping `htmlspecialchars()`, dan form CSRF token.
- **Verifikasi Leader**: Uji login `admin`, `tim_a`, `tim_b`; uji akses `tim_a` ke folder `Tim-B` (harus `403` + tercatat `action = 'denied'` di `audit_logs`).

## Fase 3 — Upload/Download Streaming & Audit (P0)
**Tujuan**: Operasi berkas (`list`, `upload`, `download`, `mkdir`, `rename`, `delete`) melalui streaming PHP di luar web root, dilindungi `PathGuard` dan `AuditLog`.

- **Worker 1 (`file-streaming-backend`)** — *file eksklusif*: `app/Controllers/FileController.php`, `app/Controllers/AuditController.php`, `app/Core/UploadValidator.php`.
  - Terapkan penuh `.agents/skills/php-mvc-mysql-guard/SKILL.md` (realpath + prefix check, anti-symlink, whitelist ekstensi & `finfo` MIME, sanitasi nama file, header `X-Content-Type-Options: nosniff`, streaming download).
  - Halaman/endpoint log audit khusus role `admin`.
- **Worker 2 (`file-manager-views`)** — *file eksklusif*: `app/Views/files/browser.php`, `app/Views/audit/index.php`, `public/assets/js/app.js`.
  - UI daftar file, breadcrumb folder aman, modal mkdir/rename/upload dengan CSRF token, dan tampilan tabel audit (termasuk filter `denied`).
- **Verifikasi Leader**: Uji upload file valid & tolak `.php`/`.exe`/double-ext; uji download streaming; uji path traversal (`../`) yang harus ditolak `403` + tercatat `denied`.

## Fase 4 — LAN Hardening & Smoke Test (P0/P1)
**Tujuan**: Menyiapkan konfigurasi Apache/Laragon untuk akses LAN BPS Kabupaten Jember, pemeriksaan keamanan menyeluruh, dan dokumentasi operasional.

- **Worker 1 (`security-auditor`, mode read-only)** — Jalankan audit menggunakan `.agents/skills/php-mvc-mysql-guard/SKILL.md` pada seluruh `app/` dan `public/`.
- **Worker 2 (`docs-lan-hardening`)** — *file eksklusif*: `README.md`, `docs/LAN-DEPLOYMENT.md`, `tests/smoke_test.php`.
  - Panduan `DocumentRoot` ke `public/`, konfigurasi VirtualHost Laragon, IP statis / DHCP reservation LAN, firewall port 80/443, dan pengingat kepatuhan UU No. 16 Tahun 1997.
- **Verifikasi Leader**: Jalankan `php tests/smoke_test.php` (atau uji HTTP lokal), verifikasi tidak ada akses langsung ke `D:\Drive BPS Jember` via URL, dan finalisasi dokumentasi.

---

## Catatan Status Eksekusi
- **Fase 0**: Selesai (`AGENTS.md`, `.agents/skills/php-mvc-mysql-guard/SKILL.md`, `database/schema.sql`, `docs/PLAN-WORK-4-PHASES.md`).
- **Fase 1**: Selesai dibuat via orkestra `MaxParallel=2` (`config/database.php`, `config/storage.php`, `app/Models/UserModel.php`, `app/Models/FolderModel.php`, `app/Models/FileModel.php`, `database/seed.php`). Seluruh 6 file lolos `php -l`. Impor `database/schema.sql` & eksekusi `database/seed.php` terverifikasi berhasil (`3` users -> diperbarui menjadi `4` users termasuk `superadmin`, `4` folders, `4` folder_permissions).
- **Fase 2**: Selesai dibuat via orkestra `MaxParallel=2` (`public/index.php`, `public/.htaccess`, `app/Controllers/AuthController.php`, `app/Controllers/UserController.php`, `app/Controllers/DriveController.php`, `app/Views/login.php`, `app/Views/dashboard.php`, `app/Views/users.php`). Seluruh 7 file PHP lolos `php -l`, dan smoke test HTTP memverifikasi login/logout CSRF, penolakan `403` eskalasi role `admin`→`admin`, serta penolakan `403` akses lintas folder `tim_a`→`Tim-B` lengkap dengan pencatatan `denied` di `audit_logs`.
- **Fase 3**: Selesai dibuat via orkestra `MaxParallel=2` (`app/Models/FileModel.php`, `app/Controllers/DriveController.php`, `public/index.php`, `app/Views/dashboard.php`). Seluruh 4 file lolos `php -l`, dan smoke test HTTP memverifikasi upload `.txt` ke `D:\Drive BPS Jember\Tim-A`, penolakan `400` upload `.php` (+ log `denied`), download streaming (`X-Content-Type-Options: nosniff`, `Content-Disposition: attachment`), penolakan `403` path traversal (`../../`) (+ log `denied`), serta hapus file aman.
- **Fase 4**: Selesai (`docs/vhost-jembar-apache.conf`, `docs/LAN-DEPLOYMENT.md`, `README.md`). Template VirtualHost Apache Laragon (DocumentRoot `public/`, AllowOverride All, larangan Alias ke `D:\Drive BPS Jember` + catatan Nginx), panduan deployment LAN (DHCP reservation, non-aktifkan AP/Client Isolation, aturan firewall PowerShell port 80/443, hardening PHP/Apache, reverse proxy HTTPS opsional, smoke test lintas perangkat, kepatuhan UU No. 16 Tahun 1997), dan ringkasan aplikasi dengan akun seed & tautan dokumentasi.
- **Pasca-Fase 4**: Dokumentasi operasional dilengkapi `docs/LAN-SMOKE-CHECKLIST.md` (checklist smoke test LAN) dan `docs/SOP-BACKUP-RETENSI-JEMBAR.md` (SOP backup 3-2-1, verifikasi SHA-256, retensi & purge `audit_logs` mempertahankan log `denied`).">
