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
    $cntU = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE is_active = 1 AND username IN ("superadmin","admin","tim_umum","tim_produksi","tim_distribusi","tim_sosial","tim_pengolahan","tim_sektoral","tim_zi_sakip")')->fetchColumn();
    check('Koneksi PDO & 9 user aktif', $cntU === 9);
} catch (Throwable $e) { $fail++; echo "FAIL: Koneksi/9 user - " . $e->getMessage() . "\n"; }
try {
    $cntF = (int)$pdo->query('SELECT COUNT(*) FROM folders WHERE is_active = 1')->fetchColumn();
    check('10 folder aktif', $cntF === 10);
} catch (Throwable $e) { $fail++; echo "FAIL: 10 folder - " . $e->getMessage() . "\n"; }

// b) UserModel::canManageRole
$um = new UserModel($pdo);
check('superadmin->admin', $um->canManageRole('superadmin','admin') === true);
check('admin->tim', $um->canManageRole('admin','tim') === true);
check('admin->admin', $um->canManageRole('admin','admin') === false);
check('tim->tim', $um->canManageRole('tim','tim') === false);
// Password Ketua Tim (role tim): hanya sendiri, tidak bisa reset Ketua Tim lain
check('tim ganti password sendiri', $um->canChangeOwnPassword(10,10) === true);
check('tim tidak ganti password tim lain', $um->canChangeOwnPassword(10,11) === false);
check('tim tidak reset password ketua tim lain', $um->canResetPassword(10,'tim',11,'tim') === false);
check('admin reset password tim', $um->canResetPassword(2,'admin',10,'tim') === true);
check('admin tidak reset password admin', $um->canResetPassword(2,'admin',3,'admin') === false);
check('superadmin tidak reset superadmin lain', $um->canResetPassword(1,'superadmin',99,'superadmin') === false);

// c) FolderModel
$fm = new FolderModel($pdo);
function uid(PDO $pdo, string $u): int { $s=$pdo->prepare('SELECT id FROM users WHERE username=:u'); $s->execute([':u'=>$u]); return (int)$s->fetchColumn(); }
$saId=uid($pdo,'superadmin'); $adId=uid($pdo,'admin'); $tuId=uid($pdo,'tim_umum');
check('superadmin akses semua folder', count($fm->getAccessibleFolders($saId,'superadmin')) === 10);
check('admin akses semua folder', count($fm->getAccessibleFolders($adId,'admin')) === 10);
$tuFolders = $fm->getAccessibleFolders($tuId,'tim');
$tuNames = array_column($tuFolders,'physical_name');
check('tim_umum hanya Umum & Bersama', count($tuFolders)===2 && in_array('Umum',$tuNames,true) && in_array('Bersama',$tuNames,true) && !in_array('Statistik-Produksi',$tuNames,true));
// checkPermission
$fUmum = (int)$pdo->query("SELECT id FROM folders WHERE physical_name='Umum'")->fetchColumn();
$fProd = (int)$pdo->query("SELECT id FROM folders WHERE physical_name='Statistik-Produksi'")->fetchColumn();
check('tim_umum read Umum', $fm->checkPermission($tuId,'read',$fUmum,'tim') === true);
check('tim_umum no Statistik-Produksi', $fm->checkPermission($tuId,'read',$fProd,'tim') === false);
check('admin checkPermission semua', $fm->checkPermission($adId,'read',$fProd,'admin') === true);
// Share selektif Folder Bersama (FolderModel::canAccessSharedPath)
$shareRes = ['FolderRahasia' => [101 => ['can_read'=>1,'can_write'=>1,'can_delete'=>0]]];
check('share legacy tanpa pembatasan', $fm->canAccessSharedPath([],102,'tim','read','FolderRahasia') === true);
check('share tim penerima baca subtree', $fm->canAccessSharedPath($shareRes,101,'tim','read','FolderRahasia/sub/berkas.txt') === true);
check('share tim lain ditolak di subtree', $fm->canAccessSharedPath($shareRes,102,'tim','read','FolderRahasia') === false);
check('share tim penerima tanpa flag hapus', $fm->canAccessSharedPath($shareRes,101,'tim','delete','FolderRahasia/berkas.txt') === false);
check('share di luar subtree tetap legacy', $fm->canAccessSharedPath($shareRes,102,'tim','read','FolderLain') === true);
check('share superadmin selalu boleh', $fm->canAccessSharedPath($shareRes,1,'superadmin','delete','FolderRahasia/berkas.txt') === true);
$ziSakipId = uid($pdo,'tim_zi_sakip');
$ziSakipFolders = $fm->getAccessibleFolders($ziSakipId,'tim');
$ziSakipNames = array_column($ziSakipFolders,'physical_name');
check('tim_zi_sakip hanya ZI-SAKIP & Bersama', count($ziSakipFolders)===2 && in_array('ZI-SAKIP',$ziSakipNames,true) && in_array('Bersama',$ziSakipNames,true));
$fZiSakip = (int)$pdo->query("SELECT id FROM folders WHERE physical_name='ZI-SAKIP'")->fetchColumn();
check('tim_zi_sakip write folder sendiri', $fm->checkPermission($ziSakipId,'write',$fZiSakip,'tim') === true);

// Role viewer (read-only seluruh folder aktif kecuali hapus, dikelola superadmin & admin)
check('superadmin->viewer', $um->canManageRole('superadmin','viewer') === true);
check('admin->viewer', $um->canManageRole('admin','viewer') === true);
check('viewer->tim ditolak', $um->canManageRole('viewer','tim') === false);
check('admin reset password viewer', $um->canResetPassword(2,'admin',99,'viewer') === true);
check('viewer tidak reset password viewer lain', $um->canResetPassword(99,'viewer',100,'viewer') === false);
$viewerFolders = $fm->getAccessibleFolders(99,'viewer');
$viewerSlugs = array_column($viewerFolders,'slug');
check('viewer akses semua folder aktif kecuali hapus', count($viewerFolders)===9 && !in_array('hapus',$viewerSlugs,true) && in_array('bersama',$viewerSlugs,true));
check('viewer read Statistik-Produksi', $fm->checkPermission(99,'read',$fProd,'viewer') === true);
check('viewer no write Statistik-Produksi', $fm->checkPermission(99,'write',$fProd,'viewer') === false);
check('viewer no delete Statistik-Produksi', $fm->checkPermission(99,'delete',$fProd,'viewer') === false);
check('share viewer baca subtree', $fm->canAccessSharedPath($shareRes,99,'viewer','read','FolderRahasia/berkas.txt') === true);
check('share viewer ditolak tulis subtree', $fm->canAccessSharedPath($shareRes,99,'viewer','write','FolderRahasia/berkas.txt') === false);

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
