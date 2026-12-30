<?php
declare(strict_types=1);

class FileModel
{
    /** Installer Windows (.msi/.exe): hanya superadmin/admin (mis. GlobalProtect), tanpa batas ukuran aplikasi. */
    public const INSTALLER_EXTENSIONS = ['msi', 'exe'];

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

    /**
     * Cari nama berkas/folder secara rekursif (case-insensitive, semua kata harus cocok).
     * Mengembalikan item dengan path relatif terhadap $baseDir.
     */
    public function search(string $baseDir, string $query, int $limit = 20, int $maxScan = 20000, int $maxDepth = 10, string $type = ''): array
    {
        $realBase = realpath($baseDir);
        $query = trim($query);
        if ($realBase === false || !is_dir($realBase) || is_link($realBase) || $query === '') {
            return [];
        }
        $terms = preg_split('/\s+/u', mb_strtolower($query, 'UTF-8')) ?: [];
        $terms = array_values(array_filter($terms, static fn($x) => $x !== ''));
        if ($terms === []) {
            return [];
        }
        $results = [];
        $scanned = 0;
        $typeExts = self::typeExtensions($type);
        $walk = function (string $dir, string $rel, int $depth) use (&$walk, &$results, &$scanned, $terms, $limit, $maxScan, $maxDepth, $type, $typeExts): void {
            if ($depth > $maxDepth || count($results) >= $limit * 3 || $scanned >= $maxScan) {
                return;
            }
            $entries = @scandir($dir);
            if ($entries === false) {
                return;
            }
            foreach ($entries as $name) {
                if ($name === '.' || $name === '..' || $name[0] === '.') {
                    continue;
                }
                if (++$scanned > $maxScan) {
                    return;
                }
                $full = $dir . DIRECTORY_SEPARATOR . $name;
                if (is_link($full)) {
                    continue;
                }
                $isDir = is_dir($full);
                $relPath = $rel === '' ? $name : $rel . '/' . $name;
                $lower = mb_strtolower($name, 'UTF-8');
                $ok = true;
                $score = 0;
                foreach ($terms as $t) {
                    $pos = mb_strpos($lower, $t, 0, 'UTF-8');
                    if ($pos === false) {
                        $ok = false;
                        break;
                    }
                    $score += ($pos === 0 ? 0 : 1);
                }
                if ($ok && $type === 'folder' && !$isDir) { $ok = false; }
                if ($ok && $typeExts !== null && ($isDir || !in_array(strtolower((string)pathinfo($name, PATHINFO_EXTENSION)), $typeExts, true))) { $ok = false; }
                if ($ok) {
                    $results[] = [
                        'name' => $name,
                        'path' => $relPath,
                        'parent' => $rel,
                        'type' => $isDir ? 'dir' : 'file',
                        'size' => $isDir ? null : (int)@filesize($full),
                        'mtime' => (int)@filemtime($full),
                        'score' => $score + ($isDir ? 1 : 0) + $depth * 0.1,
                    ];
                }
                if ($isDir) {
                    $walk($full, $relPath, $depth + 1);
                }
            }
        };
        $walk($realBase, '', 0);
        usort($results, static fn($a, $b) => [$a['score'], $a['name']] <=> [$b['score'], $b['name']]);
        return array_slice($results, 0, $limit);
    }
    public static function typeExtensions(string $type): ?array
    {
        return match ($type) {
            'pdf' => ['pdf'],
            'excel' => ['xls', 'xlsx', 'xlsm', 'csv'],
            'word' => ['doc', 'docx', 'odt', 'rtf'],
            'ppt' => ['ppt', 'pptx'],
            'gambar' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'],
            default => null,
        };
    }

    /**
     * Cari isi teks berkas PDF/TXT (butuh pdftotext untuk PDF). Teks di-cache di .jembar-index dalam storage root.
     */
    public function searchContent(string $baseDir, string $query, int $limit = 10, float $budgetSec = 6.0): array
    {
        $realBase = realpath($baseDir);
        $query = trim($query);
        if ($realBase === false || !is_dir($realBase) || mb_strlen($query, 'UTF-8') < 3) { return []; }
        // Cache teks dokumen disimpan DI LUAR repo aplikasi (di dalam storage root),
        // karena isinya sama sensitifnya dengan dokumen sumber.
        $cacheDir = getenv('JEMBAR_SEARCH_INDEX_DIR') ?: (rtrim($this->storageRoot, '/\\') . DIRECTORY_SEPARATOR . '.jembar-index');
        if (!is_dir($cacheDir)) { @mkdir($cacheDir, 0775, true); }
        $this->purgeStaleIndex($cacheDir);
        $pdftotext = $this->findPdftotext();
        $needle = mb_strtolower($query, 'UTF-8');
        $start = microtime(true);
        $results = [];
        $count = 0;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($realBase, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY);
        foreach ($it as $file) {
            if (++$count > 3000 || microtime(true) - $start > $budgetSec || count($results) >= $limit) { break; }
            if (!$file->isFile() || $file->isLink()) { continue; }
            $ext = strtolower($file->getExtension());
            if (!in_array($ext, ['pdf', 'txt', 'csv'], true) || $file->getSize() > 50 * 1048576) { continue; }
            $full = $file->getPathname();
            $key = sha1($full . '|' . $file->getMTime() . '|' . $file->getSize());
            $cache = $cacheDir . DIRECTORY_SEPARATOR . $key . '.txt';
            if (is_file($cache)) {
                $text = (string)@file_get_contents($cache);
            } else {
                if ($ext === 'pdf') {
                    if ($pdftotext === null) { continue; }
                    $text = (string)shell_exec('"' . $pdftotext . '" -enc UTF-8 -l 200 ' . escapeshellarg($full) . ' - 2>NUL');
                } else {
                    $text = (string)@file_get_contents($full, false, null, 0, 2097152);
                }
                $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
                @file_put_contents($cache, $text);
            }
            if ($text === '') { continue; }
            $pos = mb_stripos($text, $needle, 0, 'UTF-8');
            if ($pos === false) { continue; }
            $from = max(0, $pos - 50);
            $snippet = ($from > 0 ? '…' : '') . mb_substr($text, $from, mb_strlen($needle, 'UTF-8') + 110, 'UTF-8') . '…';
            $rel = ltrim(str_replace('\\', '/', substr($full, strlen($realBase))), '/');
            $parent = dirname($rel); if ($parent === '.') { $parent = ''; }
            $results[] = ['name' => basename($rel), 'path' => $rel, 'parent' => $parent, 'type' => 'file', 'size' => (int)$file->getSize(), 'mtime' => (int)$file->getMTime(), 'score' => 50, 'snippet' => $snippet, 'match' => 'isi'];
        }
        return $results;
    }

    /** Pembersihan cache indeks secara oportunistik (probabilitas 1/50 per panggilan). */
    private function purgeStaleIndex(string $cacheDir): void
    {
        if (random_int(1, 50) !== 1) {
            return;
        }
        $limit = time() - 30 * 86400;
        foreach (glob($cacheDir . DIRECTORY_SEPARATOR . '*.txt') ?: [] as $old) {
            if (is_file($old) && @filemtime($old) < $limit) {
                @unlink($old);
            }
        }
    }

    private function findPdftotext(): ?string
    {
        foreach (['C:/laragon/bin/git/mingw64/bin/pdftotext.exe', 'C:/Program Files/Git/mingw64/bin/pdftotext.exe', 'C:/poppler/Library/bin/pdftotext.exe'] as $p) {
            if (is_file($p)) { return $p; }
        }
        $w = trim((string)@shell_exec('where pdftotext 2>NUL'));
        $first = strtok($w, "\r\n");
        return ($first !== false && is_file($first)) ? $first : null;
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

    /**
     * Berbasis blacklist: semua jenis file diizinkan kecuali ekstensinya
     * terdaftar di JEMBAR_UPLOAD_BLACKLIST (kode server, skrip aktif,
     * konfigurasi server). File tanpa ekstensi juga diizinkan kecuali
     * nama berbahaya (mis. .htaccess). Installer .exe/.msi ditangani
     * khusus di validateUpload() (khusus admin).
     */
    public function isAllowedExtension(string $filename): bool
    {
        $baseName = strtolower(basename(str_replace('\\', '/', $filename)));
        if (in_array($baseName, ['htaccess', 'web.config', 'php.ini'], true)) {
            return false;
        }
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if ($ext !== '' && in_array($ext, JEMBAR_UPLOAD_BLACKLIST ?? [], true)) {
            return false;
        }
        return true;
    }

    public function validateUpload(array $file, int $maxBytes = 0, bool $allowInstaller = false): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Upload error', 'safe_name' => '', 'mime' => ''];
        }
        $original = (string)($file['name'] ?? '');
        $safe = $this->sanitizeFileName($original);
        if ($safe === '') {
            return ['ok' => false, 'error' => 'Nama file tidak valid', 'safe_name' => '', 'mime' => ''];
        }
        $ext = strtolower(pathinfo($safe, PATHINFO_EXTENSION));
        $isInstaller = in_array($ext, self::INSTALLER_EXTENSIONS, true);
        $size = (int)($file['size'] ?? 0);
        // $maxBytes=0 (default) berarti tanpa batas ukuran di lapisan aplikasi;
        // batas yang berlaku hanya dari konfigurasi server PHP (upload_max_filesize/post_max_size).
        // Nilai >0 tetap dihormati bila pemanggil menetapkannya secara eksplisit.
        if ($maxBytes > 0 && $size > $maxBytes) {
            return ['ok' => false, 'error' => 'Ukuran file melebihi batas maksimal ' . (int)round($maxBytes / 1048576) . ' MB', 'safe_name' => '', 'mime' => ''];
        }
        $parts = explode('.', $safe);
        if (count($parts) > 2) {
            foreach (array_slice($parts, 0, -1) as $mid) {
                if (in_array(strtolower($mid), JEMBAR_UPLOAD_BLACKLIST ?? [], true)) {
                    return ['ok' => false, 'error' => 'Double extension berbahaya', 'safe_name' => '', 'mime' => ''];
                }
            }
        }
        // Installer (.msi/.exe) di luar whitelist umum: hanya untuk superadmin/admin.
        if ($isInstaller) {
            if (!$allowInstaller) {
                return ['ok' => false, 'error' => 'Ekstensi tidak diizinkan', 'safe_name' => '', 'mime' => ''];
            }
        } elseif (!$this->isAllowedExtension($safe)) {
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
        // OOXML/ODF adalah container ZIP sehingga finfo dapat melaporkannya sebagai application/zip.
        $allowedMimes = [
            'pdf' => ['application/pdf'],
            'doc' => ['application/msword'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
            'xls' => ['application/vnd.ms-excel'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
            'ppt' => ['application/vnd.ms-powerpoint'],
            'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
            'csv' => ['text/plain', 'text/csv', 'application/csv'],
            'txt' => ['text/plain'],
            'rtf' => ['application/rtf', 'text/rtf', 'text/plain'],
            'odt' => ['application/vnd.oasis.opendocument.text', 'application/zip'],
            'ods' => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip'],
            'odp' => ['application/vnd.oasis.opendocument.presentation', 'application/zip'],
            'zip' => ['application/zip'],
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'msi' => ['application/x-msi', 'application/octet-stream'],
            'exe' => ['application/x-dosexec', 'application/x-msdownload', 'application/x-executable', 'application/octet-stream'],
        ];
        if (isset($allowedMimes[$ext]) && $mime !== '' && !in_array($mime, $allowedMimes[$ext], true)) {
            // application/octet-stream hanya ditoleransi untuk format Office lawas
            // (doc/xls/ppt) yang memang biner dan sering tidak terdeteksi finfo dengan tepat.
            $isLegacyOffice = in_array($ext, ['doc', 'xls', 'ppt'], true);
            if (!($isLegacyOffice && stripos($mime, 'octet-stream') !== false)) {
                return ['ok' => false, 'error' => 'MIME tidak sesuai', 'safe_name' => '', 'mime' => $mime];
            }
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
