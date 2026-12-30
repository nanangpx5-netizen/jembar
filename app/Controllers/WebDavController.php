<?php
declare(strict_types=1);

class WebDavController
{
    private const TOKEN_TTL_SECONDS = 14400; // 4 jam
    private const MAX_PUT_BYTES = 26214400;   // 25 MB

    private const OFFICE_SCHEMES = [
        'doc'  => 'ms-word:ofe|u|',
        'docx' => 'ms-word:ofe|u|',
        'odt'  => 'ms-word:ofe|u|',
        'rtf'  => 'ms-word:ofe|u|',
        'xls'  => 'ms-excel:ofe|u|',
        'xlsx' => 'ms-excel:ofe|u|',
        'ods'  => 'ms-excel:ofe|u|',
        'csv'  => 'ms-excel:ofe|u|',
        'ppt'  => 'ms-powerpoint:ofe|u|',
        'pptx' => 'ms-powerpoint:ofe|u|',
        'odp'  => 'ms-powerpoint:ofe|u|',
    ];

    /** @var array<int,array> Cache pembatasan share per folder_id dalam satu request. */
    private array $shareCache = [];

    public function __construct(
        private PDO $pdo,
        private UserModel $userModel,
        private FolderModel $folderModel,
        private FileModel $fileModel
    ) {}

    private function shareAllows(array $folder, int $userId, string $role, string $action, string $path): bool
    {
        if ((string)($folder['slug'] ?? '') !== 'bersama') {
            return true;
        }
        $fid = (int)$folder['id'];
        if (!isset($this->shareCache[$fid])) {
            $this->shareCache[$fid] = $this->folderModel->getShareRestrictions($fid);
        }
        return $this->folderModel->canAccessSharedPath($this->shareCache[$fid], $userId, $role, $action, $path);
    }

    public static function isOfficeEditable(string $filename): bool
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return isset(self::OFFICE_SCHEMES[$ext]);
    }

    public static function getOfficeScheme(string $filename): ?string
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return self::OFFICE_SCHEMES[$ext] ?? null;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): string|false
    {
        $pad = strlen($data) % 4;
        if ($pad > 0) {
            $data .= str_repeat('=', 4 - $pad);
        }
        return base64_decode(strtr($data, '-_', '+/'), true);
    }

    private function signingSecret(string $userPasswordHash): string
    {
        $envSecret = getenv('JEMBAR_WEBDAV_SECRET');
        $base = (is_string($envSecret) && $envSecret !== '')
            ? $envSecret
            : hash('sha256', 'jembar-webdav|' . (getenv('JEMBAR_DB_PASS') ?: '') . '|' . __DIR__);
        return hash_hmac('sha256', substr($userPasswordHash, 0, 24), $base);
    }

    public function generateToken(int $userId, int $folderId, string $relativePath, string $userPasswordHash, int $ttl = self::TOKEN_TTL_SECONDS): string
    {
        $payload = json_encode([
            'uid' => $userId,
            'fid' => $folderId,
            'path' => str_replace('\\', '/', ltrim($relativePath, '/\\')),
            'exp' => time() + $ttl,
        ], JSON_UNESCAPED_SLASHES);

        $encoded = $this->base64UrlEncode((string)$payload);
        $sig = $this->base64UrlEncode(hash_hmac('sha256', $encoded, $this->signingSecret($userPasswordHash), true));
        return $encoded . '.' . $sig;
    }

    public function verifyToken(string $token): ?array
    {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }
        $rawJson = $this->base64UrlDecode($parts[0]);
        if ($rawJson === false) {
            return null;
        }
        $data = json_decode($rawJson, true);
        if (!is_array($data)) {
            return null;
        }
        $uid = (int)($data['uid'] ?? 0);
        $fid = (int)($data['fid'] ?? 0);
        $path = (string)($data['path'] ?? '');
        $exp = (int)($data['exp'] ?? 0);

        if ($uid <= 0 || $fid <= 0 || $path === '' || $exp < time()) {
            return null;
        }

        $stmt = $this->pdo->prepare('SELECT id, username, role, is_active, password_hash FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $uid]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user || (int)$user['is_active'] !== 1) {
            return null;
        }

        $expectedSig = $this->base64UrlEncode(hash_hmac('sha256', $parts[0], $this->signingSecret((string)$user['password_hash']), true));
        if (!hash_equals($expectedSig, $parts[1])) {
            return null;
        }

        return [
            'user' => $user,
            'folder_id' => $fid,
            'path' => $path,
            'exp' => $exp,
        ];
    }

    /**
     * Endpoint POST /webdav-url: menerbitkan URI handler ms-excel:/ms-word:/ms-powerpoint: untuk user login.
     */
    public function issueUrl(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $user = jembar_current_user($this->pdo, $this->userModel);
        if ($user === null) {
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'Sesi login tidak valid']);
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
        $relative = str_replace('\\', '/', ltrim((string)($_POST['path'] ?? ''), '/\\'));

        if (!$this->folderModel->checkPermission($userId, 'upload', $folderId, $role)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'Permintaan edit WebDAV tanpa izin tulis');
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Anda tidak memiliki izin tulis pada folder ini']);
            return;
        }

        $folder = $this->folderModel->findAccessibleFolderById($folderId, $userId, $role);
        if ($folder === null) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'Folder WebDAV tidak ditemukan');
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Folder tidak dapat diakses']);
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
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'Target WebDAV tidak ditemukan atau tidak aman');
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Berkas tidak ditemukan']);
            return;
        }
        $realBase = realpath($base);
        $canonRel = ($realBase !== false) ? FolderModel::relativePath($realBase, $target) : $relative;
        if (!$this->shareAllows($folder, $userId, $role, 'write', $canonRel)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $relative, 'Edit WebDAV dibatasi share Folder Bersama');
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Akses share ditolak']);
            return;
        }

        $schemePrefix = self::getOfficeScheme($target);
        if ($schemePrefix === null || !$this->fileModel->isAllowedExtension(basename($target))) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Format berkas tidak mendukung edit langsung di aplikasi Office']);
            return;
        }

        $stmt = $this->pdo->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $pwHash = (string)($stmt->fetchColumn() ?: '');

        $token = $this->generateToken($userId, $folderId, $relative, $pwHash);
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);
        $proto = $isHttps ? 'https' : 'http';
        $host = (string)($_SERVER['HTTP_HOST'] ?? 'jembar.test');

        $segments = array_map('rawurlencode', explode('/', $relative));
        $webdavUrl = $proto . '://' . $host . '/dav/' . $token . '/' . $folderId . '/' . implode('/', $segments);

        echo json_encode([
            'ok' => true,
            'uri' => $schemePrefix . $webdavUrl,
            'webdav_url' => $webdavUrl,
            'is_https' => $isHttps,
        ], JSON_UNESCAPED_SLASHES);
    }

    /**
     * Endpoint WebDAV /dav/{token}/{folder_id}/{relative_path}
     * Mendukung OPTIONS, PROPFIND, HEAD, GET, LOCK, UNLOCK, PUT.
     */
    public function handle(string $token, int $folderId, string $relativePath): void
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        header('DAV: 1, 2');
        header('MS-Author-Via: DAV');
        header('Allow: OPTIONS, GET, HEAD, PUT, PROPFIND, LOCK, UNLOCK');

        if ($method === 'OPTIONS') {
            http_response_code(200);
            header('Content-Length: 0');
            return;
        }

        $verified = $this->verifyToken($token);
        if ($verified === null || (int)$verified['folder_id'] !== $folderId) {
            http_response_code(401);
            echo 'Unauthorized';
            return;
        }

        $user = $verified['user'];
        $userId = (int)$user['id'];
        $role = (string)$user['role'];
        $tokenPath = str_replace('\\', '/', ltrim((string)$verified['path'], '/\\'));
        $reqPath = str_replace('\\', '/', ltrim($relativePath, '/\\'));

        // Izinkan PROPFIND hanya pada file target atau folder induknya
        $isExactFile = ($reqPath === $tokenPath);
        $isParentDir = ($method === 'PROPFIND' && ($reqPath === '' || str_starts_with($tokenPath, rtrim($reqPath, '/') . '/')));

        if (!$isExactFile && !$isParentDir) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $reqPath, 'WebDAV path tidak cocok dengan token');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }

        $permAction = in_array($method, ['PUT', 'LOCK', 'UNLOCK'], true) ? 'upload' : 'download';
        if (!$this->folderModel->checkPermission($userId, $permAction, $folderId, $role)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $reqPath, 'WebDAV ' . $method . ' tanpa izin');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }

        $folder = $this->folderModel->findAccessibleFolderById($folderId, $userId, $role);
        if ($folder === null) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $reqPath, 'WebDAV folder tidak ditemukan');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $shareAction = $permAction === 'upload' ? 'write' : 'read';
        $sharePath = $isExactFile ? $tokenPath : $reqPath;
        if (!$this->shareAllows($folder, $userId, $role, $shareAction, $sharePath)) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $reqPath, 'WebDAV ' . $method . ' dibatasi share Folder Bersama');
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

        if ($isParentDir) {
            $dirTarget = $reqPath === '' ? $base : jembar_guard_path($base, $reqPath);
            if ($dirTarget === null || !is_dir($dirTarget)) {
                http_response_code(404);
                echo 'Not Found';
                return;
            }
            $this->sendPropfindResponse($_SERVER['REQUEST_URI'] ?? '/', true, 0, filemtime($dirTarget) ?: time());
            return;
        }

        $target = $this->fileModel->resolveExistingFile($base, $tokenPath);
        if ($target === null) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $tokenPath, 'WebDAV file tidak ditemukan/tidak aman');
            http_response_code(404);
            echo 'Not Found';
            return;
        }

        if (!$this->fileModel->isAllowedExtension(basename($target))) {
            jembar_audit_log($this->pdo, $userId, $folderId, 'denied', $tokenPath, 'WebDAV ekstensi tidak diizinkan');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }

        switch ($method) {
            case 'PROPFIND':
                $this->sendPropfindResponse($_SERVER['REQUEST_URI'] ?? '/', false, (int)filesize($target), filemtime($target) ?: time());
                break;
            case 'HEAD':
                $this->sendFileHeaders($target);
                break;
            case 'GET':
                jembar_audit_log($this->pdo, $userId, $folderId, 'download', $tokenPath, 'WebDAV read');
                $this->sendFileHeaders($target);
                if (ob_get_level() > 0) {
                    ob_end_clean();
                }
                readfile($target);
                break;
            case 'LOCK':
                $lockToken = 'urn:uuid:' . $this->uuidV4();
                header('Content-Type: application/xml; charset=utf-8');
                header('Lock-Token: <' . $lockToken . '>');
                http_response_code(200);
                echo '<?xml version="1.0" encoding="utf-8"?>'
                    . '<D:prop xmlns:D="DAV:"><D:lockdiscovery><D:activelock>'
                    . '<D:locktype><D:write/></D:locktype>'
                    . '<D:lockscope><D:exclusive/></D:lockscope>'
                    . '<D:depth>0</D:depth>'
                    . '<D:timeout>Second-3600</D:timeout>'
                    . '<D:locktoken><D:href>' . htmlspecialchars($lockToken, ENT_XML1, 'UTF-8') . '</D:href></D:locktoken>'
                    . '</D:activelock></D:lockdiscovery></D:prop>';
                break;
            case 'UNLOCK':
                http_response_code(204);
                break;
            case 'PUT':
                $this->handlePut($target, $userId, $folderId, $tokenPath);
                break;
            default:
                http_response_code(405);
                echo 'Method Not Allowed';
        }
    }

    private function sendFileHeaders(string $target): void
    {
        $size = (int)filesize($target);
        $mtime = filemtime($target) ?: time();
        $etag = '"' . md5($target . '|' . $size . '|' . $mtime) . '"';
        header('Content-Type: application/octet-stream');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('Content-Length: ' . $size);
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
        header('ETag: ' . $etag);
    }

    private function sendPropfindResponse(string $requestUri, bool $isDir, int $size, int $mtime): void
    {
        $href = htmlspecialchars(strtok($requestUri, '?') ?: '/', ENT_XML1, 'UTF-8');
        $lastMod = gmdate('D, d M Y H:i:s', $mtime) . ' GMT';
        $resType = $isDir ? '<D:resourcetype><D:collection/></D:resourcetype>' : '<D:resourcetype/>';
        $lenTag = $isDir ? '' : '<D:getcontentlength>' . $size . '</D:getcontentlength>';

        http_response_code(207);
        header('Content-Type: application/xml; charset=utf-8');
        echo '<?xml version="1.0" encoding="utf-8"?>'
            . '<D:multistatus xmlns:D="DAV:"><D:response>'
            . '<D:href>' . $href . '</D:href>'
            . '<D:propstat><D:prop>'
            . $resType
            . $lenTag
            . '<D:getlastmodified>' . $lastMod . '</D:getlastmodified>'
            . '</D:prop><D:status>HTTP/1.1 200 OK</D:status></D:propstat>'
            . '</D:response></D:multistatus>';
    }

    private function handlePut(string $target, int $userId, int $folderId, string $tokenPath): void
    {
        if (is_link($target) || !is_file($target)) {
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $in = fopen('php://input', 'rb');
        if ($in === false) {
            http_response_code(500);
            echo 'Cannot read input stream';
            return;
        }

        $tmpFile = $target . '.jembar_tmp_' . bin2hex(random_bytes(6));
        $out = fopen($tmpFile, 'wb');
        if ($out === false) {
            fclose($in);
            http_response_code(500);
            echo 'Cannot open temp file';
            return;
        }

        $total = 0;
        $tooLarge = false;
        while (!feof($in)) {
            $chunk = fread($in, 65536);
            if ($chunk === false) {
                break;
            }
            $total += strlen($chunk);
            if ($total > self::MAX_PUT_BYTES) {
                $tooLarge = true;
                break;
            }
            fwrite($out, $chunk);
        }
        fclose($in);
        fclose($out);

        if ($tooLarge) {
            @unlink($tmpFile);
            http_response_code(413);
            echo 'Payload Too Large';
            return;
        }

        if (!@rename($tmpFile, $target)) {
            @unlink($tmpFile);
            http_response_code(500);
            echo 'Failed to save file';
            return;
        }

        jembar_audit_log($this->pdo, $userId, $folderId, 'upload', $tokenPath, 'WebDAV save (' . $total . ' bytes)');
        $mtime = filemtime($target) ?: time();
        header('ETag: "' . md5($target . '|' . $total . '|' . $mtime) . '"');
        http_response_code(200);
    }

    private function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
