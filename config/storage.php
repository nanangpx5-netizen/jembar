<?php
declare(strict_types=1);

define('STORAGE_ROOT', getenv('JEMBAR_STORAGE_ROOT') ?: 'D:/Drive BPS Jember');

define('JEMBAR_UPLOAD_WHITELIST', [
    'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt', 'rtf',
    'odt', 'ods', 'odp', 'zip', 'jpg', 'jpeg', 'png',
]);

define('JEMBAR_UPLOAD_BLACKLIST', [
    'php', 'php3', 'php4', 'php5', 'phtml', 'phar', 'exe', 'bat', 'cmd',
    'ps1', 'sh', 'vbs', 'js', 'html', 'htm', 'svg', 'htaccess', 'ini',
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
