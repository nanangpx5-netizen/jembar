<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class UserModelTest extends TestCase
{
    private PDO $pdo;
    private UserModel $um;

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
        $this->um = new UserModel($this->pdo);
    }

    public function testCanManageRoleSuperadmin(): void
    {
        $this->assertTrue($this->um->canManageRole('superadmin', 'admin'));
        $this->assertTrue($this->um->canManageRole('superadmin', 'tim'));
        $this->assertFalse($this->um->canManageRole('superadmin', 'superadmin'));
    }

    public function testCanManageRoleAdmin(): void
    {
        $this->assertTrue($this->um->canManageRole('admin', 'tim'));
        $this->assertFalse($this->um->canManageRole('admin', 'admin'));
        $this->assertFalse($this->um->canManageRole('admin', 'superadmin'));
    }

    public function testCanManageRoleTim(): void
    {
        $this->assertFalse($this->um->canManageRole('tim', 'tim'));
        $this->assertFalse($this->um->canManageRole('tim', 'admin'));
    }

    public function testFindByUsernameReturnsNullForUnknown(): void
    {
        $this->assertNull($this->um->findByUsername('tidak_ada_username_xyz'));
    }

    public function testFindByIdReturnsNullForUnknown(): void
    {
        $this->assertNull($this->um->findById(999999999));
    }
}
