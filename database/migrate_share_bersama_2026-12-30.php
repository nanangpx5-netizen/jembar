<?php
declare(strict_types=1);

// Migrasi idempoten fitur share selektif Folder Bersama (30 Desember 2026, CLI only):
// Tambah tabel folder_shares untuk pembatasan per item (berkas/subfolder) di
// Folder Bersama: admin/superadmin membagikan item hanya ke akun tim tertentu
// dengan flag baca/tulis/hapus per akun. Item tanpa baris share tetap mengikuti
// izin folder induk (folder_permissions) seperti semula.
// Jalankan: php database/migrate_share_bersama_2026-12-30.php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$base = dirname(__DIR__);
require $base . '/config/database.php';
$pdo = jembar_db();

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS `folder_shares` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
);

echo "PASS: tabel folder_shares tersedia.\n";
echo "Migrasi selesai.\n";
