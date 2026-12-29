<?php
declare(strict_types=1);

class BackupService
{
    private PDO $pdo;
    private string $backupRoot;
    private int $keepBackups;
    private string $dbName;
    private string $dbUser;
    private string $dbPass;
    private string $dbHost;
    private string $dbPort;
    private string $storageRoot;
    private string $mysqldump;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->backupRoot = rtrim(getenv('JEMBAR_BACKUP_ROOT') ?: (dirname($_SERVER['SCRIPT_FILENAME'] ?? __FILE__) . '/storage/backups'), '/\\');
        $this->keepBackups = (int)(getenv('JEMBAR_BACKUP_KEEP') ?: 10);
        $this->dbName = getenv('JEMBAR_DB_NAME') ?: 'jembar_drive';
        $this->dbUser = getenv('JEMBAR_DB_USER') ?: 'root';
        $this->dbPass = getenv('JEMBAR_DB_PASS') ?: '';
        $this->dbHost = getenv('JEMBAR_DB_HOST') ?: '127.0.0.1';
        $this->dbPort = getenv('JEMBAR_DB_PORT') ?: '3306';
        $this->storageRoot = rtrim(str_replace('\\', '/', getenv('JEMBAR_STORAGE_ROOT') ?: 'D:/Drive BPS Jember'), '/');
        $this->mysqldump = $this->findMysqldump();
    }

    public function backupRoot(): string
    {
        return $this->backupRoot;
    }

    public function listBackups(): array
    {
        $out = [];
        if (!is_dir($this->backupRoot)) {
            return $out;
        }
        foreach (scandir($this->backupRoot) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $dir = $this->backupRoot . DIRECTORY_SEPARATOR . $name;
            if (!is_dir($dir)) {
                continue;
            }
            $manifest = $dir . DIRECTORY_SEPARATOR . 'manifest.json';
            $meta = [];
            if (is_file($manifest)) {
                $meta = json_decode((string)@file_get_contents($manifest), true) ?: [];
            }
            $out[] = [
                'name' => $name,
                'path' => $dir,
                'created_at' => $meta['created_at'] ?? date('Y-m-d H:i:s', @filemtime($dir)),
                'db_size' => $meta['db_size'] ?? 0,
                'storage_size' => $meta['storage_size'] ?? 0,
                'files_count' => $meta['files_count'] ?? 0,
                'status' => $meta['status'] ?? 'unknown',
            ];
        }
        usort($out, static fn($a, $b) => strcmp($b['created_at'], $a['created_at']));
        return $out;
    }

    public function create(string $label = ''): array
    {
        $ts = date('Ymd_His');
        $dirName = 'backup_' . $ts . ($label !== '' ? '_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $label) : '');
        $backupDir = $this->backupRoot . DIRECTORY_SEPARATOR . $dirName;
        if (!@mkdir($backupDir, 0775, true)) {
            return ['ok' => false, 'error' => 'Gagal membuat direktori backup: ' . $backupDir];
        }

        $dbDump = $backupDir . DIRECTORY_SEPARATOR . 'database.sql';
        $dbOk = $this->dumpDatabase($dbDump);
        $dbSize = $dbOk ? (int)@filesize($dbDump) : 0;

        $storageOk = true;
        $storageSize = 0;
        $filesCount = 0;
        if (is_dir($this->storageRoot)) {
            $res = $this->copyStorage($backupDir . DIRECTORY_SEPARATOR . 'storage');
            $storageOk = $res['ok'];
            $storageSize = $res['size'] ?? 0;
            $filesCount = $res['count'] ?? 0;
        }

        $status = ($dbOk && $storageOk) ? 'ok' : 'partial';
        $manifest = [
            'created_at' => date('Y-m-d H:i:s'),
            'label' => $label,
            'db_dump' => $dbOk ? 'database.sql' : null,
            'db_size' => $dbSize,
            'storage_copied' => $storageOk,
            'storage_size' => $storageSize,
            'files_count' => $filesCount,
            'status' => $status,
            'storage_root' => $this->storageRoot,
        ];
        @file_put_contents($backupDir . DIRECTORY_SEPARATOR . 'manifest.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        $this->pruneOldBackups();

        return [
            'ok' => $status === 'ok',
            'status' => $status,
            'backup' => $dirName,
            'path' => $backupDir,
            'db_size' => $dbSize,
            'storage_size' => $storageSize,
            'files_count' => $filesCount,
            'error' => !$dbOk ? 'Gagal dump database' : (!$storageOk ? 'Gagal menyalin storage' : ''),
        ];
    }

    public function restore(string $backupName): array
    {
        $backupDir = $this->backupRoot . DIRECTORY_SEPARATOR . $backupName;
        if (!is_dir($backupDir)) {
            return ['ok' => false, 'error' => 'Backup tidak ditemukan: ' . $backupName];
        }
        $manifestPath = $backupDir . DIRECTORY_SEPARATOR . 'manifest.json';
        if (!is_file($manifestPath)) {
            return ['ok' => false, 'error' => 'Manifest backup tidak ditemukan'];
        }
        $manifest = json_decode((string)@file_get_contents($manifestPath), true) ?: [];

        $errors = [];

        if (!empty($manifest['db_dump']) && is_file($backupDir . DIRECTORY_SEPARATOR . $manifest['db_dump'])) {
            $dbOk = $this->restoreDatabase($backupDir . DIRECTORY_SEPARATOR . $manifest['db_dump']);
            if (!$dbOk) {
                $errors[] = 'Gagal memulihkan database';
            }
        }

        if ($manifest['storage_copied'] ?? false) {
            $storageBackup = $backupDir . DIRECTORY_SEPARATOR . 'storage';
            if (is_dir($storageBackup)) {
                $stOk = $this->restoreStorage($storageBackup);
                if (!$stOk) {
                    $errors[] = 'Gagal memulihkan storage';
                }
            }
        }

        return [
            'ok' => count($errors) === 0,
            'errors' => $errors,
            'backup' => $backupName,
        ];
    }

    public function delete(string $backupName): bool
    {
        $backupDir = $this->backupRoot . DIRECTORY_SEPARATOR . $backupName;
        if (!is_dir($backupDir) || strpos($backupName, '..') !== false || strpos($backupName, '/') !== false || strpos($backupName, '\\') !== false) {
            return false;
        }
        return $this->rrmdir($backupDir);
    }

    private function dumpDatabase(string $outputFile): bool
    {
        if ($this->mysqldump === '') {
            return false;
        }
        $cmd = sprintf(
            '"%s" -h %s -P %s -u %s %s %s > "%s" 2>NUL',
            $this->mysqldump,
            escapeshellarg($this->dbHost),
            escapeshellarg($this->dbPort),
            escapeshellarg($this->dbUser),
            $this->dbPass !== '' ? '-p' . escapeshellarg($this->dbPass) : '',
            escapeshellarg($this->dbName),
            escapeshellarg($outputFile)
        );
        $code = 0;
        exec($cmd, $out, $code);
        return $code === 0 && is_file($outputFile) && filesize($outputFile) > 0;
    }

    private function restoreDatabase(string $dumpFile): bool
    {
        $mysql = $this->findMysql();
        if ($mysql === '') {
            return false;
        }
        $cmd = sprintf(
            '"%s" -h %s -P %s -u %s %s %s < "%s" 2>NUL',
            $mysql,
            escapeshellarg($this->dbHost),
            escapeshellarg($this->dbPort),
            escapeshellarg($this->dbUser),
            $this->dbPass !== '' ? '-p' . escapeshellarg($this->dbPass) : '',
            escapeshellarg($this->dbName),
            escapeshellarg($dumpFile)
        );
        $code = 0;
        exec($cmd, $out, $code);
        return $code === 0;
    }

    private function copyStorage(string $dest): array
    {
        $src = $this->storageRoot;
        if (!is_dir($src)) {
            return ['ok' => false, 'size' => 0, 'count' => 0];
        }
        if (!@mkdir($dest, 0775, true)) {
            return ['ok' => false, 'size' => 0, 'count' => 0];
        }
        $size = 0;
        $count = 0;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isLink()) {
                continue;
            }
            $rel = substr($file->getPathname(), strlen($src));
            $target = $dest . DIRECTORY_SEPARATOR . ltrim($rel, '/\\');
            if ($file->isDir()) {
                if (!is_dir($target)) {
                    @mkdir($target, 0775, true);
                }
                continue;
            }
            $targetDir = dirname($target);
            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0775, true);
            }
            if (@copy($file->getPathname(), $target)) {
                $size += (int)$file->getSize();
                $count++;
            }
        }
        return ['ok' => true, 'size' => $size, 'count' => $count];
    }

    private function restoreStorage(string $src): bool
    {
        $dest = $this->storageRoot;
        if (!is_dir($src)) {
            return false;
        }
        if (!is_dir($dest) && !@mkdir($dest, 0775, true)) {
            return false;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isLink()) {
                continue;
            }
            $rel = substr($file->getPathname(), strlen($src));
            $target = $dest . DIRECTORY_SEPARATOR . ltrim($rel, '/\\');
            if ($file->isDir()) {
                if (!is_dir($target)) {
                    @mkdir($target, 0775, true);
                }
                continue;
            }
            $targetDir = dirname($target);
            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0775, true);
            }
            @copy($file->getPathname(), $target);
        }
        return true;
    }

    private function pruneOldBackups(): void
    {
        $backups = $this->listBackups();
        if (count($backups) <= $this->keepBackups) {
            return;
        }
        foreach (array_slice($backups, $this->keepBackups) as $b) {
            $this->delete($b['name']);
        }
    }

    private function rrmdir(string $dir): bool
    {
        if (!is_dir($dir)) {
            return true;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $file) {
            if ($file->isDir()) {
                @rmdir($file->getPathname());
            } else {
                @unlink($file->getPathname());
            }
        }
        return @rmdir($dir);
    }

    private function findMysqldump(): string
    {
        $candidates = [
            'C:/laragon/bin/mysql/mysql-8.0.30-winx64/bin/mysqldump.exe',
            'C:/laragon/bin/mysql/bin/mysqldump.exe',
            'C:/xampp/mysql/bin/mysqldump.exe',
            'C:/Program Files/MySQL/MySQL Server 8.0/bin/mysqldump.exe',
        ];
        foreach ($candidates as $p) {
            if (is_file($p)) {
                return $p;
            }
        }
        $w = trim((string)@shell_exec('where mysqldump 2>NUL'));
        $first = strtok($w, "\r\n");
        return ($first !== false && is_file($first)) ? $first : '';
    }

    private function findMysql(): string
    {
        $candidates = [
            'C:/laragon/bin/mysql/mysql-8.0.30-winx64/bin/mysql.exe',
            'C:/laragon/bin/mysql/bin/mysql.exe',
            'C:/xampp/mysql/bin/mysql.exe',
            'C:/Program Files/MySQL/MySQL Server 8.0/bin/mysql.exe',
        ];
        foreach ($candidates as $p) {
            if (is_file($p)) {
                return $p;
            }
        }
        $w = trim((string)@shell_exec('where mysql 2>NUL'));
        $first = strtok($w, "\r\n");
        return ($first !== false && is_file($first)) ? $first : '';
    }
}
