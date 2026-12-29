# SOP Backup & Retensi JEMBAR — BPS Kabupaten Jember

## 1. Tujuan & Kepatuhan
Menjamin ketersediaan, integritas, dan pemulihan data JEMBAR (Jejaring Elektronik Manajemen Berkas & Arsip) sesuai UU No. 16 Tahun 1997 tentang Statistik, SOP BPS, dan prinsip netralitas institusi. Dilarang menyimpan data mentah rahasia/individu (microdata sensitif) di luar jalur resmi; data dummy wajib berprefiks `DUMMY_`/`TEST_`.

## 2. Ruang Lingkup
- **Storage fisik**: `"D:\Drive BPS Jember"` (subfolder `Umum`, `Statistik-Produksi`, `Statistik-Distribusi`, `Statistik-Sosial`, `Pengolahan-Layanan`, `Pembinaan-Sektoral`, `ZI-SAKIP`, `Bersama`, `_arsip_2026`).
- **Database MySQL**: `jembar_drive` (tabel `users`, `folders`, `folder_permissions`, `audit_logs`).
- Tidak menyentuh DocumentRoot `public/` web server.

## 3. Strategi 3-2-1
- **3 salinan** data (produksi + 2 backup).
- **2 media berbeda** (disk lokal + disk eksternal/NAS).
- **1 salinan offsite/offline** (bukan sekadar RAID lokal atau share LAN aktif; media dilepas setelah backup).

## 4. Prosedur Backup Berkala
### 4.1 Storage fisik `"D:\Drive BPS Jember"`
```powershell
robocopy "D:\Drive BPS Jember" "E:\Backup-JEMBAR\storage\<YYYYMMDD>" /E /COPY:DAT /R:3 /W:5 /XD _tmp
```
Path berspasi wajib di-quote.

### 4.2 Database MySQL `jembar_drive`
```powershell
mysqldump --single-transaction --routines --triggers --default-character-set=utf8mb4 jembar_drive > "E:\Backup-JEMBAR\db\jembar_drive_<YYYYMMDD>.sql"
```
Gunakan `--single-transaction` (InnoDB) untuk konsistensi tanpa lock.

## 5. Verifikasi Integritas (SHA-256)
```powershell
Get-FileHash "E:\Backup-JEMBAR\storage\<YYYYMMDD>\*" -Algorithm SHA256
Get-FileHash "E:\Backup-JEMBAR\db\jembar_drive_<YYYYMMDD>.sql" -Algorithm SHA256
```
Simpan file `.sha256` bersama arsip. Catat hash di log backup.

## 6. Uji Restore Berkala
- Jadwal bulanan: restore DB ke instance uji + bandingkan checksum file.
- Dokumentasikan hasil (berhasil/gagal) dan tindak lanjut.

## 7. Retensi, Ekspor Arsip, Pembersihan
- **Retensi backup**: 30 hari harian, 12 bulan bulanan, 7 tahun tahunan (arsip).
- **Ekspor arsip**: ekspor `audit_logs` ke CSV/SQL berkala sebelum purge.
- **Pembersihan terukur `audit_logs`**:
  - Pertahankan log `action='denied'` dan insiden keamanan (login_failed, path traversal) selama masa retensi (minimal 7 tahun) sebelum purge.
  - Hanya hapus log rutin (list/upload/download/mkdir/rename/delete) yang melebihi retensi setelah ekspor arsip.
  - Purge dilakukan melalui skrip terjadwal + pencatatan di `audit_logs` (action `delete`).

## 8. Catatan Kepatuhan
- UU No. 16 Tahun 1997 tentang Statistik: dilarang menyimpan data mentah rahasia/individu di luar jalur resmi.
- SOP BPS & netralitas institusi: akses backup terbatas role superadmin, media offline disimpan aman.
- Seluruh aksi backup/restore/purge dicatat ke `audit_logs`.
