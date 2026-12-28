<?php
declare(strict_types=1);

class FileModel
{
    private string $storageRoot;

    public function __construct(private PDO $pdo, string $storageRoot = 'D:/Drive BPS Jember')
    {
        $this->storageRoot = rtrim(str_replace('\\', '/', $storageRoot), '/');
    }

    public function listDirectory(string $baseDir, string $relative = ''): array
    {
        $realBase = realpath($baseDir);
        if ($realBase === false || !is_dir($realBase) || is_link($realBase)) {
            return [];
        }
        $normBase = rtrim(str_replace('\\', '/', $realBase), '/') . '/';

        $target = $realBase;
        if ($relative !== '' && $relative !== '/') {
            $rel = str_replace('\\', '/', $relative);
            if (strpos($rel, "\0") !== false) {
                return [];
            }
            foreach (['php://', 'phar://', 'file://', 'http://', 'https://'] as $s) {
                if (stripos($rel, $s) !== false) {
                    return [];
                }
            }
            foreach (preg_split('#/#', $rel) ?: [] as $seg) {
                if ($seg === '..' || $seg === '.') {
                    return [];
                }
            }
            $candidate = $realBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
            $realTarget = realpath($candidate);
            if ($realTarget === false || is_link($realTarget)) {
                return [];
            }
            $normTarget = str_replace('\\', '/', $realTarget);
            if (strcasecmp($normTarget, rtrim($normBase, '/')) !== 0 && stripos($normTarget, $normBase) !== 0) {
                return [];
            }
            $target = $realTarget;
        }

        if (is_link($target)) {
            return [];
        }
        $items = [];
        $dh = opendir($target);
        if ($dh === false) {
            return [];
        }
        while (($name = readdir($dh)) !== false) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $full = $target . DIRECTORY_SEPARATOR . $name;
            if (is_link($full)) {
                continue;
            }
            $items[] = [
                'name' => $name,
                'type' => is_dir($full) ? 'dir' : 'file',
                'size' => is_file($full) ? filesize($full) : 0,
                'mtime' => filemtime($full) ?: 0,
            ];
        }
        closedir($dh);
        usort($items, static function (array $a, array $b): int {
            $typeOrder = ['dir' => 0, 'file' => 1];
            $typeCmp = ($typeOrder[$a['type']] ?? 2) <=> ($typeOrder[$b['type']] ?? 2);
            if ($typeCmp !== 0) {
                return $typeCmp;
            }
            return strcasecmp($a['name'], $b['name']);
        });
        return $items;
    }

    public function getFolderTree(string $baseDir, int $depth = 3): array
    {
        $realBase = realpath($baseDir);
        if ($realBase === false || !is_dir($realBase) || is_link($realBase)) {
            return [];
        }
        $normBase = rtrim(str_replace('\\', '/', $realBase), '/') . '/';

        $build = static function (string $dir, string $relative, int $level) use (&$build, $normBase, $depth): array {
            $items = [];
            $dh = opendir($dir);
            if ($dh === false) {
                return $items;
            }
            while (($name = readdir($dh)) !== false) {
                if ($name === '.' || $name === '..') {
                    continue;
                }
                $full = $dir . DIRECTORY_SEPARATOR . $name;
                if (is_link($full)) {
                    continue;
                }
                $real = realpath($full);
                if ($real === false || is_link($real)) {
                    continue;
                }
                $norm = str_replace('\\', '/', $real);
                if (strcasecmp($norm, rtrim($normBase, '/')) !== 0 && stripos($norm, $normBase) !== 0) {
                    continue;
                }
                $childLevel = $level + 1;
                if ($childLevel > $depth) {
                    continue;
                }
                $childRel = $relative === '' ? $name : $relative . '/' . $name;
                $isDir = is_dir($full);
                $children = ($isDir && $childLevel < $depth) ? $build($full, $childRel, $childLevel) : [];
                $items[] = [
                    'name' => $name,
                    'type' => $isDir ? 'dir' : 'file',
                    'path' => $childRel,
                    'children' => $children,
                ];
            }
            closedir($dh);
            usort($items, static function (array $a, array $b): int {
                if ($a['type'] !== $b['type']) {
                    return $a['type'] === 'dir' ? -1 : 1;
                }
                return strcasecmp($a['name'], $b['name']);
            });
            return $items;
        };

        return $build($realBase, '', 0);
    }

    public function sanitizeFileName(string $rawName): string
    {
        $name = basename($rawName);
        $name = preg_replace('/[^\x20-\x7E]/', '', $name) ?? '';
        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?? '';
        $name = ltrim($name, '.');
        if (strlen($name) > 150) {
            $name = substr($name, 0, 150);
        }
        if ($name === '' || $name === '.' || $name === '..') {
            return '';
        }
        return $name;
    }

    public function isAllowedExtension(string $filename): bool
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if ($ext === '' || in_array($ext, JEMBAR_UPLOAD_BLACKLIST ?? [], true)) {
            return false;
        }
        return in_array($ext, JEMBAR_UPLOAD_WHITELIST ?? [], true);
    }

    public function validateUpload(array $file, int $maxBytes = 26214400): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Upload error', 'safe_name' => '', 'mime' => ''];
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > $maxBytes) {
            return ['ok' => false, 'error' => 'Ukuran file tidak valid', 'safe_name' => '', 'mime' => ''];
        }
        $original = (string)($file['name'] ?? '');
        $safe = $this->sanitizeFileName($original);
        if ($safe === '') {
            return ['ok' => false, 'error' => 'Nama file tidak valid', 'safe_name' => '', 'mime' => ''];
        }
        $parts = explode('.', $safe);
        if (count($parts) > 2) {
            foreach (array_slice($parts, 0, -1) as $mid) {
                if (in_array(strtolower($mid), JEMBAR_UPLOAD_BLACKLIST ?? [], true)) {
                    return ['ok' => false, 'error' => 'Double extension berbahaya', 'safe_name' => '', 'mime' => ''];
                }
            }
        }
        if (!$this->isAllowedExtension($safe)) {
            return ['ok' => false, 'error' => 'Ekstensi tidak diizinkan', 'safe_name' => '', 'mime' => ''];
        }
        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'error' => 'File upload tidak valid', 'safe_name' => '', 'mime' => ''];
        }
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (string)finfo_file($finfo, $tmp) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        $allowedMimes = [
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ppt' => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'csv' => 'text/plain',
            'txt' => 'text/plain',
            'rtf' => 'application/rtf',
            'odt' => 'application/vnd.oasis.opendocument.text',
            'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
            'odp' => 'application/vnd.oasis.opendocument.presentation',
            'zip' => 'application/zip',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
        ];
        $ext = strtolower(pathinfo($safe, PATHINFO_EXTENSION));
        if (isset($allowedMimes[$ext]) && $mime !== '' && $mime !== $allowedMimes[$ext] && stripos($mime, 'octet-stream') === false) {
            return ['ok' => false, 'error' => 'MIME tidak sesuai', 'safe_name' => '', 'mime' => $mime];
        }
        return ['ok' => true, 'error' => '', 'safe_name' => $safe, 'mime' => $mime];
    }

    public function resolveExistingFile(string $baseDir, string $relative): ?string
    {
        if (strpos($relative, "\0") !== false) {
            return null;
        }
        $lower = strtolower($relative);
        foreach (['php://', 'phar://', 'file://', 'http://', 'https://'] as $scheme) {
            if (strpos($lower, $scheme) !== false) {
                return null;
            }
        }
        $rel = str_replace('\\', '/', $relative);
        $segments = preg_split('#/#', $rel) ?: [];
        foreach ($segments as $seg) {
            if ($seg === '..' || $seg === '.') {
                return null;
            }
        }
        $realBase = realpath($baseDir);
        if ($realBase === false || !is_dir($realBase) || is_link($realBase)) {
            return null;
        }
        $normBase = rtrim(str_replace('\\', '/', $realBase), '/') . '/';
        $candidate = $realBase . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $target = realpath($candidate);
        if ($target === false) {
            return null;
        }
        if (is_link($target)) {
            return null;
        }
        if (!is_file($target)) {
            return null;
        }
        $normTarget = str_replace('\\', '/', $target);
        if (strcasecmp($normTarget, rtrim($normBase, '/')) === 0) {
            return $target;
        }
        if (stripos($normTarget, $normBase) === 0) {
            return $target;
        }
        return null;
    }
}
