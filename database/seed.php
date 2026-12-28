<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$base = dirname(__DIR__);
require $base . '/config/database.php';
$storagePath = $base . '/config/storage.php';
if (is_file($storagePath)) {
    require $storagePath;
}

$pdo = jembar_db();

$users = [
    ['username' => 'superadmin', 'full_name' => 'Super Administrator JEMBAR', 'password' => 'super123', 'role' => 'superadmin'],
    ['username' => 'admin', 'full_name' => 'Administrator JEMBAR', 'password' => 'admin123', 'role' => 'admin'],
    ['username' => 'tim_umum', 'full_name' => 'Tim Kerja Umum', 'password' => 'umum123', 'role' => 'tim'],
    ['username' => 'tim_produksi', 'full_name' => 'Tim Kerja Statistik Produksi', 'password' => 'prod123', 'role' => 'tim'],
    ['username' => 'tim_distribusi', 'full_name' => 'Tim Kerja Statistik Distribusi', 'password' => 'dist123', 'role' => 'tim'],
    ['username' => 'tim_sosial', 'full_name' => 'Tim Kerja Statistik Sosial', 'password' => 'sosial123', 'role' => 'tim'],
    ['username' => 'tim_pengolahan', 'full_name' => 'Tim Kerja Pengolahan dan Layanan Statistik', 'password' => 'olah123', 'role' => 'tim'],
    ['username' => 'tim_sektoral', 'full_name' => 'Tim Kerja Pembinaan & Evaluasi Statistik Sektoral', 'password' => 'sektoral123', 'role' => 'tim'],
];

foreach ($users as $u) {
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = :u');
    $stmt->execute([':u' => $u['username']]);
    if ($stmt->fetchColumn() === false) {
        $hash = password_hash($u['password'], PASSWORD_BCRYPT);
        $ins = $pdo->prepare(
            'INSERT INTO users (username, full_name, password_hash, role, is_active) VALUES (:u, :f, :p, :r, 1)'
        );
        $ins->execute([':u' => $u['username'], ':f' => $u['full_name'], ':p' => $hash, ':r' => $u['role']]);
    }
}

$folders = [
    ['slug' => 'umum', 'physical_name' => 'Umum', 'display_name' => '1. Umum'],
    ['slug' => 'statistik-produksi', 'physical_name' => 'Statistik-Produksi', 'display_name' => '2. Statistik Produksi'],
    ['slug' => 'statistik-distribusi', 'physical_name' => 'Statistik-Distribusi', 'display_name' => '3. Statistik Distribusi'],
    ['slug' => 'statistik-sosial', 'physical_name' => 'Statistik-Sosial', 'display_name' => '4. Statistik Sosial'],
    ['slug' => 'pengolahan-layanan', 'physical_name' => 'Pengolahan-Layanan', 'display_name' => '5. Pengolahan dan Layanan Statistik'],
    ['slug' => 'pembinaan-sektoral', 'physical_name' => 'Pembinaan-Sektoral', 'display_name' => '6. Pembinaan Statistik Sektoral & EPSS'],
    ['slug' => 'bersama', 'physical_name' => 'Bersama', 'display_name' => 'Folder Bersama'],
    ['slug' => 'arsip-2026', 'physical_name' => '_arsip_2026', 'display_name' => 'Arsip Tahun 2026'],
    ['slug' => 'hapus', 'physical_name' => '_hapus', 'display_name' => 'Folder Hapus (Trash)'],
];

foreach ($folders as $f) {
    $stmt = $pdo->prepare('SELECT id FROM folders WHERE slug = :s');
    $stmt->execute([':s' => $f['slug']]);
    if ($stmt->fetchColumn() === false) {
        $ins = $pdo->prepare(
            'INSERT INTO folders (slug, display_name, physical_name, is_active) VALUES (:s, :d, :p, 1)'
        );
        $ins->execute([':s' => $f['slug'], ':d' => $f['display_name'], ':p' => $f['physical_name']]);
    }
}

function userId(PDO $pdo, string $username): ?int
{
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = :u');
    $stmt->execute([':u' => $username]);
    $v = $stmt->fetchColumn();
    return $v === false ? null : (int)$v;
}

function folderId(PDO $pdo, string $slug): ?int
{
    $stmt = $pdo->prepare('SELECT id FROM folders WHERE slug = :s');
    $stmt->execute([':s' => $slug]);
    $v = $stmt->fetchColumn();
    return $v === false ? null : (int)$v;
}

$perms = [
    'tim_umum' => ['umum' => [1, 1, 1], 'bersama' => [1, 1, 0]],
    'tim_produksi' => ['statistik-produksi' => [1, 1, 1], 'bersama' => [1, 1, 0]],
    'tim_distribusi' => ['statistik-distribusi' => [1, 1, 1], 'bersama' => [1, 1, 0]],
    'tim_sosial' => ['statistik-sosial' => [1, 1, 1], 'bersama' => [1, 1, 0]],
    'tim_pengolahan' => ['pengolahan-layanan' => [1, 1, 1], 'bersama' => [1, 1, 0]],
    'tim_sektoral' => ['pembinaan-sektoral' => [1, 1, 1], 'bersama' => [1, 1, 0]],
];

foreach ($perms as $uname => $folders) {
    $uid = userId($pdo, $uname);
    if ($uid === null) {
        continue;
    }
    foreach ($folders as $slug => $flags) {
        $fid = folderId($pdo, $slug);
        if ($fid === null) {
            continue;
        }
        $stmt = $pdo->prepare('SELECT id FROM folder_permissions WHERE user_id = :u AND folder_id = :f');
        $stmt->execute([':u' => $uid, ':f' => $fid]);
        if ($stmt->fetchColumn() === false) {
            $ins = $pdo->prepare(
                'INSERT INTO folder_permissions (user_id, folder_id, can_read, can_write, can_delete) VALUES (:u, :f, :r, :w, :d)'
            );
            $ins->execute([':u' => $uid, ':f' => $fid, ':r' => $flags[0], ':w' => $flags[1], ':d' => $flags[2]]);
        }
    }
}

echo "Seed selesai.\n";
