<?php
declare(strict_types=1);

// CLI-only: reset password user (default superadmin) dan tandai wajib ganti
// saat login berikutnya.
// Usage: php scripts/reset_password.php [username] [password_baru]
// Jika password tidak diisi, akan dibaca dari ENV JEMBAR_RESET_PASSWORD.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$base = dirname(__DIR__);
require $base . '/config/database.php';
require $base . '/app/Models/UserModel.php';

$username = $argv[1] ?? 'superadmin';
$password = $argv[2] ?? getenv('JEMBAR_RESET_PASSWORD');

if ($password === '' || !is_string($password)) {
    fwrite(STDERR, "Usage: php scripts/reset_password.php <username> <password_baru>\n");
    fwrite(STDERR, "   atau: JEMBAR_RESET_PASSWORD=<password_baru> php scripts/reset_password.php <username>\n");
    fwrite(STDERR, "Contoh: php scripts/reset_password.php superadmin rahasia123\n");
    exit(1);
}

$pdo = jembar_db();
$um = new UserModel($pdo);

$user = $um->findByUsername($username);
if ($user === null) {
    fwrite(STDERR, "User '$username' tidak ditemukan.\n");
    exit(1);
}

if (!$um->updatePassword((int)$user['id'], $password, true, true)) {
    fwrite(STDERR, "Gagal mengubah password.\n");
    exit(1);
}

$password = '';
echo "Password user '$username' berhasil direset.\n";
echo "Akun ditandai wajib ganti password saat login pertama.\n";
exit(0);
