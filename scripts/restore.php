<?php
declare(strict_types=1);

// CLI-only: pulihkan backup dari direktori nama (mis. backup_20261229_040000).
// Contoh: php scripts/restore.php backup_20261229_040000
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

if (!isset($argv[1]) || $argv[1] === '') {
    fwrite(STDERR, "Usage: php scripts/restore.php <nama_backup>\n");
    exit(1);
}

$base = dirname(__DIR__);
require $base . '/config/database.php';
require $base . '/config/storage.php';
require $base . '/app/Services/BackupService.php';

$pdo = jembar_db();
$svc = new BackupService($pdo);

$result = $svc->restore($argv[1]);
if ($result['ok']) {
    echo "RESTORE OK: {$argv[1]}\n";
    exit(0);
} else {
    fwrite(STDERR, "RESTORE FAILED: " . implode('; ', $result['errors'] ?? ['terjadi kesalahan']) . "\n");
    exit(1);
}
