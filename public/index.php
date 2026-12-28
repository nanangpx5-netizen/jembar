<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/config/database.php';
require $root . '/config/storage.php';

foreach (['app/Models/UserModel.php','app/Models/FolderModel.php','app/Models/FileModel.php'] as $f) {
    require $root . '/' . $f;
}
foreach (['app/Controllers/AuthController.php','app/Controllers/UserController.php','app/Controllers/DriveController.php'] as $f) {
    require $root . '/' . $f;
}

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
    $stmt = $pdo->prepare(
        'INSERT INTO audit_logs (user_id, folder_id, action, target_path, ip_address, user_agent, detail)
         VALUES (:uid, :fid, :action, :tp, :ip, :ua, :detail)'
    );
    $stmt->execute([
        ':uid' => $userId,
        ':fid' => $folderId,
        ':action' => $action,
        ':tp' => $targetPath,
        ':ip' => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
        ':ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
        ':detail' => $detail,
    ]);
}

$pdo = jembar_db();
$userModel = new UserModel($pdo);
$folderModel = new FolderModel($pdo);
$fileModel = new FileModel($pdo);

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
    case 'mkdir':
        if ($method === 'POST') { $drive->mkdir(); } else { http_response_code(405); }
        break;
    case 'upload':
        if ($method === 'POST') { $drive->upload(); } else { http_response_code(405); }
        break;
    case 'download':
        if ($method === 'GET') { $drive->download(); } else { http_response_code(405); }
        break;
    case 'delete':
        if ($method === 'POST') { $drive->delete(); } else { http_response_code(405); }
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
    default:
        if (preg_match('#^folder/(\d+)$#', $route, $m) && $method === 'GET') {
            $_GET['folder_id'] = $m[1];
            $drive->dashboard();
            break;
        }
        http_response_code(404);
        echo '404 Not Found';
}
