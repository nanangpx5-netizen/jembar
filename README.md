# JEMBAR — Drive Kegiatan LAN BPS Kabupaten Jember

Aplikasi manajemen berkas & arsip berbasis PHP Native MVC untuk jaringan LAN / Wi-Fi LAN BPS Kabupaten Jember. Semua operasi berkas melalui streaming PHP di luar web root (`D:\Drive BPS Jember`), dilindungi RBAC dan audit log.

## Struktur MVC Baku

```
app/        Controllers, Core, Models, Views, Config
public/     DocumentRoot tunggal (index.php, .htaccess, assets)
database/   schema.sql, seed.php
docs/       Dokumentasi & template deployment
```

## Akun Seed Awal

| Role | Username | Password | Keterangan |
|------|----------|----------|------------|
| superadmin | superadmin | super123 | Akses penuh, manajemen akun & audit |
| admin | admin | admin123 | Kelola folder aktif & akun tim |
| tim | tim_umum | umum123 | 1. Umum & Bersama |
| tim | tim_produksi | prod123 | 2. Statistik Produksi & Bersama |
| tim | tim_distribusi | dist123 | 3. Statistik Distribusi & Bersama |
| tim | tim_sosial | sosial123 | 4. Statistik Sosial & Bersama |
| tim | tim_pengolahan | olah123 | 5. Pengolahan dan Layanan Statistik & Bersama |
| tim | tim_sektoral | sektoral123 | 6. Pembinaan Statistik Sektoral & EPSS & Bersama |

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
