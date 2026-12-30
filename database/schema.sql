-- ============================================================================
-- JEMBAR — Jejaring Elektronik Manajemen Berkas & Arsip
-- Skema Database MySQL 8.x (utf8mb4 / utf8mb4_0900_ai_ci)
-- Fase 0: Pondasi Skema & Rencana Seed
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `jembar_drive`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_0900_ai_ci;

USE `jembar_drive`;

-- ----------------------------------------------------------------------------
-- 1. Tabel users
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `full_name` VARCHAR(100) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('superadmin', 'admin', 'tim', 'viewer') NOT NULL DEFAULT 'tim',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `must_change_password` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = wajib ganti password saat login pertama/ganti berikutnya',
  `last_login_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  KEY `idx_users_role_active` (`role`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabel folders (memetakan folder logis ke subfolder fisik di D:\Drive BPS Jember)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `folders` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(64) NOT NULL,
  `display_name` VARCHAR(100) NOT NULL,
  `physical_name` VARCHAR(100) NOT NULL COMMENT 'Nama subfolder langsung di bawah D:\\Drive BPS Jember',
  `description` VARCHAR(255) NULL DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_folders_slug` (`slug`),
  UNIQUE KEY `uq_folders_physical_name` (`physical_name`),
  KEY `idx_folders_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ----------------------------------------------------------------------------
-- 3. Tabel folder_permissions (RBAC granular untuk role 'tim')
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `folder_permissions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `folder_id` BIGINT UNSIGNED NOT NULL,
  `can_read` TINYINT(1) NOT NULL DEFAULT 1,
  `can_write` TINYINT(1) NOT NULL DEFAULT 0,
  `can_delete` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_folder_permissions_user_folder` (`user_id`, `folder_id`),
  KEY `idx_folder_permissions_folder` (`folder_id`),
  CONSTRAINT `fk_fp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_fp_folder` FOREIGN KEY (`folder_id`) REFERENCES `folders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ----------------------------------------------------------------------------
-- 4. Tabel audit_logs (wajib mencatat seluruh aksi termasuk 'denied')
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `folder_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `action` ENUM(
    'login',
    'logout',
    'login_failed',
    'list',
    'upload',
    'download',
    'mkdir',
    'rename',
    'delete',
    'denied',
    'user_create',
    'user_update',
    'user_delete',
    'password_change',
    'permission_update'
  ) NOT NULL,
  `target_path` VARCHAR(500) NULL DEFAULT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `user_agent` VARCHAR(255) NULL DEFAULT NULL,
  `detail` VARCHAR(500) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_action_created` (`action`, `created_at`),
  KEY `idx_audit_user_created` (`user_id`, `created_at`),
  KEY `idx_audit_folder_created` (`folder_id`, `created_at`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_audit_folder` FOREIGN KEY (`folder_id`) REFERENCES `folders` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ----------------------------------------------------------------------------
-- 5. Tabel folder_shares (share selektif per item di Folder Bersama)
--    Admin/superadmin membatasi berkas/subfolder tertentu di Folder Bersama
--    hanya untuk akun tim pilihan dengan flag baca/tulis/hapus per akun.
--    Item tanpa baris di sini tetap mengikuti folder_permissions folder induk.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `folder_shares` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `folder_id` BIGINT UNSIGNED NOT NULL,
  `relative_path` VARCHAR(500) NOT NULL COMMENT 'Path relatif item di dalam folder induk, separator /, tanpa awalan /',
  `user_id` BIGINT UNSIGNED NOT NULL COMMENT 'Akun tim penerima share',
  `can_read` TINYINT(1) NOT NULL DEFAULT 1,
  `can_write` TINYINT(1) NOT NULL DEFAULT 0,
  `can_delete` TINYINT(1) NOT NULL DEFAULT 0,
  `granted_by` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT 'Admin/superadmin yang menetapkan share',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_folder_shares_path_user` (`folder_id`, `relative_path`, `user_id`),
  KEY `idx_folder_shares_folder_path` (`folder_id`, `relative_path`),
  KEY `idx_folder_shares_user` (`user_id`),
  CONSTRAINT `fk_fshare_folder` FOREIGN KEY (`folder_id`) REFERENCES `folders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_fshare_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_fshare_grantor` FOREIGN KEY (`granted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ============================================================================
-- SEED AWAL (Dieksekusi oleh database/seed.php)
-- Password TIDAK disimpan di file mana pun: seed membaca ENV per akun
-- (JEMBAR_SEED_<USERNAME>_PASSWORD) atau men-generate acak dan menampilkannya
-- SATU KALI di console. Semua akun seed ditandai must_change_password = 1 dan
-- wajib diganti pengguna saat login pertama.
--
-- 1) Akun Users:
--    - superadmin      | role: 'superadmin' | full_name: 'Super Administrator JEMBAR'
--    - admin           | role: 'admin'      | full_name: 'Administrator JEMBAR'
--    - tim_umum        | role: 'tim'        | full_name: 'Tim Kerja Umum'
--    - tim_produksi    | role: 'tim'        | full_name: 'Tim Kerja Statistik Produksi'
--    - tim_distribusi  | role: 'tim'        | full_name: 'Tim Kerja Statistik Distribusi'
--    - tim_sosial      | role: 'tim'        | full_name: 'Tim Kerja Statistik Sosial'
--    - tim_pengolahan  | role: 'tim'        | full_name: 'Tim Kerja Pengolahan dan Layanan Statistik'
--    - tim_sektoral    | role: 'tim'        | full_name: 'Tim Kerja Pembinaan & Evaluasi Statistik Sektoral'
--    - tim_zi_sakip    | role: 'tim'        | full_name: 'Tim Kerja ZI & SAKIP'
--
-- 2) Folder Awal (10 folder di bawah "D:\Drive BPS Jember", termasuk _arsip_2026
--    dan _hapus sebagai folder trash).
--
-- 3) Pemetaan folder_permissions: tiap akun tim memiliki folder timnya sendiri
--    (read=1, write=1, delete=1) dan folder Bersama (read=1, write=1, delete=0).
--    Akses folder _arsip_2026 dan _hapus hanya untuk superadmin/admin via role.
-- ============================================================================
