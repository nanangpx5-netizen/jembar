# JEMBAR — Jejaring Elektronik Manajemen Berkas & Arsip

Aplikasi manajemen berkas & arsip berbasis PHP Native MVC untuk jaringan LAN / Wi-Fi LAN BPS Kabupaten Jember. Semua operasi berkas melalui streaming PHP di luar web root (`D:\Drive BPS Jember`), dilindungi RBAC dan audit log.

## Struktur MVC Baku

```
app/        Controllers (Auth, Drive, User), Models (User, Folder, File), Views
config/     database.php (PDO via ENV), storage.php (PathGuard + whitelist upload)
public/     DocumentRoot tunggal (index.php front controller, .htaccess, assets)
database/   schema.sql, seed.php, migrate_perbaikan_2026-12-29.php
docs/       Dokumentasi & template deployment
tests/      smoke_test.php (CLI, butuh database terisi)
```

## Akun Seed Awal

Password seed **tidak ditulis di repo**. `database/seed.php` membacanya dari env `JEMBAR_SEED_<USERNAME>_PASSWORD` (lihat `.env.example`) atau men-generate acak dan menampilkannya satu kali di console. Semua akun seed ditandai wajib ganti password saat login pertama (menu **Ganti Password**).

| Role | Username | Keterangan |
|------|----------|------------|
| superadmin | superadmin | Akses penuh, manajemen akun & audit |
| admin | admin | Kelola folder aktif & akun tim |
| tim | tim_umum | 1. Umum & Bersama |
| tim | tim_produksi | 2. Statistik Produksi & Bersama |
| tim | tim_distribusi | 3. Statistik Distribusi & Bersama |
| tim | tim_sosial | 4. Statistik Sosial & Bersama |
| tim | tim_pengolahan | 5. Pengolahan dan Layanan Statistik & Bersama |
| tim | tim_sektoral | 6. Pembinaan Statistik Sektoral & EPSS & Bersama |
| tim | tim_zi_sakip | 7. Tim ZI & SAKIP & Bersama |

## Cara Menjalankan

1. Pasang Laragon (Apache + MySQL + PHP) di Windows.
2. Clone repositori ke `C:\laragon\www\drive-kantor`.
3. Set `DocumentRoot` VirtualHost ke `C:\laragon\www\drive-kantor/public` (lihat `docs/vhost-jembar-apache.conf`).
4. Impor `database/schema.sql`, lalu jalankan `php database/seed.php`.
5. Buka `http://jembar.test` (atau IP LAN server) via browser.

## Dokumentasi Terkait

- [Panduan Setup & Migrasi Laragon](docs/PANDUAN-MIGRASI-LARAGON.md) — Spesifikasi Apache/MySQL/PHP Laragon dan langkah menjalankan JEMBAR di PC lain.
- [Petunjuk Penggunaan](docs/PANDUAN-PENGGUNAAN.md) — Cara akses `jembar.test`, login, upload/download, manajemen user tim, dan audit log.
- [Panduan Deployment LAN](docs/LAN-DEPLOYMENT.md) — DHCP reservation, firewall, hardening PHP/Apache, smoke test, kepatuhan UU No. 16 Tahun 1997.
- [Checklist Smoke Test LAN](docs/LAN-SMOKE-CHECKLIST.md) — Uji lintas laptop & HP di Wi-Fi LAN serta rotasi password seed.
- [SOP Backup & Retensi](docs/SOP-BACKUP-RETENSI-JEMBAR.md) — Backup 3-2-1 `"D:\Drive BPS Jember"`, checksum SHA-256, dan retensi `audit_logs`.
- [Rencana Kerja 4 Fase](docs/PLAN-WORK-4-PHASES.md) — Fase 1–4, orkestrasi Leader-Only, catatan status eksekusi.

## Pembaruan UI (29 Desember 2026)
Perbaikan tampilan dan kemudahan penggunaan hasil orkestra (3 worker + verifikasi): topbar dan sidebar mobile dengan overlay (klik/Esc menutup), tabel tanpa overflow horizontal di 390px, breadcrumb dan toolbar disederhanakan, modal konfirmasi hapus menggantikan confirm(), upload dengan drag-and-drop dan progres, kolom nama dapat diurutkan, tombol tampil/sembunyi password di login, favicon. File: app/Views/*.php, public/assets/jembar.css, public/favicon.svg. Uji: php tests/smoke_test.php (PASS=21), uji browser desktop 1366px dan ponsel 390px.

Catatan pemeriksaan ulang (29 Desember 2026): atribut onclick tombol Hapus diperbaiki (memakai data-attribute) dan zona waktu aplikasi disetel ke Asia/Jakarta di public/index.php.


### Pencarian otomatis (29 Desember 2026)
Kolom pencarian di dashboard kini mencari nama berkas/folder secara rekursif di semua folder yang boleh dibaca pengguna (endpoint GET /search?q=, RBAC can_read tetap berlaku, minimal 2 karakter, maks. 20 hasil). Saran muncul saat mengetik (jeda 200 ms), dapat dipilih dengan panah dan Enter; memilih berkas membuka folder induknya dan menyorot baris berkas. Kode: FileModel::search, DriveController::search, app/Views/dashboard.php.


### Pembaruan Pencarian & UX Lanjutan (29 Desember 2026)
- Filter tipe berkas pada dropdown pencarian (Semua, PDF, Excel, Word, PPT, Gambar, Folder) melalui parameter query type di GET /search (FileModel::search).
- Pencarian isi teks dokumen PDF/TXT/CSV (FileModel::searchContent dengan pdftotext dan cache di `.jembar-index/` dalam storage root di luar repo).
- Daftar Terakhir Anda unduh pada dashboard utama (DriveController::recentDownloads).
- Pesan flash sukses/gagal (upload, hapus, mkdir, upload ditolak) serta format bulan Indonesia (Jan–Des) pada daftar berkas.
- Uji: php -l seluruh file diubah, php tests/smoke_test.php (PASS=21, FAIL=0), dan uji browser E2E desktop.

### Pengerasan Keamanan & Keselamatan Data (29 Desember 2026)
- Kredensial seed dihapus dari repo: `database/seed.php` membaca ENV `JEMBAR_SEED_<USERNAME>_PASSWORD` atau men-generate acak (tampil satu kali); semua akun seed wajib ganti password saat login pertama (`users.must_change_password`). Database lama dimigrasi via `php database/migrate_perbaikan_2026-12-29.php`.
- Halaman **Ganti Password** (`GET/POST /account/password`) untuk semua role; password hasil reset manager ikut ditandai wajib ganti. Kebijakan minimal 10 karakter.
- Throttle login: 5 kegagalan dari IP+username yang sama dalam 15 menit mengunci percobaan berikutnya; username percobaan dicatat di `audit_logs.detail`.
- Revalidasi sesi ke DB setiap request (akun nonaktif/terhapus langsung kehilangan akses), idle timeout 8 jam (`JEMBAR_SESSION_IDLE_SECONDS`), rotasi ID sesi & token CSRF setelah login/ganti password, `password_needs_rehash`.
- Upload tidak lagi menimpa berkas se-nama (disimpan sebagai `nama (1).ext` disertai pesan), hapus berkas memindahkannya ke trash `D:\Drive BPS Jember\_hapus` (dapat dipulihkan), hasil `mkdir` dicek.
- Audit sukses mutasi akun/izin (`user_create`, `user_update`, `user_delete`, `password_change`, `permission_update`); exception handler generik + `display_errors=0`; header unduhan RFC 5987 + `Cache-Control: private, no-store`.
- Cache indeks pencarian isi dipindah dari repo ke `.jembar-index/` dalam storage root dengan pemusnahan cache >30 hari.
- Uji: `php -l` seluruh file PHP, `php tests/smoke_test.php`, migrasi `database/migrate_perbaikan_2026-12-29.php`, dan uji HTTP lokal (login paksa-ganti, throttle, upload tabrakan nama, hapus ke trash).

### Fitur Operasional Baru (29 Desember 2026)

- **Backup & Restore** (`/backup`, role superadmin): dump MySQL database + salinan storage folder (`D:\Drive BPS Jember`) ke direktori backup di luar web root. Dapat dijalankan melalui UI atau CLI (`php scripts/backup.php`). Retensi otomatis (default 10 backup terbaru). Restore via UI atau CLI (`php scripts/restore.php <nama_backup>`).
- **UI Restore dari Trash** (`/trash`): daftar semua berkas yang dipindahkan ke `D:\Drive BPS Jember\_hapus`, dengan tombol Pulihkan untuk mengembalikan berkas ke folder asal. Terdapat audit log untuk setiap aksi restore.
- **Rename Berkas / Folder**: tombol **Ubah Nama** pada baris tabel (file dan folder) saat `can_write = 1`. Validasi path traversal, sanitasi nama, dan cegah nama duplikat.
- **Upload Multi-Berkas dengan Progres Nyata**: input file mendukung multi-seleksi (`multiple`). Progres unggah ditampilkan secara real-time melalui `XMLHttpRequest.upload.onprogress`, dan respons JSON untuk AJAX upload.
- **Upload Folder (Rekursif)**: input `webkitdirectory` untuk mengunggah seluruh isi folder termasuk sub-folder. Struktur direktori dipreservasi di storage; setiap berkas divalidasi (ekstensi, ukuran, path traversal) sebelum disimpan. Endpoint `POST /upload-folder` dengan respons JSON.
- **Rangkaian Tes Permanen**: PHPUnit 10 di `tests/` (`phpunit.xml.dist`, `tests/bootstrap.php`), mencakup `UserModelTest`, `FolderModelTest`, `FileModelTest`, dan `SecurityTest` (21 tes, 45 assertion, semua PASS). Jalankan via `vendor/bin/phpunit -c phpunit.xml.dist`.
- **Edit Lokal Office via WebDAV + URI Handler**: tombol **Edit Lokal** pada berkas `.xlsx`/`.xls`/`.csv`/`.ods`, `.docx`/`.doc`/`.odt`/`.rtf`, dan `.pptx`/`.ppt`/`.odp` saat `can_write = 1`. Menggunakan `WebDavController` (`POST /webdav-url` + `/dav/{token}/{folder_id}/{path}`) dengan token HMAC-SHA256 berbatas waktu 4 jam, RBAC, `PathGuard`, penulisan atomik `PUT`, dan `audit_logs`. Lihat panduan di `docs/WEBDAV-EDIT-LOKAL.md`.
- **Editor Tabel CSV In-Browser**: tombol **Edit CSV** (atau **Lihat CSV** pada mode baca-saja) pada berkas `.csv` melalui `GET /csv-read` dan `POST /csv-save` di `DriveController`. Mendukung deteksi pemisah koma (`,`) / titik koma (`;`), tambah/hapus baris & kolom, serta penyimpanan atomik dengan validasi CSRF, RBAC, `PathGuard`, dan `audit_logs`.
- **Pratinjau Dokumen Universal (In-Browser)**: tombol **Lihat** pada setiap berkas di daftar folder melalui `DocumentPreviewService` (`GET /preview` & `GET /preview-data`), mendukung `.pdf` (inline iframe), `.jpg`/`.jpeg`/`.png` (inline gambar), `.txt`/`.rtf`, `.csv`, `.docx`, `.xlsx`, `.pptx`, `.odt`/`.ods`/`.odp`, dan daftar isi `.zip`, semuanya tanpa ketergantungan internet/CDN.
- **Tentang Aplikasi, Pengembang & Aduan Bug (`/about`)**: menu **Tentang & Aduan** di sidebar untuk semua role, menampilkan informasi aplikasi JEMBAR, pengembang internal, formulir kirim aduan/bug (`POST /about/report`, tersimpan ke tabel `bug_reports`), serta pengelolaan status aduan (`open`/`in_progress`/`resolved`) oleh `superadmin` dan `admin`.
- **Buku Petunjuk Pengguna (PDF Berilustrasi)**: tersedia di `docs/BUKU-PEDOMAN-PENGGUNAAN-JEMBAR.pdf` (panduan lengkap semua role, sumber HTML di `docs/BUKU-PEDOMAN-PENGGUNAAN-JEMBAR.html`, aset di `docs/assets/pedoman/`) serta **Buku Pedoman Khusus Ketua Tim / Role Tim** di `docs/BUKU-PEDOMAN-TIM-JEMBAR.pdf` (sumber HTML di `docs/BUKU-PEDOMAN-TIM-JEMBAR.html`, aset di `docs/assets/pedoman-tim/`).

### Ketentuan Password Ketua Tim / Role Tim (30 Desember 2026)
- Ketua Tim adalah pemegang akun role `tim` (satu akun per tim kerja). Setiap Ketua Tim **dapat mengubah passwordnya sendiri** kapan saja melalui menu **Ganti Password** (`GET/POST /account/password`), dengan wajib memasukkan password saat ini, minimal 10 karakter, dan password baru harus berbeda dari password saat ini.
- Setiap Ketua Tim **tidak dapat mengubah password Ketua Tim lain**: endpoint reset manager (`POST /users/password`) dan halaman Kelola Pengguna (`GET /users`) menolak role `tim` dengan `403 Forbidden` + audit `denied`; manipulasi parameter `user_id` pada formulir Ganti Password juga ditolak `403` + audit `denied`. Reset password Ketua Tim oleh pihak lain hanya melalui `admin` (hanya akun `tim`) atau `superadmin` (bukan superadmin lain).
- Penegakan terpusat di `UserModel::canChangeOwnPassword()` dan `UserModel::canResetPassword()`, dipakai `AuthController::changePassword()` dan `UserController::updatePassword()`. Petunjuk batasan ini juga tampil di halaman Ganti Password (`app/Views/account_password.php`).
- Verifikasi: PHPUnit 24 tes OK (`tests/UserModelTest.php`), smoke test 29 PASS (`tests/smoke_test.php`), dan uji HTTP nyata akun dummy `tim` (ganti password sendiri berhasil, password lama ditolak, tamper `user_id`/reset lintas Ketua Tim ditolak 403, hash akun lain tidak berubah, audit `denied` tercatat; akun dummy dihapus setelah uji).

### Share Selektif Folder Bersama (30 Desember 2026)
- Admin/superadmin dapat membatasi berkas atau subfolder tertentu di Folder Bersama hanya untuk akun Ketua Tim (role `tim`) pilihan, lengkap dengan izin per tim **Baca/Tulis/Hapus** — melalui tombol **🔗 Bagikan** pada baris item di dashboard (folder `bersama` saja). Item yang dibatasi ditandai 🔒 Terbatas; tim lain tidak melihat item tersebut di daftar, pencarian, dan Folder Hapus, serta ditolak `403` + audit `denied` untuk download/pratinjau/CSV/upload/mkdir/rename/hapus/restore/WebDAV.
- Semantik *legacy-allow*: item tanpa aturan share tetap mengikuti `folder_permissions` Folder Bersama seperti sebelumnya; pembatasan teratas (pada folder induk) berlaku untuk seluruh isinya. Share bersifat membatasi di atas izin folder (bukan memberi izin baru); admin/superadmin selalu lolos. Menghapus pembatasan = simpan share dengan semua tim tidak tercentang. Rename memindahkan aturan share mengikuti nama baru; hapus membersihkan aturan pada subtree yang dihapus.
- Data: tabel baru `folder_shares` (`database/schema.sql` + migrasi idempoten `database/migrate_share_bersama_2026-12-30.php` — **wajib dijalankan di PC server setelah pull**). Logika inti `FolderModel::canAccessSharedPath()` (pembatasan path terpendek yang berlaku), penegakan di `DriveController` (termasuk endpoint `POST /share`) dan `WebDavController`.
- Verifikasi: PHPUnit 28 tes OK (termasuk 4 tes share di `tests/FolderModelTest.php`), smoke test 35 PASS, dan uji HTTP nyata dengan akun dummy admin + dua Ketua Tim dummy (36 pemeriksaan lolos: pembatasan efektif di listing/pencarian/download/upload/hapus, legacy tetap jalan, rename memindahkan aturan, penghapusan pembatasan memulihkan akses; seluruh data dummy dibersihkan setelah uji).


