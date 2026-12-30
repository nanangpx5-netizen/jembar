<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class FolderModelTest extends TestCase
{
    private PDO $pdo;
    private FolderModel $fm;

    protected function setUp(): void
    {
        if (PHP_SAPI !== 'cli') {
            $this->markTestSkipped('CLI only');
        }
        try {
            $this->pdo = jembar_db();
        } catch (Throwable $e) {
            $this->markTestSkipped('Database tidak tersedia: ' . $e->getMessage());
        }
        $this->fm = new FolderModel($this->pdo);
    }

    public function testSuperadminAksesSemuaFolder(): void
    {
        $id = $this->getUserId('superadmin');
        if ($id === null) {
            $this->markTestSkipped('superadmin tidak ada di database');
        }
        $folders = $this->fm->getAccessibleFolders($id, 'superadmin');
        $this->assertGreaterThan(0, count($folders));
    }

    public function testAdminAksesSemuaFolder(): void
    {
        $id = $this->getUserId('admin');
        if ($id === null) {
            $this->markTestSkipped('admin tidak ada di database');
        }
        $folders = $this->fm->getAccessibleFolders($id, 'admin');
        $this->assertGreaterThan(0, count($folders));
    }

    public function testCheckPermissionTim(): void
    {
        $tuId = $this->getUserId('tim_umum');
        $fUmum = $this->getFolderId('Umum');
        $fProd = $this->getFolderId('Statistik-Produksi');
        if ($tuId === null || $fUmum === null || $fProd === null) {
            $this->markTestSkipped('Data pengguna/folder tidak lengkap');
        }
        $this->assertTrue($this->fm->checkPermission($tuId, 'read', $fUmum, 'tim'));
        $this->assertFalse($this->fm->checkPermission($tuId, 'read', $fProd, 'tim'));
    }

    public function testFindAccessibleFolderByIdRejectsInaccessible(): void
    {
        $tuId = $this->getUserId('tim_umum');
        $fProd = $this->getFolderId('Statistik-Produksi');
        if ($tuId === null || $fProd === null) {
            $this->markTestSkipped('Data pengguna/folder tidak lengkap');
        }
        $this->assertNull($this->fm->findAccessibleFolderById($fProd, $tuId, 'tim'));
    }

    public function testShareLegacyAllowWithoutRestrictions(): void
    {
        // Tanpa baris share: mengikuti izin folder induk (legacy) untuk semua tim.
        $this->assertTrue($this->fm->canAccessSharedPath([], 101, 'tim', 'read', 'FolderRahasia'));
        $this->assertTrue($this->fm->canAccessSharedPath([], 102, 'tim', 'write', 'file.txt'));
        $this->assertTrue($this->fm->canAccessSharedPath([], 101, 'tim', 'read', ''));
    }

    public function testShareRestrictedFolderSubtree(): void
    {
        $restrictions = [
            'FolderRahasia' => [
                101 => ['can_read' => 1, 'can_write' => 1, 'can_delete' => 0],
            ],
        ];
        // Tim penerima (101) boleh baca/tulis di seluruh subtree, tidak boleh hapus.
        $this->assertTrue($this->fm->canAccessSharedPath($restrictions, 101, 'tim', 'read', 'FolderRahasia'));
        $this->assertTrue($this->fm->canAccessSharedPath($restrictions, 101, 'tim', 'write', 'FolderRahasia/sub/berkas.txt'));
        $this->assertFalse($this->fm->canAccessSharedPath($restrictions, 101, 'tim', 'delete', 'FolderRahasia/berkas.txt'));
        // Tim lain (102) tidak boleh apa pun di subtree tersebut.
        $this->assertFalse($this->fm->canAccessSharedPath($restrictions, 102, 'tim', 'read', 'FolderRahasia'));
        $this->assertFalse($this->fm->canAccessSharedPath($restrictions, 102, 'tim', 'read', 'FolderRahasia/sub/berkas.txt'));
        $this->assertFalse($this->fm->canAccessSharedPath($restrictions, 102, 'tim', 'write', 'FolderRahasia'));
        // Di luar subtree yang dibatasi tetap legacy.
        $this->assertTrue($this->fm->canAccessSharedPath($restrictions, 102, 'tim', 'read', 'FolderLain/berkas.txt'));
        $this->assertTrue($this->fm->canAccessSharedPath($restrictions, 102, 'tim', 'read', 'FolderRahasia2/berkas.txt'));
    }

    public function testShareFileLevelAndAncestorGoverns(): void
    {
        $restrictions = [
            'FolderRahasia' => [101 => ['can_read' => 1, 'can_write' => 0, 'can_delete' => 0]],
            'FolderRahasia/berkas-khusus.txt' => [102 => ['can_read' => 1, 'can_write' => 1, 'can_delete' => 0]],
            'file-terbatas.txt' => [102 => ['can_read' => 1, 'can_write' => 0, 'can_delete' => 0]],
        ];
        // Pembatasan folder induk berlaku untuk seluruh isi: share khusus pada
        // anak di dalamnya tidak membuka akses selama induk dibatasi.
        $this->assertFalse($this->fm->canAccessSharedPath($restrictions, 102, 'tim', 'read', 'FolderRahasia/berkas-khusus.txt'));
        $this->assertTrue($this->fm->canAccessSharedPath($restrictions, 101, 'tim', 'read', 'FolderRahasia/berkas-khusus.txt'));
        // Share pada file di root Bersama berlaku untuk file itu sendiri.
        $this->assertTrue($this->fm->canAccessSharedPath($restrictions, 102, 'tim', 'read', 'file-terbatas.txt'));
        $this->assertFalse($this->fm->canAccessSharedPath($restrictions, 101, 'tim', 'read', 'file-terbatas.txt'));
        $this->assertFalse($this->fm->canAccessSharedPath($restrictions, 102, 'tim', 'write', 'file-terbatas.txt'));
    }

    public function testShareManagersAlwaysAllowed(): void
    {
        $restrictions = [
            'FolderRahasia' => [101 => ['can_read' => 1, 'can_write' => 0, 'can_delete' => 0]],
        ];
        $this->assertTrue($this->fm->canAccessSharedPath($restrictions, 1, 'superadmin', 'delete', 'FolderRahasia/berkas.txt'));
        $this->assertTrue($this->fm->canAccessSharedPath($restrictions, 2, 'admin', 'read', 'FolderRahasia'));
    }

    private function getUserId(string $username): ?int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM users WHERE username = :u');
        $stmt->execute([':u' => $username]);
        $v = $stmt->fetchColumn();
        return $v === false ? null : (int)$v;
    }

    private function getFolderId(string $physicalName): ?int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM folders WHERE physical_name = :p');
        $stmt->execute([':p' => $physicalName]);
        $v = $stmt->fetchColumn();
        return $v === false ? null : (int)$v;
    }
}
