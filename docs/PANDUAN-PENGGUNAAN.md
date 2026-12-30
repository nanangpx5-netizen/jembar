# Petunjuk Penggunaan — JEMBAR (Jejaring Elektronik Manajemen Berkas & Arsip)

Dokumen ini adalah panduan operasional bagi **Superadmin**, **Admin**, dan **Tim** untuk mengakses dan menggunakan aplikasi **JEMBAR** melalui browser di jaringan LAN / Wi-Fi kantor.

---

## 1. Persiapan Akses Domain `jembar.test`

### A. Pada Komputer Server (Laragon)
1. Pastikan file VirtualHost sudah terpasang di `C:\laragon\etc\apache2\sites-enabled\jembar.test.conf` (sudah disiapkan dengan `DocumentRoot "C:/laragon/www/drive-kantor/public"`).
2. Buka **Laragon** → klik **Start All** (Apache & MySQL aktif).
3. Jika Laragon menanyakan penambahan host `jembar.test` ke `hosts` Windows, klik **Yes**. Jika ingin menambahkan manual sebagai Administrator (PowerShell Admin):
   ```powershell
   Add-Content -Path "C:\Windows\System32\drivers\etc\hosts" -Value "`r`n127.0.0.1 jembar.test www.jembar.test"
   ```
4. Uji dari browser di server: buka `http://jembar.test`.

### B. Pada Laptop / HP Rekan Kerja di Wi-Fi LAN
Agar perangkat lain di Wi-Fi LAN bisa membuka `http://jembar.test`:
- **Opsi 1 (Jika ada DNS lokal / Mikrotik / Pi-hole kantor)**: tambahkan A-record `jembar.test` mengarah ke IP statis server Laragon (mis. `192.168.1.50`).
- **Opsi 2 (Tanpa DNS lokal)**: tambahkan baris berikut ke file `hosts` di laptop klien (ganti IP sesuai IP LAN server):
  - Windows (`C:\Windows\System32\drivers\etc\hosts`): `<IP_SERVER_LAN> jembar.test`
  - Linux/macOS (`/etc/hosts`): `<IP_SERVER_LAN> jembar.test`
- **Opsi 3 (Akses langsung IP tanpa ubah hosts)**: jika `jembar.test.conf` adalah vhost aktif atau diakses via `http://<IP_SERVER_LAN>/`, pastikan tidak ada vhost lain yang mendahului di Apache atau gunakan header `Host: jembar.test`.

---

## 2. Login & Keamanan Akun

1. Buka browser dan akses **`http://jembar.test/login`**.
2. Masukkan **Username** dan **Password** awal yang diberikan administrator (dari hasil `seed.php`/ENV). Setelah login pertama, aplikasi **wajib meminta Anda mengganti password** melalui menu **Ganti Password** sebelum pekerjaan dapat dilanjutkan:

| Role | Username | Kewenangan |
|---|---|---|
| `superadmin` | `superadmin` | Akses semua folder, lihat log aktivitas, kelola akun `admin`, `tim`, & `viewer` |
| `admin` | `admin` | Akses semua folder, lihat log aktivitas, buat & kelola akun `tim` & `viewer` |
| `tim` | `tim_umum` | Tim Kerja Umum (`Umum` & `Bersama`) |
| `tim` | `tim_produksi` | Tim Kerja Statistik Produksi (`Statistik-Produksi` & `Bersama`) |
| `tim` | `tim_distribusi` | Tim Kerja Statistik Distribusi (`Statistik-Distribusi` & `Bersama`) |
| `tim` | `tim_sosial` | Tim Kerja Statistik Sosial (`Statistik-Sosial` & `Bersama`) |
| `tim` | `tim_pengolahan` | Tim Kerja Pengolahan dan Layanan Statistik (`Pengolahan-Layanan` & `Bersama`) |
| `tim` | `tim_sektoral` | Tim Kerja Pembinaan & Evaluasi Statistik Sektoral (`Pembinaan-Sektoral` & `Bersama`) |
| `tim` | `tim_zi_sakip` | Tim Kerja ZI & SAKIP (`ZI-SAKIP` & `Bersama`) |
| `viewer` | `viewer` | Baca-saja semua folder aktif (kecuali Folder Hapus): lihat, cari, pratinjau & unduh; tidak dapat upload/ubah/hapus dan tanpa akses Trash, Kelola Pengguna, maupun Backup |

3. Setelah selesai bekerja, selalu klik **Logout** di pojok kanan atas agar sesi ditutup aman.

---

## 3. Panduan Penggunaan per Fitur

### A. Menjelajahi Folder & Berkas (Semua Role)
1. Di halaman **Dashboard**, panel kiri menampilkan daftar folder yang diizinkan untuk akun Anda.
2. Klik nama folder (mis. `Folder Tim A` atau `Folder Bersama`) untuk melihat daftar sub-folder dan berkas di dalamnya.
3. Untuk mengunduh berkas, klik tombol/tautan **Unduh** pada baris berkas yang diinginkan. Semua berkas dikirim aman melalui streaming PHP (bukan tautan langsung ke disk).

### B. Membuat Sub-Folder & Mengunggah Berkas (`can_write = 1`)
1. Buka folder tujuan yang memiliki izin tulis.
2. **Buat Sub-folder**: isi nama sub-folder pada form **Buat Sub-folder**, lalu klik **Buat**.
3. **Upload Berkas**: pilih berkas dari komputer/HP pada form **Upload Berkas**, lalu klik **Upload**.
   - **Format yang diizinkan**: semua jenis file (dokumen, gambar, arsip `.zip/.rar`, audio/video, installer, dll.).
   - **Batas ukuran**: tidak ada batas ukuran dari aplikasi (mengikuti konfigurasi server; saat ini maks. 128 GB per berkas).
   - **Ditolak otomatis**: kode server/skrip aktif (`.php`, `.bat`, `.ps1`, `.html`, `.js`, `.svg`, `.sh`, serta ekstensi ganda seperti `.php.jpg`) akan ditolak dan dicatat sebagai `denied`. Installer `.msi`/`.exe` hanya dapat diunggah oleh akun `admin`/`superadmin`.

### C. Menghapus Berkas (`can_delete = 1`)
- Pada folder di mana Anda memiliki izin hapus, tombol **Hapus** muncul di kolom Aksi. Klik **Hapus** untuk memindahkan berkas ke folder hapus (`D:\Drive BPS Jember\_hapus`); administrator/superadmin dapat memulihkannya bila terjadi kesalahan. Mengunggah berkas yang namanya sudah ada akan menyimpannya dengan nama bersufiks `(1)`, `(2)`, dan seterusnya tanpa menimpa berkas lama.

### D. Memulihkan Berkas dari Trash (`/trash`)
- Klik tautan **Folder Hapus** di sidebar kiri untuk melihat semua berkas yang telah dihapus (dipindahkan ke `_hapus`). Tabel menampilkan nama berkas, folder asal, ukuran, dan waktu dipindahkan ke trash. Klik tombol **Pulihkan** pada baris berkas yang diinginkan untuk mengembalikannya ke folder asal. Setiap aksi restore dicatat ke log audit.

### E. Mengubah Nama Berkas / Folder (`Ubah Nama`)
- Pada folder di mana Anda memiliki izin tulis, tombol **Ubah Nama** muncul di kolom Aksi pada baris berkas atau folder. Klik tombol tersebut, masukkan nama baru, lalu klik **Simpan**. Nama baru divalidasi agar tidak mengandung karakter berbahaya dan tidak duplikasi dengan berkas/folder yang sudah ada.

### F. Mengunggah Beberapa Berkas Sekaligus (Progres Nyata)
- Pada form **Upload Berkas**, Anda dapat memilih lebih dari satu berkas sekaligus (multi-seleksi). Setelah klik **Upload Berkas**, bar progres menampilkan persentase pengunggahan secara real-time. Hasil upload ditampilkan sebagai notifikasi setelah selesai. Setiap berkas yang namanya sudah tersimpan akan diberi sufiks `(1)`, `(2)`, dan seterusnya.

### G. Mengunggah Seluruh Folder (Rekursif)
- Klik tombol **Upload Folder** di toolbar (di samping Upload Berkas). Pilih satu folder dari komputer; semua berkas dan sub-folder di dalamnya akan diunggah dengan struktur direktori yang sama di storage server. Setiap berkas divalidasi (keamanan path dan larangan format skrip/kode server) sebelum disimpan, tanpa batas ukuran aplikasi (mengikuti konfigurasi server). Progres pengunggahan ditampilkan secara real-time.


### D. Manajemen Akun & Izin Folder (`superadmin` & `admin`)
1. Klik tautan **Kelola Pengguna** di header Dashboard (`/users`).
2. **Membuat Akun Baru**:
   - `superadmin` dapat memilih role **`tim`**, **`admin`**, atau **`viewer`**.
   - `admin` hanya dapat membuat akun dengan role **`tim`** atau **`viewer`** (percobaan eskalasi ke `admin`/`superadmin` ditolak `403` dan dicatat di log).
   - Untuk akun `tim`, centang izin folder (`baca`, `tulis`, `hapus`) sesuai kebutuhan tim. Akun `viewer` tidak memerlukan centang izin folder: otomatis baca-saja ke semua folder aktif kecuali Folder Hapus.
3. **Memperbarui Izin Folder Tim**: gunakan panel **Hak Akses Folder Tim** untuk mengubah hak `baca`/`tulis`/`hapus` kapan saja, lalu klik **Simpan Perubahan Izin**.
4. **Ubah Password & Hapus Akun**:
   - Di tab **Daftar Akun**, klik **Ubah Password** (minimal 10 karakter). `superadmin` dapat mengubah password akun `admin`, `tim`, `viewer`, maupun dirinya sendiri; `admin` hanya dapat mengubah password akun `tim` dan `viewer`. Password hasil reset manager wajib diganti pemilik akun saat login berikutnya. Semua pengguna juga dapat mengganti password-nya sendiri melalui menu **Ganti Password** di sidebar kapan saja. Khusus Ketua Tim (role `tim`) dan `viewer` berlaku ketentuan tegas: keduanya hanya dapat mengubah password akunnya sendiri melalui menu **Ganti Password** (`/account/password`, wajib memasukkan password saat ini), dan **tidak dapat** mengubah password Ketua Tim lain — percobaan melalui halaman Kelola Pengguna (`/users/password`) maupun manipulasi parameter akun pada formulir Ganti Password ditolak `403 Forbidden` dan dicatat sebagai `denied` di audit log. Reset password Ketua Tim oleh pihak lain hanya dapat dilakukan `admin` atau `superadmin`.
   - Tombol **Hapus** hanya tersedia bagi `superadmin` (tidak dapat menghapus akunnya sendiri) dan dicatat ke log audit.
5. **Share Selektif di Folder Bersama (`superadmin` & `admin`)**:
   - Di Folder Bersama, klik menu **⋯** pada baris berkas/folder lalu pilih **🔗 Bagikan**. Centang akun Ketua Tim (role `tim`) yang boleh mengakses item tersebut beserta izinnya per tim (**Baca**, **Tulis**, **Hapus**), lalu klik **Simpan Share**. Item yang dibagikan khusus ditandai 🔒 **Terbatas**.
   - Tim yang tidak dicentang tidak dapat melihat item tersebut di daftar folder, pencarian, maupun mengunduh/mengubah/menghapusnya (ditolak `403` dan dicatat `denied` di audit log), meskipun memiliki izin Folder Bersama. Pembatasan pada sebuah folder berlaku untuk seluruh isinya.
   - Kosongkan semua centangan lalu **Simpan Share** untuk menghapus pembatasan; item kembali mengikuti izin Folder Bersama seperti biasa. Berkas/folder yang belum pernah diatur share-nya tetap dapat diakses semua tim berizin Folder Bersama.
   - Share adalah pembatasan tambahan di atas izin folder: tim tetap memerlukan izin folder Bersama (baca/tulis/hapus) pada matriks Hak Akses Folder Tim, dan admin/superadmin selalu dapat mengakses seluruh isi Folder Bersama.

### E. Memantau Log Aktivitas (`superadmin` & `admin`)
- Di bagian bawah Dashboard, tersedia tabel **Log Aktivitas Terbaru** (15 aktivitas terakhir) yang mencatat `login`, `logout`, `login_failed`, `list`, `mkdir`, `upload`, `download`, `delete`, serta **`denied`** apabila ada percobaan akses lintas folder atau upload file terlarang.

---

## 4. Kepatuhan Data & SOP BPS Kabupaten Jember
- Aplikasi **JEMBAR** ditujukan untuk dokumen kegiatan dan arsip kerja LAN internal.
- Mematuhi **UU No. 16 Tahun 1997 tentang Statistik**: **DILARANG** mengunggah atau menyimpan data mentah rahasia/individu (microdata responden sensitif) di luar jalur resmi yang ditetapkan BPS.
