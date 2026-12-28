-- ============================================================================
-- JEMBAR — Drive Kegiatan LAN BPS Kabupaten Jember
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
  `role` ENUM('superadmin', 'admin', 'tim') NOT NULL DEFAULT 'tim',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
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
    'denied'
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

-- ============================================================================
-- RENCANA SEED AWAL (Dieksekusi oleh database/seed.php pada Fase 1)
-- Password WAJIB di-generate via password_hash($plain, PASSWORD_BCRYPT) dari ENV/CLI,
-- bukan disimpan plaintext di SQL.
--
-- 1) Akun Users:
--    - superadmin | role: 'superadmin' | full_name: 'Super Administrator JEMBAR'
--    - admin      | role: 'admin'      | full_name: 'Administrator JEMBAR'
--    - tim_a      | role: 'tim'        | full_name: 'Tim A BPS Jember'
--    - tim_b      | role: 'tim'        | full_name: 'Tim B BPS Jember'
--
-- 2) Folder Awal (di bawah "D:\Drive BPS Jember"):
--    - slug: 'tim-a'      | physical_name: 'Tim-A'       | display_name: 'Folder Tim A'
--    - slug: 'tim-b'      | physical_name: 'Tim-B'       | display_name: 'Folder Tim B'
--    - slug: 'bersama'    | physical_name: 'Bersama'     | display_name: 'Folder Bersama'
--    - slug: 'arsip-2026' | physical_name: '_arsip_2026' | display_name: 'Arsip Tahun 2026'
--
-- 3) Pemetaan folder_permissions:
--    - admin : akses otomatis semua folder aktif via role 'admin' (tanpa perlu baris izin)
--    - tim_a : Tim-A (read=1, write=1, delete=1), Bersama (read=1, write=1, delete=0)
--    - tim_b : Tim-B (read=1, write=1, delete=1), Bersama (read=1, write=1, delete=0)
-- ============================================================================
