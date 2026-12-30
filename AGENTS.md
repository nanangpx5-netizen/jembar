# AGENTS.md — JEMBAR (Jejaring Elektronik Manajemen Berkas & Arsip)

Dokumen ini adalah kontrak arsitektur dan keamanan utama untuk seluruh AI agent dan developer yang bekerja di repositori `C:\laragon\www\drive-kantor`.

## 1. Identitas & Kepatuhan Institusi
- **Nama Aplikasi**: **JEMBAR** (*Jejaring Elektronik Manajemen Berkas & Arsip*)
- **Judul Resmi UI**: `"JEMBAR — Jejaring Elektronik Manajemen Berkas & Arsip"`
- **Lingkungan**: PHP Native MVC (tanpa framework eksternal berat) + MySQL (`utf8mb4` / `utf8mb4_0900_ai_ci`) pada Laragon Windows, diakses melalui browser di jaringan LAN / Wi-Fi LAN (IP statis / DHCP reservation).
- **Kepatuhan**:
  - Menjaga netralitas institusi BPS Kabupaten Jember.
  - Mematuhi SOP internal & **UU No. 16 Tahun 1997 tentang Statistik**: DILARANG menyimpan data mentah rahasia/individu (microdata sensitif) di luar jalur resmi yang ditetapkan.

## 2. Struktur Direktori MVC Baku
```text
C:\laragon\www\drive-kantor\
├── .agents/
│   └── skills/
│       └── php-mvc-mysql-guard/
│           └── SKILL.md          # Wajib dibaca sebelum menyentuh file/upload/RBAC
├── app/
│   ├── Config/                   # app.php, database.php (baca dari .env / config lokal)
│   ├── Controllers/              # AuthController, DashboardController, FileController, AuditController
│   ├── Core/                     # Router, Controller, Database (PDO), Session, Csrf, PathGuard
│   ├── Models/                   # User, Folder, FolderPermission, AuditLog
│   └── Views/                    # Layout & template HTML (tanpa logika bisnis)
├── database/
│   ├── schema.sql                # Skema tabel resmi utf8mb4_0900_ai_ci
│   └── seed.php                  # Seeder CLI (tidak diekspos ke public/)
├── docs/                         # Rencana kerja 4 fase & catatan verifikasi
├── public/                       # SATU-SATUNYA DocumentRoot Apache/Nginx Laragon
│   ├── .htaccess
│   ├── index.php                 # Front controller tunggal
│   └── assets/                   # CSS, JS, logo statis
├── .env.example                  # Template konfigurasi (jangan commit .env)
└── AGENTS.md                     # File ini
```

## 3. Aturan Penyimpanan Fisik (Storage Outside Web Root)
- **Lokasi Penyimpanan Fisik**: `D:\Drive BPS Jember`
- **Subfolder Resmi (7 Tim Kerja BPS Jember + Bersama & Arsip)**: `Umum`, `Statistik-Produksi`, `Statistik-Distribusi`, `Statistik-Sosial`, `Pengolahan-Layanan`, `Pembinaan-Sektoral`, `ZI-SAKIP`, `Bersama`, `_arsip_2026`.
- **Wajib Quoting & Normalisasi Slash**:
  - Di terminal/PowerShell/konfigurasi Windows, path dengan spasi WAJIB di-quote: `"D:\Drive BPS Jember"`.
  - Di PHP, seluruh path storage wajib dinormalisasi (`str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ...)` atau forward slash `/` untuk perbandingan prefix) dan divalidasi dengan `realpath()` sebelum operasi I/O apa pun.
- **Larangan Eksposur ke `public/`**:
  - `DocumentRoot` web server WAJIB mengarah ke `C:\laragon\www\drive-kantor\public`.
  - DILARANG KERAS membuat symlink, alias web server, atau menyalin isi `D:\Drive BPS Jember` ke dalam `public/`.
  - Semua pembacaan, pengunggahan, dan pengunduhan berkas wajib melewati `FileController` (streaming PHP) setelah lolos autentikasi, RBAC, dan validasi path traversal.

## 4. Aturan Keamanan Wajib (Non-Negotiable)
1. **PDO Prepared Statement**: Seluruh query MySQL wajib menggunakan `PDO` dengan `PDO::ATTR_EMULATE_PREPARES => false`, `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`, dan parameter binding (`:param` atau `?`). Dilarang menggabungkan input pengguna ke string SQL.
2. **CSRF Protection**: Setiap permintaan mutasi (`POST`, `PUT`, `DELETE` — termasuk login, logout, upload, download-delete, mkdir, rename) wajib memvalidasi token CSRF di sesi menggunakan `hash_equals()`.
3. **RBAC & Audit Logs**:
   - Role `'superadmin'`: akses penuh seluruh folder aktif, audit log, dan manajemen akun (`admin`, `tim`, & `viewer`).
   - Role `'admin'`: dapat melihat dan mengelola seluruh folder aktif, serta membuat/mengelola akun role `'tim'` (beserta `folder_permissions`-nya) dan `'viewer'` (tidak dapat membuat/mengubah `superadmin` atau `admin` lain).
   - Role `'tim'`: HANYA dapat melihat dan mengakses folder yang terdaftar di tabel `folder_permissions` sesuai flag (`can_read`, `can_write`, `can_delete`).
   - Role `'viewer'`: akses baca-saja (`read`, `list`, `download`, `preview`) ke seluruh folder aktif Tim Kerja & Folder Bersama (kecuali folder hapus/`_hapus`); tidak dapat menulis/mengunggah/mengubah/menghapus berkas, tidak dapat mengakses Trash, Audit Log, maupun Kelola Pengguna.
   - Setiap aktivitas penting (`login`, `logout`, `login_failed`, `list`, `upload`, `download`, `mkdir`, `rename`, `delete`, dan **`denied`** saat akses ditolak/lintas folder) WAJIB dicatat ke `audit_logs`.
   - **Share selektif Folder Bersama (`folder_shares`)**: hanya `superadmin`/`admin` yang boleh menetapkan (`POST /share`, folder slug `bersama` saja). Item tanpa baris share mengikuti `folder_permissions` (legacy-allow); bila ada pembatasan, hanya akun `tim` terdaftar pada path pembatas teratas (terpendek) dengan flag aksi yang sesuai (`can_read`/`can_write`/`can_delete`) yang boleh — ditegakkan `FolderModel::canAccessSharedPath()` di semua jalur berkas (dashboard/listing/tree/search/trash, download/preview/CSV, upload/mkdir/rename/delete/restore, WebDAV) dengan audit `denied` + `403`. Share tidak pernah memberi izin di luar `folder_permissions`; rename wajib memindahkan baris share (`moveSharePath`), hapus wajib membersihkannya (`deleteShareSubtree`). Perubahan share dicatat sebagai `permission_update`.
4. **Output Encoding**: Semua data yang dirender ke HTML View wajib di-escape dengan `htmlspecialchars($val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`.
5. **Audit Guard**: Sebelum menulis atau mengaudit fitur file/database/RBAC, worker wajib membaca `.agents/skills/php-mvc-mysql-guard/SKILL.md`.

## 5. Protokol Orkestrasi Lintas-Agen (Hemat Token 90/10)
- **Leader-Only**: Conductor hanya merencanakan, menyusun `tasks.json` dengan cakupan file eksklusif, membaca ringkasan hasil, melakukan spot-check maksimal 3 file kritis, dan menjalankan smoke test akhir.
- **Format Output Worker Wajib Hemat Token**:
  - Laporkan **hanya**: daftar file yang dibuat/diubah, ringkasan diff singkat (maksimal 5–10 baris per file), dan hasil verifikasi (`php -l`, query/smoke test).
  - **DILARANG** melakukan dump isi file penuh ke dalam laporan markdown atau log chat.
