<?php
declare(strict_types=1);

define('STORAGE_ROOT', getenv('JEMBAR_STORAGE_ROOT') ?: 'D:/Drive BPS Jember');

// Whitelist lama dipertahankan untuk kompatibilitas, tetapi tidak lagi
// dipakai sebagai pembatas upload: kini berbasis blacklist (semua jenis
// file diizinkan kecuali ekstensinya terdaftar di JEMBAR_UPLOAD_BLACKLIST).
define('JEMBAR_UPLOAD_WHITELIST', [
    'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt', 'rtf',
    'odt', 'ods', 'odp', 'zip', 'jpg', 'jpeg', 'png',
]);

define('JEMBAR_UPLOAD_BLACKLIST', [
    // Kode server (tidak pernah boleh diupload siapa pun)
    'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar',
    'jsp', 'jspx', 'asp', 'aspx', 'ashx', 'cfm', 'cgi', 'pl', 'py', 'pyc', 'rb', 'shtml',
    // Konten web aktif / skrip browser
    'html', 'htm', 'xhtml', 'hta', 'js', 'mjs', 'cjs', 'svg',
    // Skrip shell & otomasasi
    'bat', 'cmd', 'ps1', 'sh', 'bash', 'zsh', 'vbs', 'vbe', 'jse', 'wsf', 'wsh',
    // Executable & pintasan berisiko (exe/msi via jalur installer khusus admin di FileModel)
    'exe', 'scr', 'com', 'dll', 'jar', 'war', 'lnk', 'reg', 'inf', 'msc',
    // Konfigurasi server
    'ini', 'htaccess',
]);

function jembar_normalize_slash(string $path): string
{
    return str_replace('\\', '/', $path);
}

function jembar_resolve_folder_base(string $physicalName): ?string
{
    $base = rtrim(STORAGE_ROOT, '/\\') . DIRECTORY_SEPARATOR . $physicalName;
    $real = realpath($base);
    if ($real === false || !is_dir($real) || is_link($real)) {
        return null;
    }
    return $real;
}

function jembar_guard_path(string $baseDir, string $relativePath): ?string
{
    if (strpos($relativePath, "\0") !== false) {
        return null;
    }
    $lower = strtolower($relativePath);
    foreach (['php://', 'phar://', 'file://', 'http://', 'https://'] as $scheme) {
        if (strpos($lower, $scheme) !== false) {
            return null;
        }
    }
    $segments = preg_split('#[\\\\/]#', $relativePath);
    if ($segments === false) {
        return null;
    }
    foreach ($segments as $seg) {
        if ($seg === '..' || $seg === '.') {
            return null;
        }
    }

    $normBase = rtrim(str_replace('\\', '/', $baseDir), '/') . '/';
    $candidate = $baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    $realBase = realpath($baseDir);
    if ($realBase === false || is_link($baseDir)) {
        return null;
    }
    $realTarget = realpath($candidate);
    if ($realTarget === false) {
        $parent = dirname($candidate);
        $realParent = realpath($parent);
        if ($realParent === false || is_link($parent)) {
            return null;
        }
        $normParent = rtrim(str_replace('\\', '/', $realParent), '/') . '/';
        if (strcasecmp($normParent, $normBase) !== 0 && stripos($normParent, $normBase) !== 0) {
            return null;
        }
        if (is_link($candidate)) {
            return null;
        }
        return $candidate;
    }
    if (is_link($realTarget)) {
        return null;
    }
    $normTarget = str_replace('\\', '/', $realTarget);
    if (strcasecmp($normTarget, rtrim($normBase, '/')) === 0) {
        return $realTarget;
    }
    if (stripos($normTarget, $normBase) === 0) {
        return $realTarget;
    }
    return null;
}
