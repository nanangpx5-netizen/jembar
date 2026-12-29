<?php
declare(strict_types=1);

// Migrasi idempoten perbaikan keamanan 29 Desember 2026 (CLI only):
// 1) Tambah kolom users.must_change_password bila belum ada; akun aktif yang
//    sudah terlanjur memakai password lama ditandai wajib ganti SATU KALI migrasi.
// 2) Perluas ENUM audit_logs.action untuk audit sukses mutasi akun/izin.
// Jalankan: php database/migrate_perbaikan_2026-12-29.php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$base = dirname(__DIR__);
require $base . '/config/database.php';
$pdo = jembar_db();

$hasColumn = (int)$pdo->query(
    "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'must_change_password'"
)->fetchColumn() > 0;

if (!$hasColumn) {
    $pdo->exec("ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = wajib ganti password saat login pertama/ganti berikutnya' AFTER is_active");
    $pdo->exec('UPDATE users SET must_change_password = 1 WHERE is_active = 1');
    echo "PASS: kolom users.must_change_password ditambahkan; semua akun aktif ditandai wajib ganti password.\n";
} else {
    echo "SKIP: kolom users.must_change_password sudah ada.\n";
}

$pdo->exec(
    "ALTER TABLE audit_logs MODIFY action ENUM(
        'login','logout','login_failed','list','upload','download','mkdir','rename','delete','denied',
        'user_create','user_update','user_delete','password_change','permission_update'
    ) NOT NULL"
);
echo "PASS: ENUM audit_logs.action diperluas.\n";

echo "Migrasi selesai.\n";
