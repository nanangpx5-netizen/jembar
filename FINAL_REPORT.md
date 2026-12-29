# Laporan Perubahan UI Dashboard JEMBAR

## File Diubah

### 1. `app/Views/layout.php`
- Tambah `<style>` media query: `.host-indicator` di-sembunyikan pada lebar <=768px, font title dikurangi
- Tambah `<div class="sidebar-overlay">` setelah aside untuk menutup sidebar saat diklik atau ESC
- Hapus `onclick` inline pada `.mobile-menu-btn`, ganti dengan `addEventListener` di script
- Perbarui `toggleJembarSidebar` menjadi `toggleSidebar` dengan event listener `click` pada tombol, `click` overlay, dan `keydown` ESC

### 2. `public/assets/jembar.css`
- Tambah kelas utilitas: `.modal-confirm`, `.toast` (sukses/error), `.btn-danger`, `.btn-ghost`, `:focus-visible` outline 2px solid var(--primary), `.file-name` max-width+ellipsis, `.progress` bar
- Tambah ellipsis pada label tree: `.win-tree .tree-item`, `.drive-tree .tree-list .tree-item`, `.sidebar nav a`
- Tambah `@media (max-width: 390px) { body { overflow-x: hidden; }` untuk mencegah scroll horizontal
- Pastikan `.table-wrap` memiliki `overflow-x: auto` dan `white-space: nowrap`

## Verifikasi
- `php -l` layout.php: **No syntax errors detected**
- Aset lokal hanya, tidak ada CDN eksternal
- RBAC, CSRF, dan logika PHP tidak diubah