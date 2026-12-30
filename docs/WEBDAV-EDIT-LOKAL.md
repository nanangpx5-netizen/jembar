# Panduan Edit Lokal via WebDAV + URI Handler

Fitur **Edit Lokal** memungkinkan pengguna JEMBAR membuka berkas Office (`.xls`, `.xlsx`, `.ods`, `.csv`, `.doc`, `.docx`, `.odt`, `.rtf`, `.ppt`, `.pptx`, `.odp`) langsung di Microsoft Office / LibreOffice pada komputer lokal dan menyimpan perubahan kembali ke server JEMBAR melalui `Ctrl+S`.

## 1. Arsitektur & Keamanan
- **Endpoint penerbitan tautan**: `POST /webdav-url` (wajib login, CSRF token valid, dan izin tulis `can_write = 1`).
- **Endpoint WebDAV**: `/dav/{token}/{folder_id}/{relative_path}` ditangani oleh `app/Controllers/WebDavController.php`.
- **Metode HTTP yang didukung**: `OPTIONS`, `PROPFIND`, `HEAD`, `GET`, `LOCK`, `UNLOCK`, `PUT`.
- **Keamanan Token**:
  - Token ditandatangani dengan **HMAC-SHA256** (`JEMBAR_WEBDAV_SECRET` opsional di `.env`) + potongan `password_hash` pengguna (otomatis hangus bila password diubah/akun dinonaktifkan).
  - Masa berlaku token **4 jam** (`14400` detik) dan terkunci hanya pada `user_id`, `folder_id`, dan `path` berkas bersangkutan.
  - Setiap operasi melewati `FolderModel::checkPermission`, `FileModel::resolveExistingFile` (`PathGuard`), batas ukuran `PUT` WebDAV tetap 25 MB (pengecualian dari upload umum yang kini tanpa batas ukuran aplikasi), penulisan atomik via file sementara, serta pencatatan ke `audit_logs` (`download`, `upload`, dan `denied`).

## 2. Syarat Penting agar MS Office Bisa Auto-Save (`Ctrl+S`)
Microsoft Office modern memblokir pembukaan/penyimpanan WebDAV pada URL `http://` biasa. Untuk penggunaan penuh di LAN:
1. Di **Laragon**, aktifkan **Apache → SSL → Enabled** (dan tambahkan sertifikat lokal ke *Trusted Root Certification Authorities* di PC klien bila menggunakan domain internal `https://jembar.test`).
2. Akses JEMBAR melalui `https://jembar.test` agar tautan yang diterbitkan otomatis memakai skema `https://` (`ms-excel:ofe|u|https://jembar.test/dav/...`).
