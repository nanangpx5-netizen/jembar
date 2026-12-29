<?php
declare(strict_types=1);

class BackupController
{
    public function __construct(private PDO $pdo, private BackupService $backup) {}

    public function index(): void
    {
        $this->requireSuperadmin();
        $backups = $this->backup->listBackups();
        $csrf_token = csrf_token();
        $error = $_SESSION['flash_error'] ?? '';
        $success = $_SESSION['flash'] ?? '';
        unset($_SESSION['flash_error'], $_SESSION['flash']);
        require __DIR__ . '/../Views/backup.php';
    }

    public function create(): void
    {
        $this->requireSuperadmin();
        if (!verify_csrf()) {
            http_response_code(419);
            echo 'CSRF invalid';
            return;
        }
        $label = trim((string)($_POST['label'] ?? ''));
        $result = $this->backup->create($label);
        if ($result['ok']) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Backup berhasil dibuat: ' . (string)($result['backup'] ?? '') . ' (' . $this->formatSize((int)($result['db_size'] ?? 0) + (int)($result['storage_size'] ?? 0)) . ', ' . (int)($result['files_count'] ?? 0) . ' berkas).'];
        } else {
            $_SESSION['flash_error'] = 'Backup gagal: ' . (string)($result['error'] ?? 'terjadi kesalahan');
        }
        header('Location: /backup');
        exit;
    }

    public function restore(): void
    {
        $this->requireSuperadmin();
        if (!verify_csrf()) {
            http_response_code(419);
            echo 'CSRF invalid';
            return;
        }
        $backupName = (string)($_POST['backup_name'] ?? '');
        $result = $this->backup->restore($backupName);
        if ($result['ok']) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Restore backup "' . e($backupName) . '" berhasil.'];
        } else {
            $_SESSION['flash_error'] = 'Restore gagal: ' . implode('; ', $result['errors'] ?? ['terjadi kesalahan']);
        }
        header('Location: /backup');
        exit;
    }

    public function delete(): void
    {
        $this->requireSuperadmin();
        if (!verify_csrf()) {
            http_response_code(419);
            echo 'CSRF invalid';
            return;
        }
        $backupName = (string)($_POST['backup_name'] ?? '');
        $ok = $this->backup->delete($backupName);
        if ($ok) {
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Backup "' . e($backupName) . '" dihapus.'];
        } else {
            $_SESSION['flash_error'] = 'Gagal menghapus backup.';
        }
        header('Location: /backup');
        exit;
    }

    public function download(string $backupName): void
    {
        $this->requireSuperadmin();
        if (strpos($backupName, '..') !== false || strpos($backupName, '/') !== false || strpos($backupName, '\\') !== false) {
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $backupDir = $this->backup->backupRoot() . DIRECTORY_SEPARATOR . $backupName;
        $zipPath = $backupDir . '.zip';
        if (!is_file($zipPath)) {
            $this->zipDirectory($backupDir, $zipPath);
        }
        if (!is_file($zipPath)) {
            http_response_code(404);
            echo 'Backup tidak ditemukan';
            return;
        }
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . basename($zipPath) . '"');
        header('Content-Length: ' . (int)filesize($zipPath));
        header('Cache-Control: private, no-store');
        readfile($zipPath);
        exit;
    }

    private function requireSuperadmin(): void
    {
        $user = jembar_current_user($this->pdo, new UserModel($this->pdo));
        if ($user === null || (string)$user['role'] !== 'superadmin') {
            jembar_audit_log($this->pdo, $user ? (int)$user['id'] : null, null, 'denied', null, 'Akses backup tanpa izin superadmin');
            http_response_code(403);
            echo 'Forbidden';
            exit;
        }
    }

    private function formatSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1, ',', '.') . ' KB';
        }
        if ($bytes < 1073741824) {
            return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
        }
        return number_format($bytes / 1073741824, 1, ',', '.') . ' GB';
    }

    private function zipDirectory(string $source, string $destination): void
    {
        $zip = new ZipArchive();
        if ($zip->open($destination, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return;
        }
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->isLink()) {
                continue;
            }
            $realPath = $file->getRealPath();
            if ($realPath === false) {
                continue;
            }
            $relativePath = substr($realPath, strlen($source) + 1);
            $zip->addFile($realPath, $relativePath);
        }
        $zip->close();
    }
}
