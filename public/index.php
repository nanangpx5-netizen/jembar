<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Jakarta');

ini_set('display_errors', '0');
ini_set('log_errors', '1');
set_exception_handler(static function (Throwable $e): void {
    error_log('[JEMBAR] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo 'Terjadi kesalahan pada server. Silakan coba lagi atau hubungi administrator.';
});

$root = dirname(__DIR__);
require $root . '/config/database.php';
require $root . '/config/storage.php';

foreach (['app/Models/UserModel.php','app/Models/FolderModel.php','app/Models/FileModel.php'] as $f) {
    require $root . '/' . $f;
}
foreach (['app/Controllers/AuthController.php','app/Controllers/UserController.php','app/Controllers/DriveController.php','app/Controllers/BackupController.php','app/Controllers/WebDavController.php','app/Controllers/AboutController.php'] as $f) {
    require $root . '/' . $f;
}
require $root . '/app/Services/BackupService.php';
require $root . '/app/Services/DocumentPreviewService.php';

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
]);
session_start();

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): bool
{
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return is_string($token) && isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function e(mixed $val): string
{
    return htmlspecialchars((string)$val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function jembar_audit_log(PDO $pdo, ?int $userId, ?int $folderId, string $action, ?string $targetPath, ?string $detail): void
{
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs (user_id, folder_id, action, target_path, ip_address, user_agent, detail)
             VALUES (:uid, :fid, :action, :tp, :ip, :ua, :detail)'
        );
        $stmt->execute([
            ':uid' => $userId,
            ':fid' => $folderId,
            ':action' => $action,
            ':tp' => $targetPath !== null ? mb_substr($targetPath, 0, 500, 'UTF-8') : null,
            ':ip' => mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45, 'UTF-8'),
            ':ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
            ':detail' => $detail !== null ? mb_substr($detail, 0, 500, 'UTF-8') : null,
        ]);
    } catch (Throwable $e) {
        // Audit tidak boleh mematahkan operasi utama (mis. skema belum dimigrasi),
        // tetapi kegagalan wajib tercatat di log server.
        error_log('[JEMBAR] audit_log gagal (' . $action . '): ' . $e->getMessage());
    }
}

function jembar_destroy_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], (bool)$p['secure'], (bool)$p['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/**
 * Revalidasi sesi ke DB pada setiap request: akun nonaktif/terhapus ditolak,
 * role & flag paksa-ganti-password disinkronkan, idle timeout diterapkan.
 * Mengembalikan baris user aktif atau null (sesi sudah dihancurkan bila tidak valid).
 */
function jembar_current_user(PDO $pdo, UserModel $users): ?array
{
    $userId = (int)($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        return null;
    }
    $user = $users->findActiveById($userId);
    if ($user === null) {
        jembar_destroy_session();
        return null;
    }
    $idleLimit = (int)(getenv('JEMBAR_SESSION_IDLE_SECONDS') ?: 28800);
    $last = (int)($_SESSION['last_activity'] ?? 0);
    if ($last > 0 && (time() - $last) > $idleLimit) {
        jembar_destroy_session();
        return null;
    }
    $_SESSION['last_activity'] = time();
    $_SESSION['username'] = (string)$user['username'];
    $_SESSION['role'] = (string)$user['role'];
    $_SESSION['full_name'] = (string)$user['full_name'];
    $_SESSION['must_change_password'] = (int)($user['must_change_password'] ?? 0);
    return $user;
}

$pdo = jembar_db();
$userModel = new UserModel($pdo);
$folderModel = new FolderModel($pdo);
$fileModel = new FileModel($pdo, STORAGE_ROOT);

$route = $_GET['route'] ?? null;
if ($route === null) {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $route = trim($path, '/');
    if ($route === '') {
        $route = '';
    }
}
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$auth = new AuthController($pdo, $userModel);
$userCtrl = new UserController($pdo, $userModel, $folderModel);
$drive = new DriveController($pdo, $userModel, $folderModel, $fileModel);
$backupCtrl = new BackupController($pdo, new BackupService($pdo));
$webdavCtrl = new WebDavController($pdo, $userModel, $folderModel, $fileModel);
$aboutCtrl = new AboutController($pdo, $userModel);

switch ($route) {
    case '':
    case 'dashboard':
        if ($method === 'GET') { $drive->dashboard(); } else { http_response_code(405); }
        break;
    case 'login':
        if ($method === 'GET') { $auth->showLogin(); }
        elseif ($method === 'POST') { $auth->login(); }
        else { http_response_code(405); }
        break;
    case 'logout':
        if ($method === 'POST') { $auth->logout(); } else { http_response_code(405); }
        break;
    case 'account/password':
        if ($method === 'GET') { $auth->showChangePassword(); }
        elseif ($method === 'POST') { $auth->changePassword(); }
        else { http_response_code(405); }
        break;
    case 'search':
        if ($method === 'GET') { $drive->search(); } else { http_response_code(405); }
        break;
    case 'mkdir':
        if ($method === 'POST') { $drive->mkdir(); } else { http_response_code(405); }
        break;
    case 'upload':
        if ($method === 'POST') { $drive->upload(); } else { http_response_code(405); }
        break;
    case 'upload-folder':
        if ($method === 'POST') { $drive->uploadFolder(); } else { http_response_code(405); }
        break;
    case 'download':
        if ($method === 'GET') { $drive->download(); } else { http_response_code(405); }
        break;
    case 'delete':
        if ($method === 'POST') { $drive->delete(); } else { http_response_code(405); }
        break;
    case 'trash':
        if ($method === 'GET') { $drive->trash(); } else { http_response_code(405); }
        break;
    case 'restore':
        if ($method === 'POST') { $drive->restore(); } else { http_response_code(405); }
        break;
    case 'rename':
        if ($method === 'POST') { $drive->rename(); } else { http_response_code(405); }
        break;
    case 'users':
        if ($method === 'GET') { $userCtrl->index(); } else { http_response_code(405); }
        break;
    case 'users/create':
        if ($method === 'POST') { $userCtrl->create(); } else { http_response_code(405); }
        break;
    case 'users/permissions':
        if ($method === 'POST') { $userCtrl->updatePermissions(); } else { http_response_code(405); }
        break;
    case 'users/password':
        if ($method === 'POST') { $userCtrl->updatePassword(); } else { http_response_code(405); }
        break;
    case 'users/update':
        if ($method === 'POST') { $userCtrl->update(); } else { http_response_code(405); }
        break;
    case 'users/delete':
        if ($method === 'POST') { $userCtrl->delete(); } else { http_response_code(405); }
        break;
    case 'backup':
        if ($method === 'GET') { $backupCtrl->index(); }
        elseif ($method === 'POST') { $backupCtrl->create(); }
        else { http_response_code(405); }
        break;
    case 'backup/restore':
        if ($method === 'POST') { $backupCtrl->restore(); } else { http_response_code(405); }
        break;
    case 'backup/delete':
        if ($method === 'POST') { $backupCtrl->delete(); } else { http_response_code(405); }
        break;
    case 'preview':
        if ($method === 'GET') { $drive->preview(); } else { http_response_code(405); }
        break;
    case 'preview-data':
        if ($method === 'GET') { $drive->previewData(); } else { http_response_code(405); }
        break;
    case 'csv-read':
        if ($method === 'GET') { $drive->csvRead(); } else { http_response_code(405); }
        break;
    case 'csv-save':
        if ($method === 'POST') { $drive->csvSave(); } else { http_response_code(405); }
        break;
    case 'about':
        if ($method === 'GET') { $aboutCtrl->index(); } else { http_response_code(405); }
        break;
    case 'about/report':
        if ($method === 'POST') { $aboutCtrl->submitReport(); } else { http_response_code(405); }
        break;
    case 'about/report-status':
        if ($method === 'POST') { $aboutCtrl->updateStatus(); } else { http_response_code(405); }
        break;
    case 'webdav-url':
        if ($method === 'POST') { $webdavCtrl->issueUrl(); } else { http_response_code(405); }
        break;
    case 'share':
        if ($method === 'POST') { $drive->share(); } else { http_response_code(405); }
        break;
    default:
        if (preg_match('#^dav/([A-Za-z0-9_-]+\.[A-Za-z0-9_-]+)/(\d+)(?:/(.*))?$#', $route, $m)) {
            $webdavCtrl->handle($m[1], (int)$m[2], rawurldecode($m[3] ?? ''));
            break;
        }
        if (preg_match('#^backup/download/(.+)$#', $route, $m) && $method === 'GET') {
            $backupCtrl->download($m[1]);
            break;
        }
        if (preg_match('#^folder/(\d+)$#', $route, $m) && $method === 'GET') {
            $_GET['folder_id'] = $m[1];
            $drive->dashboard();
            break;
        }
        http_response_code(404);
        echo '404 Not Found';
}
