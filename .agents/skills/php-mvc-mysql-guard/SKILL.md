---
name: php-mvc-mysql-guard
description: >-
  Pedoman audit dan pengamanan kode PHP Native MVC + MySQL untuk proyek JEMBAR:
  pencegahan path traversal (realpath + prefix check), whitelist ekstensi upload,
  sanitasi nama file, validasi PDO/CSRF, dan cek RBAC lintas folder dengan logging 'denied'.
---

# PHP MVC & MySQL Guard — JEMBAR

Gunakan skill ini saat mengimplementasikan atau mengaudit modul Auth, RBAC, Upload/Download Streaming, dan manajemen folder pada `C:\laragon\www\drive-kantor` dengan storage fisik `"D:\Drive BPS Jember"`.

## 1. Pencegahan Path Traversal (`realpath` + Prefix Check)

Setiap operasi file (`list`, `upload`, `download`, `mkdir`, `rename`, `delete`) wajib melewati helper `PathGuard`:

1. **Resolusi Root Folder Tim**:
   - Ambil `physical_name` dari tabel `folders` (BUKAN dari input user mentah).
   - Bentuk root folder: `$baseDir = realpath(rtrim(STORAGE_ROOT, '\\/') . DIRECTORY_SEPARATOR . $folder['physical_name']);`
   - Jika `$baseDir === false || !is_dir($baseDir)`, tolak dengan error konfigurasi/404.
2. **Validasi Input Relatif User**:
   - Tolak jika mengandung null byte (`\0`), skema stream (`php://`, `phar://`, `file://`, `http://`), atau segmen `..`.
   - Normalisasi separator ke `DIRECTORY_SEPARATOR`.
3. **Prefix Check Ketat**:
   - Untuk file/folder yang sudah ada (`download`, `list`, `delete`, `rename`):
     - `$target = realpath($baseDir . DIRECTORY_SEPARATOR . $relativePath);`
     - Normalisasi kedua path (di Windows, gunakan perbandingan case-insensitive atau normalisasi slash konsisten):
       `$normBase = rtrim(str_replace('\\', '/', $baseDir), '/') . '/';`
       `$normTarget = str_replace('\\', '/', $target);`
     - Wajib lolos: `$target !== false` DAN (`$normTarget === rtrim($normBase, '/')` atau `str_starts_with(strtolower($normTarget), strtolower($normBase))`).
   - Untuk file/folder baru (`upload`, `mkdir`):
     - Validasi parent directory dengan `realpath()` dan prefix check di atas, lalu gabungkan hanya `basename` yang sudah disanitasi.
4. **Anti-Symlink Escape**:
   - Pastikan `!is_link($target)` sebelum membaca/menulis/menghapus agar symlink tidak keluar dari `D:\Drive BPS Jember`.

## 2. Whitelist Ekstensi Upload & Validasi MIME

- **Whitelist Ekstensi Resmi** (tolak semua di luar daftar ini):
  `pdf`, `doc`, `docx`, `xls`, `xlsx`, `ppt`, `pptx`, `csv`, `txt`, `rtf`, `odt`, `ods`, `odp`, `zip`, `jpg`, `jpeg`, `png`
- **Blacklist Eksplisit Tambahan** (wajib ditolak di segala kondisi):
  `php`, `php3`, `php4`, `php5`, `phtml`, `phar`, `exe`, `bat`, `cmd`, `ps1`, `sh`, `vbs`, `js`, `html`, `htm`, `svg`, `htaccess`, `ini`
- **Validasi Ganda**:
  1. Cek ekstensi lowercase via `pathinfo($filename, PATHINFO_EXTENSION)`.
  2. Cek MIME aktual menggunakan `finfo_open(FILEINFO_MIME_TYPE)` terhadap `$_FILES['file']['tmp_name']` dan cocokkan dengan peta MIME yang diizinkan.
  3. Cek `$_FILES['file']['error'] === UPLOAD_ERR_OK` dan ukuran `<= MAX_UPLOAD_BYTES`.
  4. Simpan dengan `move_uploaded_file()`, JANGAN pernah mengeksekusi atau melayani file dari `public/`.

## 3. Sanitasi Nama File & Header Download

- **Saat Upload / Mkdir / Rename**:
  1. Ambil `basename($rawName)`.
  2. Hapus karakter non-ASCII / kontrol, ganti karakter selain `[A-Za-z0-9._-]` menjadi `_`.
  3. Cegah nama diawali titik (`.htaccess`, `.env`) dengan memangkas titik di awal (`ltrim($name, '.')`).
  4. Tolak jika nama file mengandung ekstensi berbahaya di tengah (mis. `laporan.php.pdf` → tolak atau bersihkan).
  5. Batasi panjang maksimal (mis. 150 karakter) dan pastikan hasil sanitasi tidak kosong.
- **Saat Download Streaming**:
  - Gunakan header aman:
    - `Content-Type: application/octet-stream` (atau MIME terverifikasi non-HTML/non-SVG)
    - `X-Content-Type-Options: nosniff`
    - `Content-Disposition: attachment; filename="nama_aman.ext"`
    - `Content-Length: <filesize>`
  - Bersihkan output buffer (`ob_end_clean()`) dan stream memakai `readfile()` / `fopen` + `fread` chunked agar hemat memori.

## 4. Cek RBAC Lintas Folder & Audit `denied`

1. **Autentikasi**: Setiap route non-login wajib memvalidasi `$_SESSION['user_id']` dan status `is_active = 1`.
2. **Otorisasi Folder & Manajemen Akun**:
   - `role === 'superadmin'`: akses penuh (`read`, `write`, `delete`) ke seluruh `folders` aktif, audit log, dan manajemen akun `admin` maupun `tim`.
   - `role === 'admin'`: akses penuh (`read`, `write`, `delete`) ke seluruh `folders` yang `is_active = 1`, serta boleh membuat/mengelola akun `role = 'tim'` (wajib tolak dengan `403` + log `denied` jika mencoba membuat/mengubah `admin`/`superadmin`).
   - `role === 'tim'`: wajib query `folder_permissions` untuk `(user_id, folder_id)`:
     - Aksi `list` / `download` → wajib `can_read = 1`.
     - Aksi `upload` / `mkdir` / `rename` → wajib `can_write = 1`.
     - Aksi `delete` → wajib `can_delete = 1`.
3. **Pencatatan `denied` Wajib**:
   - Jika user mencoba mengakses `folder_id` yang tidak diizinkan, memanipulasi `path` ke folder tim lain, atau melakukan aksi tanpa flag izin:
     - **CATAT** ke `audit_logs` dengan `action = 'denied'`, `user_id`, `folder_id` (jika ada), `target_path`, `ip_address`, `user_agent`, dan `detail` alasan penolakan.
     - Kembalikan HTTP `403 Forbidden`.

## 5. Checklist Audit & Format Output Hemat Token

Saat menjalankan audit kode dengan skill ini, laporkan hasil hanya dalam format tabel berikut (maksimal ~80 baris, tanpa dump file penuh):

| Prioritas | Lokasi (`file:baris`) | Temuan Guard | Status / Perbaikan |
|---|---|---|---|
| P0 | ... | PathGuard / SQL PDO / CSRF / RBAC / Upload MIME | ... |
