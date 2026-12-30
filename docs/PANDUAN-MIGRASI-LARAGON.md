# Panduan Setup & Migrasi Laragon — JEMBAR (PC Baru)

Dokumen ini mencatat spesifikasi lingkungan **Laragon** aktual yang digunakan untuk menjalankan **JEMBAR** (*Jejaring Elektronik Manajemen Berkas & Arsip*) serta langkah lengkap untuk memindahkan dan menjalankannya di PC lain.

---

## 1. Spesifikasi Stack Laragon yang Dipakai

| Komponen | Versi Terpasang | Lokasi / Catatan |
|---|---|---|
| **Web Server** | Apache `2.4.54` (Win64 VS16) | `C:\laragon\bin\apache\httpd-2.4.54-win64-VS16\bin\httpd.exe` (`mod_rewrite` aktif) |
| **Database** | MySQL `8.0.30` (Win64) | `C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe` (`utf8mb4_0900_ai_ci`) |
| **PHP** | PHP `8.3.36` / `8.5.1` (Win64) | `C:\laragon\bin\php\...\php.exe` |
| **Ekstensi PHP Wajib** | `pdo_mysql`, `fileinfo`, `mbstring`, `openssl` | `fileinfo` wajib untuk validasi MIME upload (`finfo_open`) |
| **Batas Upload PHP** | `upload_max_filesize=128G`, `post_max_size=0`, `max_input_time=-1` | Upload tanpa batas ukuran aplikasi (`max_execution_time=36000`); `upload_tmp_dir` diarahkan ke drive storage (mis. `D:/Temp/jembar-upload`, buat foldernya dulu) lalu restart Apache |

> **Catatan versi MySQL**: Skema `database/schema.sql` menggunakan kolasi `utf8mb4_0900_ai_ci` yang membutuhkan **MySQL 8.0+**. Jangan memakai MySQL 5.7 atau MariaDB lama tanpa menyesuaikan kolasi.

---

## 2. Salin Kode Proyek & Siapkan Storage Fisik

1. **Salin folder aplikasi** ke PC baru pada path:
   `C:\laragon\www\drive-kantor`
2. **Siapkan folder storage fisik di luar web root**:
   Buat folder `"D:\Drive BPS Jember"` beserta 9 subfolder resmi:
   ```powershell
   $root = "D:\Drive BPS Jember"
   foreach ($d in @("Umum","Statistik-Produksi","Statistik-Distribusi","Statistik-Sosial","Pengolahan-Layanan","Pembinaan-Sektoral","ZI-SAKIP","Bersama","_arsip_2026")) {
     New-Item -ItemType Directory -Force -Path (Join-Path $root $d) | Out-Null
   }
   ```
   - Jika memindahkan data lama, salin isi `"D:\Drive BPS Jember"` dari PC lama ke lokasi yang sama di PC baru.
   - Jika PC baru **tidak memiliki drive `D:`**, set environment variable `JEMBAR_STORAGE_ROOT` di Apache/OS (mis. `C:/JembarStorage`) agar tetap berada **di luar `public/`**.
   - Pada instalasi yang sudah berjalan, buat folder fisik `ZI-SAKIP` di storage root lalu jalankan ulang `php database/seed.php` untuk membuat akun `tim_zi_sakip`, folder aplikasi, dan izin awalnya. Password awal akun baru ditampilkan satu kali di console atau dibaca dari ENV `JEMBAR_SEED_TIM_ZI_SAKIP_PASSWORD`.

---

## 3. Setup / Migrasi Database `jembar_drive`

### Opsi A — Instalasi Bersih (Seed Awal)
Jalankan setelah MySQL Laragon aktif:
```powershell
$mysql = "C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe"
$php = "C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.exe"
Get-Content "C:\laragon\www\drive-kantor\database\schema.sql" -Raw | & $mysql -h 127.0.0.1 -u root
& $php "C:\laragon\www\drive-kantor\database\seed.php"
```

### Opsi B — Migrasi Data & Akun dari PC Lama
1. Di PC lama (ekspor):
   ```powershell
   & "C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysqldump.exe" -h 127.0.0.1 -u root --single-transaction --routines --triggers jembar_drive > "jembar_drive_backup.sql"
   ```
2. Di PC baru (impor):
   ```powershell
   & $mysql -h 127.0.0.1 -u root -e "CREATE DATABASE IF NOT EXISTS jembar_drive CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;"
   Get-Content "jembar_drive_backup.sql" -Raw | & $mysql -h 127.0.0.1 -u root jembar_drive
   ```

> Jika kredensial MySQL di PC baru bukan `root` tanpa password, set env `JEMBAR_DB_HOST`, `JEMBAR_DB_PORT`, `JEMBAR_DB_NAME`, `JEMBAR_DB_USER`, dan `JEMBAR_DB_PASS` di Apache (`SetEnv`) atau konfigurasi sistem.

---

## 4. Konfigurasi VirtualHost `jembar.test` di Laragon PC Baru

1. Buat file `C:\laragon\etc\apache2\sites-enabled\jembar.test.conf` berisi:
   ```apache
   <VirtualHost *:80>
       ServerName jembar.test
       ServerAlias www.jembar.test

       DocumentRoot "C:/laragon/www/drive-kantor/public"

       <Directory "C:/laragon/www/drive-kantor/public">
           Options -Indexes +FollowSymLinks
           AllowOverride All
           Require all granted
           DirectoryIndex index.php
       </Directory>
   </VirtualHost>
   ```
   *(Template juga tersedia di `docs/vhost-jembar-apache.conf`.)*
2. Pastikan `mod_rewrite` aktif di Apache Laragon (`httpd.conf`) agar `public/.htaccess` bekerja.
3. Tambahkan entri domain lokal ke `C:\Windows\System32\drivers\etc\hosts` (jalankan PowerShell **Run as Administrator**):
   ```powershell
   Add-Content -Path "C:\Windows\System32\drivers\etc\hosts" -Value "`r`n127.0.0.1 jembar.test www.jembar.test"
   ```
4. Buka **Laragon** → klik **Start All** (atau **Stop** lalu **Start All** bila sudah berjalan).

---

## 5. Pengaturan Jaringan LAN & Firewall (Jika Diakses PC/HP Lain)

1. Atur **DHCP Reservation** / IP statis untuk PC server Laragon di router kantor.
2. Pastikan **AP/Client Isolation = OFF** pada Wi-Fi kantor.
3. Buka port `80` (dan `443` bila memakai HTTPS proxy) pada profil jaringan **Private** Windows Defender Firewall (lihat perintah lengkap di `docs/LAN-DEPLOYMENT.md`).
4. Pada perangkat klien LAN, arahkan `jembar.test` ke IP server melalui DNS lokal kantor atau file `hosts` klien.

---

## 6. Verifikasi Setelah Pindah PC

Jalankan pemeriksaan berikut di PC baru:
```powershell
& "C:\laragon\bin\apache\httpd-2.4.54-win64-VS16\bin\httpd.exe" -t
& "C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.exe" "C:\laragon\www\drive-kantor\tests\smoke_test.php"
```
- `httpd.exe -t` harus menghasilkan `Syntax OK`.
- `tests/smoke_test.php` harus menghasilkan `PASS=23 FAIL=0`.
- Akses **`http://jembar.test/`** di browser (harus tampil halaman login **JEMBAR**, bukan `Index of /`).
