<?php
declare(strict_types=1);

// CLI-only: jalankan backup otomatis (untuk dijadwalkan via Task Scheduler / cron).
// Contoh: php scripts/backup.php ["label"]
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$base = dirname(__DIR__);
require $base . '/config/database.php';
require $base . '/config/storage.php';
require $base . '/app/Services/BackupService.php';

$pdo = jembar_db();
$svc = new BackupService($pdo);
$label = $argv[1] ?? 'scheduled_' . date('Ymd_His');

$result = $svc->create($label);
if ($result['ok']) {
    echo "BACKUP OK: {$result['backup']}\n";
    echo "  DB: " . $result['db_size'] . " bytes\n";
    echo "  Storage: " . $result['storage_size'] . " bytes, {$result['files_count']} berkas\n";
    exit(0);
} else {
    fwrite(STDERR, "BACKUP FAILED: {$result['error']}\n");
    exit(1);
}
