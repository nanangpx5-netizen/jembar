# Panduan Deployment LAN — JEMBAR (BPS Kabupaten Jember)

Dokumen operasional untuk menjalankan JEMBAR di jaringan LAN / Wi-Fi LAN kantor BPS Kabupaten Jember melalui browser (tanpa mobile app).

## 1. DHCP Reservation (IP LAN Tetap Server)

- Tetapkan alamat IP statis pada server Laragon melalui DHCP Reservation di router kantor (mis. `192.168.1.10`).
- Jangan gunakan IP dinamis agar klien LAN selalu dapat menjangkau server.
- Catat IP/nama server untuk dibagikan ke klien LAN; aplikasi tidak mempunyai konstanta `BASE_URL` — seluruh route memakai path absolut dari root web (`/dashboard`, `/folder/{id}`, dst.), jadi pastikan vhost mengarah ke folder `public/`.
- Klien akses via browser: `http://192.168.1.10` (tanpa aplikasi seluler).

## 2. Larangan AP/Client Isolation pada Router / Access Point Wi-Fi

- MATIKAN fitur **AP Isolation** / **Client Isolation** / **Wireless Isolation** pada router atau Access Point Wi-Fi LAN.
- Jika diaktifkan, perangkat Wi-Fi (laptop/HP) tidak dapat berkomunikasi satu sama lain, sehingga klien tidak dapat mengakses server Laragon melalui IP LAN.
- Pastikan klien Wi-Fi berada pada subnet yang sama dengan server.

## 3. Windows Defender Firewall (Profil Private)

Buka PowerShell sebagai Administrator pada server Laragon, jalankan:

```powershell
# Buka port 80 (HTTP) profil Private
New-NetFirewallRule -DisplayName "JEMBAR HTTP (80)" -Direction Inbound -LocalPort 80 -Protocol TCP -Action Allow -Profile Private

# Buka port 443 (HTTPS opsional) profil Private
New-NetFirewallRule -DisplayName "JEMBAR HTTPS (443)" -Direction Inbound -LocalPort 443 -Protocol TCP -Action Allow -Profile Private

# Cek aturan
Get-NetFirewallRule -DisplayName "JEMBAR*"
```

## 4. Hardening PHP / Apache

Edit `php.ini` (Laragon):

```ini
upload_max_filesize = 128G
post_max_size = 0
max_input_time = -1
upload_tmp_dir = "D:/Temp/jembar-upload"
max_file_uploads = 10000
max_execution_time = 36000
session.cookie_httponly = 1
session.cookie_secure = 0        # Set 1 jika pakai HTTPS (reverse proxy)
session.use_only_cookies = 1
session.cookie_samesite = "Lax"
expose_php = Off
```

> Upload tanpa batas ukuran aplikasi mengandalkan konfigurasi server di atas: buat folder `upload_tmp_dir` pada drive yang sama dengan storage (mis. `D:\Temp\jembar-upload`) agar berkas puluhan GB tidak terkendala ruang temp di drive sistem, lalu **restart Apache** agar `php.ini` baru terbaca (mod_php). Verifikasi dengan `php -r "echo ini_get('upload_max_filesize');"` (CLI) dan halaman uji melalui web (SAPI `apache2handler`).

Edit `httpd-vhosts.conf` / `.htaccess`:

```apache
Header always set X-Content-Type-Options "nosniff"
Header always set X-Frame-Options "DENY"
Header always set Referrer-Policy "strict-origin-when-cross-origin"
Options -Indexes
```

## 5. Reverse Proxy HTTPS Lokal (Opsional)

Jika diinginkan HTTPS di LAN, pasang **Caddy** atau **Nginx** di depan Laragon (port 443 → 80):

**Caddyfile contoh:**
```
192.168.1.10

reverse_proxy 127.0.0.1:80
```

Atur `session.cookie_secure = 1` dan gunakan sertifikat lokal (self-signed / LAN CA) agar browser klien tidak menampilkan peringatan.

## 6. Checklist Smoke Test Lintas Perangkat Wi-Fi LAN

Setiap perangkat (laptop / HP) tanpa aplikasi seluler:

- [ ] Koneksikan perangkat ke Wi-Fi LAN BPS (subnet sama dengan server).
- [ ] Buka browser, kunjungi `http://<ip-server>`.
- [ ] Login sebagai `superadmin`, `admin`, dan akun `tim_*` dengan password seed — berhasil tanpa error (akun seed diarahkan ke halaman Ganti Password pada login pertama).
- [ ] Coba akses URL berkas langsung di `D:\Drive BPS Jember` via browser — harus ditolak (403/404), tidak ada exposure storage.
- [ ] Uji upload/download file di folder yang diizinkan — berhasil streaming via PHP.
- [ ] Uji path traversal (`../`) — harus ditolak `403` + tercatat `audit_logs` (`denied`).
- [ ] Cek `audit_logs` berisi aktivitas login, upload, download, dan denied.

## 7. Kepatuhan UU No. 16 Tahun 1997 tentang Statistik

- DILARANG menyimpan data mentah rahasia/individu (microdata sensitif) di luar jalur resmi yang ditetapkan.
- Semua aktivitas berkas wajib dicatat di `audit_logs` (login, logout, list, upload, download, mkdir, rename, delete, denied).
- Akses berkas dibatasi oleh RBAC: `tim` hanya folder yang terdaftar di `folder_permissions`.
- Data statistik yang dikelola melalui JEMBAR harus dijaga kerahasiaannya sesuai SOP internal BPS Kabupaten Jember.
