<?php
declare(strict_types=1);

// Test bootstrap: muat konfigurasi, model, dan fungsi helper untuk pengujian.
$base = dirname(__DIR__, 1);
require_once $base . '/config/database.php';
require_once $base . '/config/storage.php';
require_once $base . '/app/Models/UserModel.php';
require_once $base . '/app/Models/FolderModel.php';
require_once $base . '/app/Models/FileModel.php';

// Fungsi helper yang didefinisikan di public/index.php (diperlukan oleh tes)
if (!function_exists('e')) {
    function e(mixed $val): string {
        return htmlspecialchars((string)$val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
if (!function_exists('csrf_token')) {
    function csrf_token(): string {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}
if (!function_exists('verify_csrf')) {
    function verify_csrf(): bool {
        $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        return is_string($token) && isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
}
if (!function_exists('jembar_guard_path')) {
    function jembar_guard_path(string $baseDir, string $relativePath): ?string {
        if (strpos($relativePath, "\0") !== false) { return null; }
        $lower = strtolower($relativePath);
        foreach (['php://', 'phar://', 'file://', 'http://', 'https://'] as $scheme) {
            if (strpos($lower, $scheme) !== false) { return null; }
        }
        $segments = preg_split('#[\\\\/]#', $relativePath);
        if ($segments === false) { return null; }
        foreach ($segments as $seg) {
            if ($seg === '..' || $seg === '.') { return null; }
        }
        $normBase = rtrim(str_replace('\\', '/', $baseDir), '/') . '/';
        $candidate = $baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $realBase = realpath($baseDir);
        if ($realBase === false || is_link($baseDir)) { return null; }
        $realTarget = realpath($candidate);
        if ($realTarget === false) {
            $parent = dirname($candidate);
            $realParent = realpath($parent);
            if ($realParent === false || is_link($parent)) { return null; }
            $normParent = rtrim(str_replace('\\', '/', $realParent), '/') . '/';
            if (strcasecmp($normParent, $normBase) !== 0 && stripos($normParent, $normBase) !== 0) { return null; }
            if (is_link($candidate)) { return null; }
            return $candidate;
        }
        if (is_link($realTarget)) { return null; }
        $normTarget = str_replace('\\', '/', $realTarget);
        if (strcasecmp($normTarget, rtrim($normBase, '/')) === 0) { return $realTarget; }
        if (stripos($normTarget, $normBase) === 0) { return $realTarget; }
        return null;
    }
}
if (!function_exists('jembar_resolve_folder_base')) {
    function jembar_resolve_folder_base(string $physicalName): ?string {
        $base = rtrim(STORAGE_ROOT, '/\\') . DIRECTORY_SEPARATOR . $physicalName;
        $real = realpath($base);
        if ($real === false || !is_dir($real) || is_link($real)) { return null; }
        return $real;
    }
}
if (!function_exists('jembar_db')) {
    function jembar_db(): PDO {
        static $pdo = null;
        if ($pdo instanceof PDO) { return $pdo; }
        $host = getenv('JEMBAR_DB_HOST') ?: '127.0.0.1';
        $port = getenv('JEMBAR_DB_PORT') ?: '3306';
        $name = getenv('JEMBAR_DB_NAME') ?: 'jembar_drive';
        $user = getenv('JEMBAR_DB_USER') ?: 'root';
        $pass = getenv('JEMBAR_DB_PASS') ?: '';
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci");
        return $pdo;
    }
}
if (!function_exists('jembar_audit_log')) {
    function jembar_audit_log(PDO $pdo, ?int $userId, ?int $folderId, string $action, ?string $targetPath, ?string $detail): void {}
}
if (!function_exists('jembar_current_user')) {
    function jembar_current_user(PDO $pdo, UserModel $users): ?array { return null; }
}
if (!function_exists('jembar_destroy_session')) {
    function jembar_destroy_session(): void {}
}
