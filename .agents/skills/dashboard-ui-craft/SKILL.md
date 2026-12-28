---
name: dashboard-ui-craft
description: Standar desain antarmuka dashboard web internal (Clean Institutional SaaS / Bento UI), aset lokal LAN-safe, tabel filter/KPI, modal/drawer form, dan escaping XSS.
---

# Dashboard UI Craft Skill

## Tujuan
Menghilangkan tampilan kaku, menumpuk, atau terpotong pada dashboard internal (seperti `/users` dan `/dashboard` pada **JEMBAR**) tanpa mengubah kontrak RBAC, CSRF, `audit_logs`, maupun `PathGuard`.

## Aturan Inti
1. **LAN-Safe Local Assets:**
   - Simpan CSS dan JS utama di `public/assets/` (misalnya `public/assets/jembar.css`).
   - Jangan bergantung pada CDN eksternal untuk layout, warna, atau ikon inti agar halaman tetap utuh saat jaringan LAN terputus dari internet.
2. **Design Tokens & Identitas:**
   - Definisikan CSS custom properties (`--bg-canvas`, `--bg-surface`, `--text-primary`, `--accent-primary`, `--border-subtle`, `--radius-card`, `--shadow-soft`).
   - Pertahankan nuansa institusional yang bersih (latar abu-kebiruan lembut, kartu putih ber-border tipis, aksen biru BPS yang terukur).
3. **Shell Navigasi & Ringkasan Atas:**
   - Gunakan `layout.php` bersama (topbar/sidebar kompak dengan *breadcrumb*, indikator *host*/LAN, dan tombol logout berbasis form CSRF).
   - Sediakan **KPI strip** di bagian atas halaman manajemen/monitoring (misalnya Total, Aktif, Nonaktif, Tim Kerja).
4. **Tabel Data & Anti-Overflow:**
   - Wajib memiliki *toolbar* pencarian (`search`) dan filter (`role`, `status`, atau opsi *Sembunyikan Nonaktif*).
   - Bungkus tabel dalam kontainer `overflow-x: auto` dengan `white-space: nowrap` pada header/badge agar kolom seperti `Dibuat` dan `Aksi` tidak terpotong.
   - Format tanggal secara konsisten di sisi server/view (hindari sel kosong tanpa penanda `-`).
   - Gunakan *avatar* inisial, *pill badge* per *role*, dan *dot indicator* per status.
5. **Form Mutasi via Tab / Drawer / Modal:**
   - Hindari menumpuk form **Buat Akun Baru** dan **Hak Akses Folder** panjang di bawah tabel utama.
   - Pisahkan ke *tab*, *split-panel*, atau *drawer* yang hanya menampilkan aksi sesuai `canManageRole()`.
6. **Keamanan View (Wajib):**
   - Setiap output variabel wajib memakai `htmlspecialchars($val, ENT_QUOTES, 'UTF-8')`.
   - Setiap form mutasi wajib menyertakan input tersembunyi token CSRF.

## Checklist Audit Visual Cepat
- [ ] Aset `public/assets/jembar.css` termuat (`200 OK`) di `jembar.test`.
- [ ] Tidak ada kolom tabel yang hilang/terpotong di lebar `1280px` maupun `1366px`.
- [ ] Filter `role` & `status` bekerja tanpa merusak submit CSRF.
- [ ] Form buat akun & hak akses folder tidak memaksa *scroll* panjang berlebih.
