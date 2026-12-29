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
