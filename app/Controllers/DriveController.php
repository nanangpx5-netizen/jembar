<?php
declare(strict_types=1);

class DriveController
{
    public function __construct(private PDO $pdo, private UserModel $userModel, private FolderModel $folderModel, private FileModel $fileModel) {}

    private function requireLogin(): void
    {
        $user = jembar_current_user($this->pdo, $this->userModel);
        if ($user === null) {
            header('Location: /login');
            exit;
        }
        if ((int)($user['must_change_password'] ?? 0) === 1) {
            header('Location: /account/password');
            exit;
        }
    }

    /** Pindahkan berkas ke trash `STORAGE_ROOT/_hapus/<folder fisik>/...` agar dapat dipulihkan. */
    private function moveFileToTrash(string $physicalName, string $target, string $relative): bool
    {
        $trashRoot = rtrim(STORAGE_ROOT, '/\\') . DIRECTORY_SEPARATOR . '_hapus';
        if (!is_dir($trashRoot) && !@mkdir($trashRoot, 0775, true)) {
            return false;
        }
        $realTrash = realpath($trashRoot);
        $realStorage = realpath(STORAGE_ROOT);
        if ($realTrash === false || $realStorage === false || is_link($realTrash)) {
            return false;
        }
        $normTrash = str_replace('\\', '/', $realTrash);
        $normStorage = rtrim(str_replace('\\', '/', $realStorage), '/') . '/';
        if (stripos($normTrash . '/', $normStorage) !== 0) {
            return false;
        }
        $relForward = ltrim(str_replace('\\', '/', $relative), '/');
        $destDir = $realTrash . DIRECTORY_SEPARATOR . $physicalName;
        $parentRel = dirname($relForward);
        if ($parentRel !== '.' && $parentRel !== '') {
            $destDir .= DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $parentRel);
        }
        if (!is_dir($destDir) && !@mkdir($destDir, 0775, true)) {
            return false;
        }
        $baseName = basename($target);
        $dest = $destDir . DIRECTORY_SEPARATOR . $baseName;
        if (file_exists($dest)) {
            $stem = pathinfo($baseName, PATHINFO_FILENAME);
            $ext = pathinfo($baseName, PATHINFO_EXTENSION);
            $i = 1;
            do {
                $candidate = $stem . '_' . date('Ymd_His') . ($i > 1 ? '_' . $i : '') . ($ext !== '' ? '.' . $ext : '');
                $dest = $destDir . DIRECTORY_SEPARATOR . $candidate;
                $i++;
            } while (file_exists($dest));
        }
        return @rename($target, $dest);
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
        $success = '';
        $error = '';
        if (!empty($_SESSION['flash']) && is_array($_SESSION['flash'])) {
            if (($_SESSION['flash']['type'] ?? '') === 'error') {
                $error = (string)($_SESSION['flash']['msg'] ?? '');
            } else {
                $success = (string)($_SESSION['flash']['msg'] ?? '');
            }
            unset($_SESSION['flash']);
        }
        $recent_files = [];
        if ($folderId <= 0) {
            $recent_files = $this->recentDownloads($userId, $folders);
        }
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

    private function recentDownloads(int $userId, array $folders, int $limit = 6): array
    {
        $byId = [];
        foreach ($folders as $f) { $byId[(int)$f['id']] = $f; }
        if ($byId === []) { return []; }
        $stmt = $this->pdo->prepare(
            "SELECT folder_id, target_path, MAX(created_at) AS last_at FROM audit_logs
             WHERE user_id = :uid AND action = 'download' AND target_path IS NOT NULL AND target_path <> ''
             GROUP BY folder_id, target_path ORDER BY last_at DESC LIMIT 30"
        );
        $stmt->execute([':uid' => $userId]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $fid = (int)$r['folder_id'];
            if (!isset($byId[$fid])) { continue; }
            $base = jembar_resolve_folder_base((string)$byId[$fid]['physical_name']);
            if ($base === null || $this->fileModel->resolveExistingFile($base, (string)$r['target_path']) === null) { continue; }
            $p = str_replace('\\', '/', (string)$r['target_path']);
            $parent = dirname($p); if ($parent === '.' || $parent === '/') { $parent = ''; }
            $out[] = ['folder_id' => $fid, 'folder_name' => (string)($byId[$fid]['display_name'] ?? $byId[$fid]['physical_name']), 'name' => basename($p), 'parent' => $parent, 'last_at' => (string)$r['last_at']];
            if (count($out) >= $limit) { break; }
        }
        return $out;
    }
    public function search(): void
    {
        $currentUser = jembar_current_user($this->pdo, $this->userModel);
        if ($currentUser === null) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'unauthenticated']);
            return;
        }
        if ((int)($currentUser['must_change_password'] ?? 0) === 1) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'password_change_required']);
            return;
        }
        $userId = (int)$_SESSION['user_id'];
        $role = (string)$_SESSION['role'];
        $q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100, 'UTF-8');
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (mb_strlen($q, 'UTF-8') < 2) {
            echo json_encode(['results' => [], 'query' => $q]);
            return;
        }
        $onlyFolder = isset($_GET['folder_id']) ? (int)$_GET['folder_id'] : 0;
        $type = preg_replace('/[^a-z]/', '', strtolower((string)($_GET['type'] ?? '')));
        $folderList = $this->folderModel->getAccessibleFolders($userId, $role);
        $out = [];
        foreach ($folderList as $folder) {
            $fid = (int)($folder['id'] ?? 0);
            if ($fid <= 0 || ($onlyFolder > 0 && $fid !== $onlyFolder)) {
                continue;
            }
            $base = jembar_resolve_folder_base((string)$folder['physical_name']);
            if ($base === null) {
                continue;
            }
            $type = preg_replace('/[^a-z]/', '', strtolower((string)($_GET['type'] ?? '')));
            foreach ($this->fileModel->search($base, $q, 20, 20000, 10, $type) as $item) {
                $item['folder_id'] = $fid;
                $item['folder_name'] = (string)($folder['display_name'] ?? $folder['physical_name'] ?? '');
                $out[] = $item;
            }
        }
        usort($out, static fn($a, $b) => [$a['score'], $a['name']] <=> [$b['score'], $b['name']]);
        $out = array_slice($out, 0, 20);
        if (count($out) < 8 && mb_strlen($q, 'UTF-8') >= 3 && !in_array($type, ['folder', 'gambar', 'excel', 'word', 'ppt'], true)) {
            $seen = [];
            foreach ($out as $x) {
                $seen[$x['folder_id'] . ':' . $x['path']] = true;
            }
            foreach ($folderList as $folder) {
                $fid = (int)($folder['id'] ?? 0);
                if ($fid <= 0 || ($onlyFolder > 0 && $fid !== $onlyFolder)) {
                    continue;
                }
                $base = jembar_resolve_folder_base((string)$folder['physical_name']);
                if ($base === null) {
                    continue;
                }
                foreach ($this->fileModel->searchContent($base, $q, 6) as $item) {
                    $k = $fid . ':' . $item['path'];
                    if (isset($seen[$k])) {
                        continue;
                    }
                    if ($type === 'pdf' && strtolower((string)pathinfo($item['name'], PATHINFO_EXTENSION)) !== 'pdf') {
                        continue;
                    }
                    $seen[$k] = true;
                    $item['folder_id'] = $fid;
                    $item['folder_name'] = (string)($folder['display_name'] ?? $folder['physical_name'] ?? '');
                    $out[] = $item;
                }
            }
            $out = array_slice($out, 0, 20);
        }
        jembar_audit_log($this->pdo, $userId, $onlyFolder > 0 ? $onlyFolder : null, 'list', null, 'Cari: ' . mb_substr($q, 0, 80, 'UTF-8'));
        echo json_encode(['results' => $out, 'query' => $q], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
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
        $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
        if (!$this->folderModel->checkPermission($userId, 'upload', $folderId, $role)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', null, 'Upload tanpa izin');
            if ($isAjax) { http_response_code(403); echo json_encode(['ok' => false, 'error' => 'Forbidden']); return; }
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $folder = $this->folderModel->findAccessibleFolderById($folderId, $userId, $role);
        if ($folder === null) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', null, 'Folder tidak ditemukan');
            if ($isAjax) { http_response_code(403); echo json_encode(['ok' => false, 'error' => 'Folder tidak ditemukan']); return; }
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
            if ($isAjax) { http_response_code(403); echo json_encode(['ok' => false, 'error' => 'Path tidak valid']); return; }
            http_response_code(403);
            echo 'Forbidden';
            return;
        }

        $files = $this->normalizeFiles($_FILES['file'] ?? []);
        if ($files === []) {
            if ($isAjax) { http_response_code(400); echo json_encode(['ok' => false, 'error' => 'Tidak ada berkas yang diunggah']); return; }
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Tidak ada berkas yang dipilih.'];
            $redirect = '/folder/' . $folderId;
            if ($relative !== '' && $relative !== '.') { $redirect .= '?path=' . rawurlencode($relative); }
            header('Location: ' . $redirect);
            exit;
        }

        $uploaded = [];
        $errors = [];
        foreach ($files as $file) {
            $result = $this->fileModel->validateUpload($file, 26214400);
            if (!($result['ok'] ?? false)) {
                $errors[] = (string)($file['name'] ?? 'berkas') . ': ' . (string)($result['error'] ?? 'berkas tidak valid');
                continue;
            }
            $safe = (string)$result['safe_name'];
            $dest = rtrim($target, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $safe;
            $savedAs = $safe;
            if (file_exists($dest)) {
                $stem = pathinfo($safe, PATHINFO_FILENAME);
                $ext = pathinfo($safe, PATHINFO_EXTENSION);
                $i = 1;
                do {
                    $savedAs = $stem . ' (' . $i . ')' . ($ext !== '' ? '.' . $ext : '');
                    $dest = rtrim($target, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $savedAs;
                    $i++;
                } while (file_exists($dest));
            }
            if (!move_uploaded_file((string)($file['tmp_name'] ?? ''), $dest)) {
                $errors[] = (string)($file['name'] ?? 'berkas') . ': gagal menyimpan';
                continue;
            }
            $uploaded[] = ['original' => (string)($file['name'] ?? ''), 'saved_as' => $savedAs];
            jembar_audit_log($this->pdo, $userId, $folderId, 'upload', $savedAs, $savedAs !== $safe ? 'Upload file (nama sudah ada, disimpan sebagai ' . $savedAs . ')' : 'Upload file');
        }

        if ($isAjax) {
            $ok = count($errors) === 0;
            http_response_code($ok ? 200 : 207);
            echo json_encode([
                'ok' => $ok,
                'uploaded' => $uploaded,
                'errors' => $errors,
                'message' => $ok ? 'Semua berkas berhasil diunggah.' : (count($uploaded) > 0 ? 'Beberapa berkas berhasil diunggah, ada yang gagal.' : 'Semua berkas gagal diunggah.'),
            ]);
            return;
        }

        if (count($errors) > 0) {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Upload sebagian gagal: ' . implode('; ', $errors)];
        } elseif (count($uploaded) > 0) {
            $multi = count($uploaded) > 1 ? ' (' . count($uploaded) . ' berkas)' : '';
            $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Berkas berhasil diunggah' . $multi . '.'];
        }
        $redirect = '/folder/' . $folderId;
        if ($relative !== '' && $relative !== '.') {
            $redirect .= '?path=' . rawurlencode($relative);
        }
        header('Location: ' . $redirect);
        exit;
    }

    private function normalizeFiles(array $fileInput): array
    {
        if (empty($fileInput)) {
            return [];
        }
        $name = $fileInput['name'] ?? null;
        $tmp = $fileInput['tmp_name'] ?? null;
        $size = $fileInput['size'] ?? null;
        $error = $fileInput['error'] ?? null;
        if (is_array($name)) {
            $out = [];
            foreach ($name as $key => $n) {
                if ((int)($error[$key] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    continue;
                }
                $out[] = [
                    'name' => (string)$n,
                    'tmp_name' => (string)($tmp[$key] ?? ''),
                    'size' => (int)($size[$key] ?? 0),
                    'error' => (int)($error[$key] ?? UPLOAD_ERR_OK),
                ];
            }
            return $out;
        }
        if ((int)($error ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return [];
        }
        return [[
            'name' => (string)$name,
            'tmp_name' => (string)($tmp ?? ''),
            'size' => (int)($size ?? 0),
            'error' => (int)($error ?? UPLOAD_ERR_OK),
        ]];
    }

    public function uploadFolder(): void
    {
        $this->requireLogin();
        if (!verify_csrf()) {
            http_response_code(419);
            echo json_encode(['ok' => false, 'error' => 'CSRF invalid']);
            return;
        }
        $userId = (int)$_SESSION['user_id'];
        $role = (string)$_SESSION['role'];
        $folderId = (int)($_POST['folder_id'] ?? 0);
        $relative = (string)($_POST['path'] ?? $_POST['sub_path'] ?? '');

        if (!$this->folderModel->checkPermission($userId, 'upload', $folderId, $role)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', null, 'Upload folder tanpa izin');
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Forbidden']);
            return;
        }
        $folder = $this->folderModel->findAccessibleFolderById($folderId, $userId, $role);
        if ($folder === null) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Folder tidak ditemukan']);
            return;
        }
        $base = jembar_resolve_folder_base((string)$folder['physical_name']);
        if ($base === null) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Folder not found']);
            return;
        }
        $target = jembar_guard_path($base, $relative);
        if ($target === null) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', null, 'Upload folder path tidak valid');
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Path tidak valid']);
            return;
        }

        $rawFiles = $_FILES['file'] ?? null;
        if ($rawFiles === null || !is_array($rawFiles['name']) || count($rawFiles['name']) === 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Tidak ada berkas yang diunggah']);
            return;
        }

        $relativePaths = [];
        $rawPaths = $_POST['relative_paths'] ?? '[]';
        $decoded = json_decode($rawPaths, true);
        if (is_array($decoded)) {
            $relativePaths = $decoded;
        }

        $fileCount = count((array)$rawFiles['name']);
        $uploaded = [];
        $errors = [];
        $dirsCreated = [];

        for ($i = 0; $i < $fileCount; $i++) {
            $error = (int)($rawFiles['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($error !== UPLOAD_ERR_OK) {
                continue;
            }

            $file = [
                'name' => (string)($rawFiles['name'][$i] ?? ''),
                'tmp_name' => (string)($rawFiles['tmp_name'][$i] ?? ''),
                'size' => (int)($rawFiles['size'][$i] ?? 0),
                'error' => $error,
            ];

            $relPath = isset($relativePaths[$i]) ? (string)$relativePaths[$i] : $file['name'];
            $relPath = str_replace('\\', '/', $relPath);
            $relPath = preg_replace('#^\/+#', '', $relPath);

            $fileName = basename($relPath);
            $dirPortion = dirname($relPath);
            if ($dirPortion === '.' || $dirPortion === '') {
                $dirPortion = '';
            }

            $result = $this->fileModel->validateUpload($file, 26214400);
            if (!$result['ok']) {
                $errors[] = $fileName . ': ' . (string)($result['error'] ?? 'berkas tidak valid');
                continue;
            }

            $safeName = $this->fileModel->sanitizeFileName($fileName);
            if ($safeName === '') {
                $errors[] = $fileName . ': nama tidak valid';
                continue;
            }

            if ($dirPortion !== '') {
                $segments = preg_split('#/#', $dirPortion);
                $safe = true;
                foreach ($segments as $seg) {
                    if ($seg === '..' || $seg === '.' || $seg === '') {
                        $safe = false;
                        break;
                    }
                }
                if (!$safe) {
                    $errors[] = $fileName . ': path tidak valid';
                    continue;
                }
            }

            $targetBase = rtrim($target, DIRECTORY_SEPARATOR);
            $targetDir = $targetBase;
            if ($dirPortion !== '') {
                $targetDir = $targetBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $dirPortion);
                $cacheKey = $dirPortion;
                if (!isset($dirsCreated[$cacheKey])) {
                    if (!is_dir($targetDir) && !@mkdir($targetDir, 0775, true)) {
                        $errors[] = $fileName . ': gagal membuat direktori ' . $dirPortion;
                        continue;
                    }
                    $dirsCreated[$cacheKey] = true;
                }
            }

            $dest = $targetDir . DIRECTORY_SEPARATOR . $safeName;
            $savedAs = $safeName;
            if (file_exists($dest)) {
                $stem = pathinfo($safeName, PATHINFO_FILENAME);
                $ext = pathinfo($safeName, PATHINFO_EXTENSION);
                $n = 1;
                do {
                    $savedAs = $stem . ' (' . $n . ')' . ($ext !== '' ? '.' . $ext : '');
                    $dest = $targetDir . DIRECTORY_SEPARATOR . $savedAs;
                    $n++;
                } while (file_exists($dest));
            }

            if (!move_uploaded_file($file['tmp_name'], $dest)) {
                $errors[] = $fileName . ': gagal menyimpan';
                continue;
            }

            $fullRelPath = ($dirPortion !== '' ? $dirPortion . '/' : '') . $savedAs;
            $uploaded[] = ['original' => $file['name'], 'saved_as' => $fullRelPath];
            jembar_audit_log($this->pdo, $userId, $folderId, 'upload', $fullRelPath, 'Upload folder (rekursif): ' . $savedAs);
        }

        $ok = count($errors) === 0;
        http_response_code($ok ? 200 : 207);
        echo json_encode([
            'ok' => $ok,
            'uploaded' => $uploaded,
            'errors' => $errors,
            'message' => $ok ? 'Folder berhasil diunggah (' . count($uploaded) . ' berkas).' : (count($uploaded) > 0 ? 'Folder sebagian diunggah (' . count($uploaded) . ' berkas, ada yang gagal).' : 'Gagal mengunggah folder.'),
        ]);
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
        $asciiName = str_replace(['"', "\\", "\r", "\n"], '', $name);
        header('Content-Type: application/octet-stream');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('Content-Disposition: attachment; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Content-Length: ' . (int)filesize($target));
        jembar_audit_log($this->pdo, $userId, $folderId, 'download', $relative, 'Download file');
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        readfile($target);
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
        if (!$this->moveFileToTrash((string)$folder['physical_name'], $target, $relative)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'Gagal memindahkan berkas ke folder hapus');
            http_response_code(500);
            echo 'Gagal menghapus berkas';
            return;
        }
        jembar_audit_log($this->pdo, $userId, $folderId, 'delete', $relative, 'Hapus file ke _hapus');
        $back = $relative;
        if ($back !== '' && $back !== '.') {
            $back = dirname($back);
        }
        $redirect = '/folder/' . $folderId;
        if ($back !== '' && $back !== '.') {
            $redirect .= '?path=' . rawurlencode($back);
        }
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Berkas berhasil dipindahkan ke folder hapus.'];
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
        if (!is_dir($newPath) && !@mkdir($newPath, 0775, true)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $safe, 'Gagal membuat sub-folder');
            http_response_code(500);
            echo 'Gagal membuat folder';
            return;
        }
        jembar_audit_log($this->pdo, $userId, $folderId, 'mkdir', $safe, 'Buat sub-folder');
        $redirect = '/dashboard?folder_id=' . $folderId;
        if ($relative !== '' && $relative !== '.') {
            $redirect .= '&path=' . rawurlencode($relative);
        }
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Folder berhasil dibuat.'];
        header('Location: ' . $redirect);
        exit;
    }

    public function trash(): void
    {
        $this->requireLogin();
        $userId = (int)$_SESSION['user_id'];
        $role = (string)$_SESSION['role'];
        $csrf_token = csrf_token();
        $error = $_SESSION['flash_error'] ?? '';
        $success = '';
        if (!empty($_SESSION['flash']) && is_array($_SESSION['flash'])) {
            if (($_SESSION['flash']['type'] ?? '') === 'error') {
                $error = (string)($_SESSION['flash']['msg'] ?? '');
            } else {
                $success = (string)($_SESSION['flash']['msg'] ?? '');
            }
            unset($_SESSION['flash']);
        }
        $folders = $this->folderModel->getAccessibleFolders($userId, $role);
        $trashRoot = rtrim(STORAGE_ROOT, '/\\') . DIRECTORY_SEPARATOR . '_hapus';
        $trashed = [];
        if (is_dir($trashRoot)) {
            foreach ($folders as $folder) {
                $fid = (int)($folder['id'] ?? 0);
                $physical = (string)($folder['physical_name'] ?? '');
                $folderTrash = $trashRoot . DIRECTORY_SEPARATOR . $physical;
                if (!is_dir($folderTrash)) {
                    continue;
                }
                $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folderTrash, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY);
                foreach ($it as $file) {
                    if ($file->isLink() || !$file->isFile()) {
                        continue;
                    }
                    $full = $file->getPathname();
                    $rel = ltrim(str_replace('\\', '/', substr($full, strlen($folderTrash))), '/');
                    $parent = dirname($rel); if ($parent === '.') { $parent = ''; }
                    $trashed[] = [
                        'name' => basename($rel),
                        'path' => $rel,
                        'parent' => $parent,
                        'folder_id' => $fid,
                        'folder_name' => (string)($folder['display_name'] ?? $folder['physical_name'] ?? ''),
                        'physical_name' => $physical,
                        'size' => (int)$file->getSize(),
                        'mtime' => (int)$file->getMTime(),
                    ];
                }
            }
        }
        usort($trashed, static fn($a, $b) => strcmp($b['mtime'], $a['mtime']));
        $trashed = array_slice($trashed, 0, 200);
        require __DIR__ . '/../Views/trash.php';
    }

    public function restore(): void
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
        $physicalName = (string)($_POST['physical_name'] ?? '');
        $relPath = (string)($_POST['path'] ?? '');
        $fileName = (string)($_POST['file_name'] ?? '');
        if (!$this->folderModel->checkPermission($userId, 'write', $folderId, $role)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relPath, 'Restore tanpa izin');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $folder = $this->folderModel->findAccessibleFolderById($folderId, $userId, $role);
        if ($folder === null) {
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
        $trashRoot = rtrim(STORAGE_ROOT, '/\\') . DIRECTORY_SEPARATOR . '_hapus';
        $src = $trashRoot . DIRECTORY_SEPARATOR . $physicalName . ($relPath !== '' && $relPath !== '.' ? DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath) : '') . DIRECTORY_SEPARATOR . $fileName;
        if (!is_file($src) || is_link($src)) {
            http_response_code(404);
            echo 'Berkas di folder hapus tidak ditemukan';
            return;
        }
        $realTrash = realpath($trashRoot);
        $realSrc = realpath($src);
        if ($realTrash === false || $realSrc === false || is_link($realSrc)) {
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $normTrash = rtrim(str_replace('\\', '/', $realTrash), '/') . '/';
        $normSrc = str_replace('\\', '/', $realSrc);
        if (stripos($normSrc, $normTrash) !== 0) {
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $destDir = rtrim($base, '/\\');
        if ($relPath !== '' && $relPath !== '.') {
            $destDir .= DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
            if (!is_dir($destDir) && !@mkdir($destDir, 0775, true)) {
                http_response_code(500);
                echo 'Gagal membuat direktori tujuan';
                return;
            }
        }
        $dest = $destDir . DIRECTORY_SEPARATOR . $fileName;
        if (file_exists($dest)) {
            $stem = pathinfo($fileName, PATHINFO_FILENAME);
            $ext = pathinfo($fileName, PATHINFO_EXTENSION);
            $i = 1;
            do {
                $candidate = $stem . '_' . date('Ymd_His') . ($i > 1 ? '_' . $i : '') . ($ext !== '' ? '.' . $ext : '');
                $dest = $destDir . DIRECTORY_SEPARATOR . $candidate;
                $i++;
            } while (file_exists($dest));
        }
        if (!@rename($src, $dest)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relPath . '/' . $fileName, 'Gagal memulihkan berkas dari folder hapus');
            http_response_code(500);
            echo 'Gagal memulihkan berkas';
            return;
        }
        jembar_audit_log($this->pdo, $userId, $folderId, 'restore', ($relPath !== '' ? $relPath . '/' : '') . $fileName, 'Pulihkan berkas dari _hapus');
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Berkas berhasil dipulihkan: ' . e($fileName) . '.'];
        header('Location: /trash');
        exit;
    }

    public function rename(): void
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
        $oldName = (string)($_POST['old_name'] ?? '');
        $newName = (string)($_POST['new_name'] ?? '');
        $isDir = (int)($_POST['is_dir'] ?? 0) === 1;

        if ($oldName === '' || $newName === '' || $oldName === '.' || $oldName === '..' || $newName === '.' || $newName === '..') {
            http_response_code(400);
            echo 'Nama tidak valid';
            return;
        }
        if (!$this->folderModel->checkPermission($userId, 'write', $folderId, $role)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative . '/' . $oldName, 'Rename tanpa izin');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $folder = $this->folderModel->findAccessibleFolderById($folderId, $userId, $role);
        if ($folder === null) {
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
        $safeNew = $this->fileModel->sanitizeFileName($newName);
        if ($safeNew === '') {
            http_response_code(400);
            echo 'Nama baru tidak valid';
            return;
        }
        $target = jembar_guard_path($base, $relative);
        if ($target === null) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'Path tidak valid');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $src = rtrim($target, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $oldName;
        if (!is_file($src) && !is_dir($src)) {
            http_response_code(404);
            echo 'Berkas/folder tidak ditemukan';
            return;
        }
        if (is_link($src)) {
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $dest = rtrim($target, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $safeNew;
        if ($src === $dest) {
            http_response_code(304);
            echo 'Nama tidak berubah';
            return;
        }
        if (file_exists($dest)) {
            http_response_code(409);
            echo 'Nama sudah digunakan';
            return;
        }
        if (!@rename($src, $dest)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative . '/' . $oldName, 'Gagal rename');
            http_response_code(500);
            echo 'Gagal mengganti nama';
            return;
        }
        jembar_audit_log($this->pdo, $userId, $folderId, 'rename', ($relative !== '' ? $relative . '/' : '') . $oldName . ' -> ' . $safeNew, 'Rename ' . ($isDir ? 'folder' : 'berkas'));
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Nama berhasil diubah menjadi "' . e($safeNew) . '".'];
        $back = $relative !== '' && $relative !== '.' ? dirname($relative) : '';
        $redirect = '/folder/' . $folderId;
        if ($back !== '' && $back !== '.') {
            $redirect .= '?path=' . rawurlencode($back);
        }
        header('Location: ' . $redirect);
        exit;
    }

    public function csvRead(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $user = jembar_current_user($this->pdo, $this->userModel);
        if ($user === null) {
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'Sesi tidak valid']);
            return;
        }
        $userId = (int)$user['id'];
        $role = (string)$user['role'];
        $folderId = (int)($_GET['folder_id'] ?? 0);
        $relative = (string)($_GET['path'] ?? '');

        if (!$this->folderModel->checkPermission($userId, 'download', $folderId, $role)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'Baca CSV tanpa izin');
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Akses ditolak']);
            return;
        }
        $folder = $this->folderModel->findAccessibleFolderById($folderId, $userId, $role);
        if ($folder === null) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Folder tidak ditemukan']);
            return;
        }
        $base = jembar_resolve_folder_base((string)$folder['physical_name']);
        if ($base === null) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Direktori fisik tidak ditemukan']);
            return;
        }
        $target = $this->fileModel->resolveExistingFile($base, $relative);
        if ($target === null || strtolower(pathinfo($target, PATHINFO_EXTENSION)) !== 'csv') {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'Target bukan CSV atau tidak aman');
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Berkas CSV tidak ditemukan']);
            return;
        }
        if ((int)filesize($target) > 5242880) {
            http_response_code(413);
            echo json_encode(['ok' => false, 'error' => 'Ukuran CSV melebihi batas 5 MB untuk editor browser']);
            return;
        }

        $fp = fopen($target, 'rb');
        if ($fp === false) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Gagal membuka berkas CSV']);
            return;
        }
        $firstLine = fgets($fp);
        rewind($fp);
        $delimiter = ',';
        if (is_string($firstLine) && substr_count($firstLine, ';') > substr_count($firstLine, ',')) {
            $delimiter = ';';
        }
        $rows = [];
        while (($row = fgetcsv($fp, 0, $delimiter, '"', '\\')) !== false) {
            if (count($rows) === 0 && isset($row[0])) {
                $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$row[0]) ?? (string)$row[0];
            }
            $rows[] = $row;
            if (count($rows) >= 2000) {
                break;
            }
        }
        fclose($fp);
        if (empty($rows)) {
            $rows = [['']];
        }

        jembar_audit_log($this->pdo, $userId, $folderId, 'download', $relative, 'Buka editor CSV');
        echo json_encode([
            'ok' => true,
            'name' => basename($target),
            'delimiter' => $delimiter,
            'can_write' => $this->folderModel->checkPermission($userId, 'upload', $folderId, $role),
            'rows' => $rows,
        ]);
    }

    public function csvSave(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $user = jembar_current_user($this->pdo, $this->userModel);
        if ($user === null) {
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'Sesi tidak valid']);
            return;
        }
        if (!verify_csrf()) {
            http_response_code(419);
            echo json_encode(['ok' => false, 'error' => 'Token CSRF tidak valid']);
            return;
        }
        $userId = (int)$user['id'];
        $role = (string)$user['role'];
        $folderId = (int)($_POST['folder_id'] ?? 0);
        $relative = (string)($_POST['path'] ?? '');
        $delimiter = ($_POST['delimiter'] ?? ',') === ';' ? ';' : ',';
        $rawRows = (string)($_POST['rows'] ?? '');

        if (!$this->folderModel->checkPermission($userId, 'upload', $folderId, $role)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'Simpan CSV tanpa izin tulis');
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Anda tidak memiliki izin tulis pada folder ini']);
            return;
        }
        $folder = $this->folderModel->findAccessibleFolderById($folderId, $userId, $role);
        if ($folder === null) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Folder tidak ditemukan']);
            return;
        }
        $base = jembar_resolve_folder_base((string)$folder['physical_name']);
        if ($base === null) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Direktori fisik tidak ditemukan']);
            return;
        }
        $target = $this->fileModel->resolveExistingFile($base, $relative);
        if ($target === null || is_link($target) || strtolower(pathinfo($target, PATHINFO_EXTENSION)) !== 'csv') {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'Simpan CSV target tidak aman');
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Target CSV tidak valid']);
            return;
        }

        $rows = json_decode($rawRows, true);
        if (!is_array($rows) || empty($rows)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Data tabel CSV tidak valid']);
            return;
        }

        $tmp = $target . '.csv_tmp_' . bin2hex(random_bytes(6));
        $fp = fopen($tmp, 'wb');
        if ($fp === false) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Gagal menulis berkas sementara']);
            return;
        }
        foreach ($rows as $r) {
            if (!is_array($r)) {
                continue;
            }
            $cleanRow = array_map(static fn($v) => (string)$v, $r);
            fputcsv($fp, $cleanRow, $delimiter, '"', '\\');
        }
        fclose($fp);

        if (!@rename($tmp, $target)) {
            @unlink($tmp);
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Gagal menyimpan berkas CSV']);
            return;
        }

        jembar_audit_log($this->pdo, $userId, $folderId, 'upload', $relative, 'Simpan editor CSV (' . count($rows) . ' baris)');
        echo json_encode(['ok' => true, 'message' => 'CSV berhasil disimpan (' . count($rows) . ' baris).']);
    }

    public function preview(): void
    {
        $this->requireLogin();
        $userId = (int)$_SESSION['user_id'];
        $role = (string)$_SESSION['role'];
        $folderId = (int)($_GET['folder_id'] ?? 0);
        $relative = (string)($_GET['path'] ?? '');
        if (!$this->folderModel->checkPermission($userId, 'download', $folderId, $role)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'Preview tanpa izin');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $folder = $this->folderModel->findAccessibleFolderById($folderId, $userId, $role);
        if ($folder === null) {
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
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'Preview file tidak ditemukan/tidak aman');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $ext = strtolower(pathinfo($target, PATHINFO_EXTENSION));
        $svc = new DocumentPreviewService();
        if (!$svc->streamInline($target, $ext)) {
            http_response_code(415);
            echo 'Format tidak mendukung inline stream';
            return;
        }
        jembar_audit_log($this->pdo, $userId, $folderId, 'download', $relative, 'Preview inline');
        exit;
    }

    public function previewData(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $user = jembar_current_user($this->pdo, $this->userModel);
        if ($user === null) {
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'Sesi tidak valid']);
            return;
        }
        $userId = (int)$user['id'];
        $role = (string)$user['role'];
        $folderId = (int)($_GET['folder_id'] ?? 0);
        $relative = (string)($_GET['path'] ?? '');
        if (!$this->folderModel->checkPermission($userId, 'download', $folderId, $role)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'Preview data tanpa izin');
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Akses ditolak']);
            return;
        }
        $folder = $this->folderModel->findAccessibleFolderById($folderId, $userId, $role);
        if ($folder === null) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Folder tidak ditemukan']);
            return;
        }
        $base = jembar_resolve_folder_base((string)$folder['physical_name']);
        if ($base === null) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Direktori fisik tidak ditemukan']);
            return;
        }
        $target = $this->fileModel->resolveExistingFile($base, $relative);
        if ($target === null) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'Preview data file tidak ditemukan/tidak aman');
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Berkas tidak ditemukan']);
            return;
        }
        $svc = new DocumentPreviewService();
        $data = $svc->extractPreviewData($target);
        if (($data['ok'] ?? false) === true) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'download', $relative, 'Preview dokumen');
        }
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }
}