# LAN Smoke Checklist — JEMBAR (BPS Kabupaten Jember)

Checklist uji operasional lintas laptop & HP via browser Wi-Fi LAN (`http://jembar.test` atau IP statis LAN). Tanpa mobile app.

## 1. Prasyarat Jaringan & Server

- [ ] Server Laragon dialamatkan IP LAN statis (DHCP Reservation, mis. `192.168.1.10`); klien pada subnet yang sama.
- [ ] `app/Config/app.php` — `BASE_URL = http://<IP_LAN>` (atau `http://jembar.test` dengan DNS/hosts klien).
- [ ] Router/Access Point Wi-Fi: **AP/Client Isolation OFF**; perangkat klien dapat menjangkau server.
- [ ] Windows Defender Firewall profil **Private**: aturan inbound port `80` dan `443` diizinkan (PowerShell Admin).
- [ ] Laragon DocumentRoot mengarah ke `C:\laragon\www\drive-kantor\public`; tidak ada symlink/alias/kopi isi `D:\Drive BPS Jember` ke `public/`.
- [ ] Semua berkas storage diakses via `FileController` (streaming PHP), tidak ada exposure langsung ke `D:\Drive BPS Jember`.

## 2. Cache-busting Asset Lokal & Tampilan Tanpa CDN

- [ ] `public/assets/jembar.css` ditautkan di `Views/layout.php` dengan parameter versi (mis. `?v=<timestamp/git-sha>`).
- [ ] Refresh paksa (Ctrl+F5) di laptop & HP; tampilan berubah sesuai CSS terbaru (cache-busting berhasil).
- [ ] Tidak ada tautan CDN eksternal (font, JS, CSS) di `layout.php` atau view lain; semua aset statis di `public/assets/`.
- [ ] Layout render normal di browser laptop dan HP (mode desktop / render mobile browser).

## 3. Skenario Uji Fungsional & RBAC Lintas Perangkat

### 3.1 Login per role (laptop + HP)

Catatan: gunakan password hasil seed (dari ENV/console seed) lalu wajib ganti saat login pertama — alur login→halaman Ganti Password harus berjalan untuk semua akun seed.

- [ ] `superadmin` — login berhasil, dashboard menampilkan seluruh folder aktif.
- [ ] `admin` — login berhasil, panel Kelola Pengguna & akun `tim` tersedia.
- [ ] `tim_umum` — login berhasil, hanya folder `Umum` & `Bersama` terlihat.
- [ ] `tim_produksi` — hanya `Statistik-Produksi` & `Bersama`.
- [ ] `tim_distribusi` — hanya `Statistik-Distribusi` & `Bersama`.
- [ ] `tim_sosial` — hanya `Statistik-Sosial` & `Bersama`.
- [ ] `tim_pengolahan` — hanya `Pengolahan-Layanan` & `Bersama`.
- [ ] `tim_sektoral` — hanya `Pembinaan-Sektoral` & `Bersama`.
- [ ] `tim_zi_sakip` — hanya `ZI-SAKIP` & `Bersama`.
- [ ] Logout berhasil; sesi ditutup, kembali ke halaman login.

### 3.2 Upload, download streaming, hapus berkas

- [ ] Upload berkas valid (semua jenis file aman, tanpa batas ukuran aplikasi) di folder dengan `can_write = 1` — berhasil; Upload Folder dengan >20 berkas terunggah lengkap dengan struktur subfoldernya.
- [ ] Download berkas melalui streaming PHP — header `X-Content-Type-Options: nosniff` dan `Cache-Control: private, no-store` terterapkan.
- [ ] Hapus berkas di folder dengan `can_delete = 1` — berhasil, berkas hilang dari daftar dan pindah ke trash `_hapus`.
- [ ] Setiap upload/download/hapus tercatat di `audit_logs` dengan action yang sesuai.

### 3.3 Penolakan lintas folder (403) + audit `denied`

- [ ] `tim_umum` mencoba mengakses folder `Statistik-Produksi` (URL langsung) — ditolak 403.
- [ ] `tim_umum` mencoba upload/download di folder di luar izin — ditolak 403.
- [ ] `audit_logs` berisi entri `action='denied'` untuk percobaan lintas folder di atas (laptop dan HP).

### 3.4 Penolakan upload skrip & path traversal

- [ ] Upload file `.php`, `.exe`, `.bat`, `.ps1`, `.html`, `.js`, `.svg`, atau ekstensi ganda (`.php.jpg`) — ditolak.
- [ ] Parameter nama file berisi `../` (path traversal) — ditolak 403 + validasi `realpath` prefix gagal.
- [ ] `audit_logs` mencatat action `denied` untuk upload skrip dan path traversal.

## 4. Pasca-Uji Wajib

- [ ] Rotasi/ganti password default seed untuk semua akun (`superadmin`, `admin`, `tim_*`).
- [ ] Hapus semua berkas artefak uji dengan prefiks `DUMMY_` / `TEST_` dari `D:\Drive BPS Jember`.
- [ ] Hapus akun artefak uji yang dibuat selama smoke test.
- [ ] Verifikasi tidak ada microdata sensitif/responden individu di luar jalur resmi (kepatuhan UU No. 16 Tahun 1997).
- [ ] Verifikasi `audit_logs` lengkap dan tidak ada entri `denied` yang belum ditindaklanjuti.

---
**Catatan:** Hanya berkas `docs/LAN-SMOKE-CHECKLIST.md` yang dibuat/diperbarui dalam tugas ini; file lain tidak disentuh.
