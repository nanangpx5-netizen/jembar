<?php
declare(strict_types=1);

class DriveController
{
    public function __construct(private PDO $pdo, private UserModel $userModel, private FolderModel $folderModel, private FileModel $fileModel) {}

    private function requireLogin(): void
    {
        if (empty($_SESSION['user_id']) || (int)($_SESSION['user_id'] ?? 0) <= 0) {
            header('Location: /login');
        exit;
    }
}

    public function dashboard(): void
    {
        $this->requireLogin();
        $userId = (int)$_SESSION['user_id'];
        $role = (string)$_SESSION['role'];
        $full_name = (string)($_SESSION['full_name'] ?? $_SESSION['username'] ?? '');
        $csrf_token = csrf_token();
        $folders = $this->folderModel->getAccessibleFolders($userId, $role);
        $folderId = isset($_GET['folder_id']) ? (int)$_GET['folder_id'] : 0;
        $currentFolder = null;
        $files = [];
        $subfolders = [];
        $folderTree = [];
        $can_write = false;
        $can_delete = false;
        $current_folder_id = $folderId > 0 ? (string)$folderId : '';
        $current_path = (string)($_GET['path'] ?? '');
        $recent_logs = [];
        if ($folderId > 0) {
            $currentFolder = $this->folderModel->findAccessibleFolderById($folderId, $userId, $role);
            if ($currentFolder === null) {
                jembar_audit_log($this->pdo, $userId, $folderId, 'denied', null, 'Akses folder tidak diizinkan');
                http_response_code(403);
                echo 'Forbidden';
                return;
            }
            $can_write = $this->folderModel->checkPermission($userId, 'mkdir', $folderId, $role);
            $can_delete = $this->folderModel->checkPermission($userId, 'delete', $folderId, $role);
            $base = jembar_resolve_folder_base((string)$currentFolder['physical_name']);
            if ($base !== null) {
                $files = $this->fileModel->listDirectory($base, $current_path);
                $folderTree = $this->fileModel->getFolderTree($base, 3);
            }
            jembar_audit_log($this->pdo, $userId, $folderId, 'list', $current_path, 'List direktori');
        }
        if (in_array($role, ['superadmin', 'admin'], true)) {
            $stmt = $this->pdo->query(
                'SELECT a.*, u.username, u.full_name, f.physical_name AS folder_name
                 FROM audit_logs a
                 LEFT JOIN users u ON u.id = a.user_id
                 LEFT JOIN folders f ON f.id = a.folder_id
                 ORDER BY a.id DESC LIMIT 15'
            );
            $recent_logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        require __DIR__ . '/../Views/dashboard.php';
    }

    public function upload(): void
    {
        $this->requireLogin();
        if (!verify_csrf()) {
            http_response_code(419);
            echo 'CSRF invalid';
            return;
        }
        $userId = (int)$_SESSION['user_id'];
        $role = (string)$_SESSION['role'];
        $folderId = (int)($_POST['folder_id'] ?? 0);
        $relative = (string)($_POST['path'] ?? $_POST['sub_path'] ?? '');
        if (!$this->folderModel->checkPermission($userId, 'upload', $folderId, $role)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', null, 'Upload tanpa izin');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $folder = $this->folderModel->findAccessibleFolderById($folderId, $userId, $role);
        if ($folder === null) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', null, 'Folder tidak ditemukan');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $base = jembar_resolve_folder_base((string)$folder['physical_name']);
        if ($base === null) {
            http_response_code(404);
            echo 'Folder not found';
            return;
        }
        $target = jembar_guard_path($base, $relative);
        if ($target === null) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', null, 'Path tidak valid');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $result = $this->fileModel->validateUpload($_FILES['file'] ?? [], 26214400);
        if (!($result['ok'] ?? false)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', (string)($_FILES['file']['name'] ?? ''), (string)($result['error'] ?? 'Upload tidak valid'));
            http_response_code(400);
            echo 'Bad Request';
            return;
        }
        $safe = (string)$result['safe_name'];
        $dest = rtrim($target, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $safe;
        if (!move_uploaded_file((string)($_FILES['file']['tmp_name'] ?? ''), $dest)) {
            http_response_code(500);
            echo 'Upload failed';
            return;
        }
        jembar_audit_log($this->pdo, $userId, $folderId, 'upload', $safe, 'Upload file');
        $redirect = '/folder/' . $folderId;
        if ($relative !== '' && $relative !== '.') {
            $redirect .= '?path=' . rawurlencode($relative);
        }
        header('Location: ' . $redirect);
        exit;
    }

    public function download(): void
    {
        $this->requireLogin();
        $userId = (int)$_SESSION['user_id'];
        $role = (string)$_SESSION['role'];
        $folderId = (int)($_GET['folder_id'] ?? 0);
        $relative = (string)($_GET['path'] ?? '');
        if (!$this->folderModel->checkPermission($userId, 'download', $folderId, $role)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'Download tanpa izin');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $folder = $this->folderModel->findAccessibleFolderById($folderId, $userId, $role);
        if ($folder === null) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'Folder tidak ditemukan');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $base = jembar_resolve_folder_base((string)$folder['physical_name']);
        if ($base === null) {
            http_response_code(404);
            echo 'Folder not found';
            return;
        }
        $target = $this->fileModel->resolveExistingFile($base, $relative);
        if ($target === null) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'File tidak ditemukan/tidak aman');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $name = basename($target);
        header('Content-Type: application/octet-stream');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize($target));
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        readfile($target);
        jembar_audit_log($this->pdo, $userId, $folderId, 'download', $relative, 'Download file');
        exit;
    }

    public function delete(): void
    {
        $this->requireLogin();
        if (!verify_csrf()) {
            http_response_code(419);
            echo 'CSRF invalid';
            return;
        }
        $userId = (int)$_SESSION['user_id'];
        $role = (string)$_SESSION['role'];
        $folderId = (int)($_POST['folder_id'] ?? 0);
        $relative = (string)($_POST['path'] ?? '');
        if (!$this->folderModel->checkPermission($userId, 'delete', $folderId, $role)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'Delete tanpa izin');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $folder = $this->folderModel->findAccessibleFolderById($folderId, $userId, $role);
        if ($folder === null) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'Folder tidak ditemukan');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $base = jembar_resolve_folder_base((string)$folder['physical_name']);
        if ($base === null) {
            http_response_code(404);
            echo 'Folder not found';
            return;
        }
        $target = $this->fileModel->resolveExistingFile($base, $relative);
        if ($target === null) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'File tidak ditemukan/tidak aman');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        @unlink($target);
        jembar_audit_log($this->pdo, $userId, $folderId, 'delete', $relative, 'Hapus file');
        $back = $relative;
        if ($back !== '' && $back !== '.') {
            $back = dirname($back);
        }
        $redirect = '/folder/' . $folderId;
        if ($back !== '' && $back !== '.') {
            $redirect .= '?path=' . rawurlencode($back);
        }
        header('Location: ' . $redirect);
        exit;
    }

    public function mkdir(): void
    {
        $this->requireLogin();
        if (!verify_csrf()) {
            http_response_code(419);
            echo 'CSRF invalid';
            return;
        }
        $userId = (int)$_SESSION['user_id'];
        $role = (string)$_SESSION['role'];
        $folderId = (int)($_POST['folder_id'] ?? 0);
        $name = (string)($_POST['folder_name'] ?? $_POST['name'] ?? '');
        if (!$this->folderModel->checkPermission($userId, 'mkdir', $folderId, $role)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $name, 'mkdir tanpa izin');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $folder = $this->folderModel->findAccessibleFolderById($folderId, $userId, $role);
        if ($folder === null) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $name, 'Folder tidak ditemukan');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $base = jembar_resolve_folder_base((string)$folder['physical_name']);
        if ($base === null) {
            http_response_code(404);
            echo 'Folder not found';
            return;
        }
        $safe = $this->fileModel->sanitizeFileName($name);
        if ($safe === '') {
            http_response_code(400);
            echo 'Nama folder tidak valid';
            return;
        }
        $relative = (string)($_POST['sub_path'] ?? $_POST['path'] ?? '');
        $target = jembar_guard_path($base, $relative);
        if ($target === null) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $name, 'Path tidak valid');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $newPath = rtrim($target, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $safe;
        if (!is_dir($newPath)) {
            mkdir($newPath, 0775, true);
        }
        jembar_audit_log($this->pdo, $userId, $folderId, 'mkdir', $safe, 'Buat sub-folder');
        $redirect = '/dashboard?folder_id=' . $folderId;
        if ($relative !== '' && $relative !== '.') {
            $redirect .= '&path=' . rawurlencode($relative);
        }
        header('Location: ' . $redirect);
        exit;
    }
}
