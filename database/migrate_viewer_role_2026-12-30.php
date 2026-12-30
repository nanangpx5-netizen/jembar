<?php
declare(strict_types=1);

// Migrasi idempoten penambahan role 'viewer' pada tabel users (30 Desember 2026, CLI only).
// Jalankan: php database/migrate_viewer_role_2026-12-30.php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$base = dirname(__DIR__);
require $base . '/config/database.php';
$pdo = jembar_db();

$stmt = $pdo->query(
    "SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'"
);
$colType = (string)$stmt->fetchColumn();

if (str_contains($colType, "'viewer'")) {
    echo "SKIP: kolom users.role sudah mendukung 'viewer' ({$colType}).\n";
} else {
    $pdo->exec(
        "ALTER TABLE `users`
         MODIFY COLUMN `role` ENUM('superadmin', 'admin', 'tim', 'viewer') NOT NULL DEFAULT 'tim'"
    );
    echo "PASS: kolom users.role diperbarui untuk mendukung 'viewer'.\n";
}

echo "Migrasi selesai.\n";
