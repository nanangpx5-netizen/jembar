<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}
$base = dirname(__DIR__);
require $base . '/config/database.php';
require $base . '/config/storage.php';
foreach (['app/Models/UserModel.php','app/Models/FolderModel.php','app/Models/FileModel.php'] as $f) {
    require $base . '/' . $f;
}

$pass = 0; $fail = 0;
function check(string $label, bool $cond): void {
    global $pass, $fail;
    if ($cond) { $pass++; echo "PASS: $label\n"; }
    else { $fail++; echo "FAIL: $label\n"; }
}

$pdo = jembar_db();

// a) Koneksi & data
try {
    $cntU = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE is_active = 1 AND username IN ("superadmin","admin","tim_umum","tim_produksi","tim_distribusi","tim_sosial","tim_pengolahan","tim_sektoral")')->fetchColumn();
    check('Koneksi PDO & 8 user aktif', $cntU === 8);
} catch (Throwable $e) { $fail++; echo "FAIL: Koneksi/8 user - " . $e->getMessage() . "\n"; }
try {
    $cntF = (int)$pdo->query('SELECT COUNT(*) FROM folders WHERE is_active = 1')->fetchColumn();
    check('9 folder aktif', $cntF === 9);
} catch (Throwable $e) { $fail++; echo "FAIL: 8 folder - " . $e->getMessage() . "\n"; }

// b) UserModel::canManageRole
$um = new UserModel($pdo);
check('superadmin->admin', $um->canManageRole('superadmin','admin') === true);
check('admin->tim', $um->canManageRole('admin','tim') === true);
check('admin->admin', $um->canManageRole('admin','admin') === false);
check('tim->tim', $um->canManageRole('tim','tim') === false);

// c) FolderModel
$fm = new FolderModel($pdo);
function uid(PDO $pdo, string $u): int { $s=$pdo->prepare('SELECT id FROM users WHERE username=:u'); $s->execute([':u'=>$u]); return (int)$s->fetchColumn(); }
$saId=uid($pdo,'superadmin'); $adId=uid($pdo,'admin'); $tuId=uid($pdo,'tim_umum');
check('superadmin akses semua folder', count($fm->getAccessibleFolders($saId,'superadmin')) === 9);
check('admin akses semua folder', count($fm->getAccessibleFolders($adId,'admin')) === 9);
$tuFolders = $fm->getAccessibleFolders($tuId,'tim');
$tuNames = array_column($tuFolders,'physical_name');
check('tim_umum hanya Umum & Bersama', count($tuFolders)===2 && in_array('Umum',$tuNames,true) && in_array('Bersama',$tuNames,true) && !in_array('Statistik-Produksi',$tuNames,true));
// checkPermission
$fUmum = (int)$pdo->query("SELECT id FROM folders WHERE physical_name='Umum'")->fetchColumn();
$fProd = (int)$pdo->query("SELECT id FROM folders WHERE physical_name='Statistik-Produksi'")->fetchColumn();
check('tim_umum read Umum', $fm->checkPermission($tuId,'read',$fUmum,'tim') === true);
check('tim_umum no Statistik-Produksi', $fm->checkPermission($tuId,'read',$fProd,'tim') === false);
check('admin checkPermission semua', $fm->checkPermission($adId,'read',$fProd,'admin') === true);

// d) PathGuard
$baseDir = jembar_resolve_folder_base('Umum');
check('jembar_resolve_folder_base Umum', $baseDir !== null);
check('guard reject ../', jembar_guard_path($baseDir ?? 'x', '../etc') === null);
check('guard reject null byte', jembar_guard_path($baseDir ?? 'x', "a\0b") === null);
check('guard reject php://filter', jembar_guard_path($baseDir ?? 'x', 'php://filter/read=convert.base64-encode/resource=x') === null);

// FileModel::resolveExistingFile
$fmodel = new FileModel($pdo);
check('resolveExistingFile reject ../', $fmodel->resolveExistingFile($baseDir ?? 'x', '../etc') === null);
check('resolveExistingFile reject null byte', $fmodel->resolveExistingFile($baseDir ?? 'x', "a\0b") === null);
check('resolveExistingFile reject php://filter', $fmodel->resolveExistingFile($baseDir ?? 'x', 'php://filter/read=convert.base64-encode/resource=x') === null);

// e) validateUpload / isAllowedExtension
check('isAllowedExtension reject .php', $fmodel->isAllowedExtension('evil.php') === false);
$r = $fmodel->validateUpload(['name'=>'evil.php.jpg','size'=>100,'error'=>UPLOAD_ERR_OK,'tmp_name'=>'/nonexistent'], 26214400);
check('validateUpload reject .php.jpg', ($r['ok'] ?? true) === false);

echo "\nSummary: PASS=$pass FAIL=$fail\n";
exit($fail === 0 ? 0 : 1);
