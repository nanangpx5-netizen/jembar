<?php
declare(strict_types=1);

class UserController
{
    public function __construct(private PDO $pdo, private UserModel $userModel, private FolderModel $folderModel) {}

    private function requireManager(): void
    {
        $role = $_SESSION['role'] ?? '';
        if (!in_array($role, ['superadmin','admin'], true)) {
            jembar_audit_log($this->pdo, (int)($_SESSION['user_id'] ?? 0) ?: null, null, 'denied', null, 'Akses manajemen user ditolak');
            http_response_code(403);
            echo 'Forbidden';
            exit;
        }
    }

    public function index(): void
    {
        $this->requireManager();
        $error = $_SESSION['flash_error'] ?? '';
        $success = $_SESSION['flash_success'] ?? '';
        unset($_SESSION['flash_error'], $_SESSION['flash_success']);
        $role = (string)$_SESSION['role'];
        $csrf_token = csrf_token();
        $users = $this->pdo->query('SELECT id, username, full_name, role, is_active, last_login_at, created_at FROM users ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $folders = $this->folderModel->getAccessibleFolders((int)$_SESSION['user_id'], (string)$_SESSION['role']);
        $permissions = [];
        $stmt = $this->pdo->query('SELECT * FROM folder_permissions');
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $permissions[(int)$row['user_id']][(int)$row['folder_id']] = $row;
        }
        require __DIR__ . '/../Views/users.php';
    }

    public function create(): void
    {
        $this->requireManager();
        if (!verify_csrf()) {
            http_response_code(419);
            echo 'CSRF invalid';
            return;
        }
        $actorRole = (string)$_SESSION['role'];
        $username = trim((string)($_POST['username'] ?? ''));
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $role = (string)($_POST['role'] ?? 'tim');

        if ($username === '' || $fullName === '' || $password === '' || strlen($password) < 6) {
            $_SESSION['flash_error'] = 'Username, nama lengkap, dan password (min. 6 karakter) wajib diisi';
            header('Location: /users');
            exit;
        }
        if ($this->userModel->findByUsername($username) !== null) {
            $_SESSION['flash_error'] = 'Username sudah terdaftar';
            header('Location: /users');
            exit;
        }
        if (!$this->userModel->canManageRole($actorRole, $role)) {
            jembar_audit_log($this->pdo, (int)$_SESSION['user_id'], null, 'denied', null, 'Pembuatan role tidak diizinkan: ' . $role);
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $newId = $this->userModel->createUser($username, $fullName, $password, $role);
        if ($role === 'tim') {
            $fp = $_POST['folder_permissions'] ?? [];
            if (is_array($fp)) {
                foreach ($fp as $fid => $flags) {
                    $fid = (int)$fid;
                    $r = !empty($flags['can_read']) ? 1 : 0;
                    $w = !empty($flags['can_write']) ? 1 : 0;
                    $d = !empty($flags['can_delete']) ? 1 : 0;
                    if ($r || $w || $d) {
                        $stmt = $this->pdo->prepare('INSERT INTO folder_permissions (user_id, folder_id, can_read, can_write, can_delete) VALUES (:uid, :fid, :r, :w, :d)');
                        $stmt->execute([':uid' => $newId, ':fid' => $fid, ':r' => $r, ':w' => $w, ':d' => $d]);
                    }
                }
            }
        }
        header('Location: /users');
        exit;
    }

    public function updatePermissions(): void
    {
        $this->requireManager();
        if (!verify_csrf()) {
            http_response_code(419);
            echo 'CSRF invalid';
            return;
        }
        $actorRole = (string)$_SESSION['role'];
        $permsBatch = $_POST['permissions'] ?? null;
        if (is_array($permsBatch)) {
            foreach ($permsBatch as $uidKey => $entry) {
                $targetUserId = (int)($entry['user_id'] ?? $uidKey);
                $target = $this->userModel->findById($targetUserId);
                if (!$target) { continue; }
                if ($actorRole === 'admin' && (string)$target['role'] !== 'tim') {
                    jembar_audit_log($this->pdo, (int)$_SESSION['user_id'], null, 'denied', null, 'Update izin user non-tim ditolak');
                    http_response_code(403);
                    echo 'Forbidden';
                    return;
                }
                $fp = $entry['folder_permissions'] ?? [];
                if (is_array($fp)) {
                    foreach ($fp as $fid => $flags) {
                        $stmt = $this->pdo->prepare(
                            'INSERT INTO folder_permissions (user_id, folder_id, can_read, can_write, can_delete)
                             VALUES (:uid, :fid, :r, :w, :d)
                             ON DUPLICATE KEY UPDATE can_read=:r, can_write=:w, can_delete=:d'
                        );
                        $stmt->execute([
                            ':uid' => $targetUserId,
                            ':fid' => (int)$fid,
                            ':r' => !empty($flags['can_read']) ? 1 : 0,
                            ':w' => !empty($flags['can_write']) ? 1 : 0,
                            ':d' => !empty($flags['can_delete']) ? 1 : 0,
                        ]);
                    }
                }
            }
            header('Location: /users');
            exit;
        }
        $targetUserId = (int)($_POST['user_id'] ?? 0);
        $target = $this->userModel->findById($targetUserId);
        if (!$target) {
            http_response_code(404);
            echo 'User not found';
            return;
        }
        if ($actorRole === 'admin' && (string)$target['role'] !== 'tim') {
            jembar_audit_log($this->pdo, (int)$_SESSION['user_id'], null, 'denied', null, 'Update izin user non-tim ditolak');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $folderId = (int)($_POST['folder_id'] ?? 0);
        $canRead = (int)($_POST['can_read'] ?? 0);
        $canWrite = (int)($_POST['can_write'] ?? 0);
        $canDelete = (int)($_POST['can_delete'] ?? 0);
        $stmt = $this->pdo->prepare(
            'INSERT INTO folder_permissions (user_id, folder_id, can_read, can_write, can_delete)
             VALUES (:uid, :fid, :r, :w, :d)
             ON DUPLICATE KEY UPDATE can_read=:r, can_write=:w, can_delete=:d'
        );
        $stmt->execute([':uid'=>$targetUserId, ':fid'=>$folderId, ':r'=>$canRead, ':w'=>$canWrite, ':d'=>$canDelete]);
        header('Location: /users');
        exit;
    }

    public function updatePassword(): void
    {
        $this->requireManager();
        if (!verify_csrf()) {
            http_response_code(419);
            echo 'CSRF invalid';
            return;
        }
        $actorRole = (string)$_SESSION['role'];
        $actorId = (int)$_SESSION['user_id'];
        $targetId = (int)($_POST['user_id'] ?? 0);
        $newPassword = (string)($_POST['new_password'] ?? '');

        if ($newPassword === '' || strlen($newPassword) < 6) {
            $_SESSION['flash_error'] = 'Password baru minimal 6 karakter';
            header('Location: /users');
            exit;
        }

        $target = $this->userModel->findById($targetId);
        if (!$target) {
            $_SESSION['flash_error'] = 'User tidak ditemukan';
            header('Location: /users');
            exit;
        }

        if ($actorRole === 'admin') {
            if ((string)$target['role'] !== 'tim') {
                jembar_audit_log($this->pdo, $actorId, null, 'denied', null, 'Ubah password user non-tim ditolak');
                http_response_code(403);
                echo 'Forbidden';
                return;
            }
        } elseif ((string)$target['role'] === 'superadmin' && $targetId !== $actorId) {
            jembar_audit_log($this->pdo, $actorId, null, 'denied', null, 'Ubah password superadmin lain ditolak');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }

        if (!$this->userModel->updatePassword($targetId, $newPassword)) {
            $_SESSION['flash_error'] = 'Gagal mengubah password';
            header('Location: /users');
            exit;
        }
        $_SESSION['flash_success'] = 'Password berhasil diubah';
        header('Location: /users');
        exit;
    }

    public function update(): void
    {
        $this->requireManager();
        if (!verify_csrf()) {
            http_response_code(419);
            echo 'CSRF invalid';
            return;
        }
        $actorRole = (string)$_SESSION['role'];
        $actorId = (int)$_SESSION['user_id'];
        $targetId = (int)($_POST['user_id'] ?? 0);
        $fullName = trim((string)($_POST['full_name'] ?? ''));
        $newRole = (string)($_POST['role'] ?? 'tim');
        $isActive = (int)($_POST['is_active'] ?? 1) === 1 ? 1 : 0;

        if ($fullName === '') {
            $_SESSION['flash_error'] = 'Nama lengkap wajib diisi';
            header('Location: /users');
            exit;
        }

        $target = $this->userModel->findById($targetId);
        if (!$target) {
            $_SESSION['flash_error'] = 'User tidak ditemukan';
            header('Location: /users');
            exit;
        }

        $targetRole = (string)$target['role'];

        if ($actorRole === 'admin') {
            if ($targetRole !== 'tim' || $newRole !== 'tim') {
                jembar_audit_log($this->pdo, $actorId, null, 'denied', 'user:' . $target['username'], 'Admin tidak diizinkan mengedit role ' . $targetRole);
                http_response_code(403);
                echo 'Forbidden';
                return;
            }
        } elseif ($actorRole === 'superadmin') {
            if ($targetId === $actorId) {
                $newRole = 'superadmin';
                $isActive = 1;
            } elseif (!$this->userModel->canManageRole('superadmin', $targetRole) || !$this->userModel->canManageRole('superadmin', $newRole)) {
                jembar_audit_log($this->pdo, $actorId, null, 'denied', 'user:' . $target['username'], 'Edit superadmin lain ditolak');
                http_response_code(403);
                echo 'Forbidden';
                return;
            }
        }

        if (!$this->userModel->updateUser($targetId, $fullName, $newRole, $isActive)) {
            $_SESSION['flash_error'] = 'Gagal memperbarui akun';
            header('Location: /users');
            exit;
        }
        $_SESSION['flash_success'] = 'Data akun berhasil diperbarui';
        header('Location: /users');
        exit;
    }

    public function delete(): void
    {
        $this->requireManager();
        if (!verify_csrf()) {
            http_response_code(419);
            echo 'CSRF invalid';
            return;
        }
        $actorId = (int)$_SESSION['user_id'];
        if ((string)$_SESSION['role'] !== 'superadmin') {
            jembar_audit_log($this->pdo, $actorId, null, 'denied', null, 'Penghapusan akun hanya untuk superadmin');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $targetId = (int)($_POST['user_id'] ?? 0);
        if ($targetId === $actorId) {
            $_SESSION['flash_error'] = 'Tidak dapat menghapus akun sendiri';
            header('Location: /users');
            exit;
        }
        $target = $this->userModel->findById($targetId);
        if (!$target) {
            $_SESSION['flash_error'] = 'User tidak ditemukan';
            header('Location: /users');
            exit;
        }

        if ((string)$target['role'] === 'tim') {
            $stmt = $this->pdo->prepare(
                "SELECT f.id, f.slug, f.physical_name
                 FROM folders f
                 JOIN folder_permissions fp ON fp.folder_id = f.id
                 WHERE fp.user_id = :uid
                   AND f.is_active = 1
                   AND f.slug NOT IN ('bersama', 'arsip-2026', 'hapus')
                   AND NOT EXISTS (
                       SELECT 1 FROM folder_permissions fp2
                       JOIN users u2 ON u2.id = fp2.user_id
                       WHERE fp2.folder_id = f.id AND fp2.user_id <> :uid2 AND u2.is_active = 1
                   )"
            );
            $stmt->execute([':uid' => $targetId, ':uid2' => $targetId]);
            $ownedFolders = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($ownedFolders)) {
                $trashRoot = rtrim(STORAGE_ROOT, '/\\') . DIRECTORY_SEPARATOR . '_hapus';
                if (!is_dir($trashRoot)) {
                    mkdir($trashRoot, 0775, true);
                }
                $realTrash = realpath($trashRoot);
                foreach ($ownedFolders as $folder) {
                    $srcBase = jembar_resolve_folder_base((string)$folder['physical_name']);
                    if ($srcBase !== null && $realTrash !== false && !is_link($realTrash)) {
                        $destName = (string)$folder['physical_name'];
                        $destPath = $realTrash . DIRECTORY_SEPARATOR . $destName;
                        if (file_exists($destPath)) {
                            $destName .= '_' . date('Ymd_His');
                            $destPath = $realTrash . DIRECTORY_SEPARATOR . $destName;
                        }
                        if (@rename($srcBase, $destPath)) {
                            $upd = $this->pdo->prepare('UPDATE folders SET is_active = 0 WHERE id = :fid');
                            $upd->execute([':fid' => (int)$folder['id']]);
                            jembar_audit_log($this->pdo, $actorId, (int)$folder['id'], 'delete', '_hapus/' . $destName, 'Pindah folder tim ke folder hapus');
                        }
                    }
                }
            }
        }

        if (!$this->userModel->deleteById($targetId)) {
            $_SESSION['flash_error'] = 'Gagal menghapus akun';
            header('Location: /users');
            exit;
        }
        jembar_audit_log($this->pdo, $actorId, null, 'delete', 'user:' . $target['username'], 'Hapus akun user');
        $_SESSION['flash_success'] = 'Akun berhasil dihapus';
        header('Location: /users');
        exit;
    }
}
