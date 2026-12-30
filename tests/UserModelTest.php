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

    public function testCanChangeOwnPasswordOnlySelf(): void
    {
        // Semua role (termasuk Ketua Tim/role tim) boleh ganti password sendiri.
        $this->assertTrue($this->um->canChangeOwnPassword(10, 10));
        // Tidak boleh untuk akun lain, termasuk sesama Ketua Tim (role tim).
        $this->assertFalse($this->um->canChangeOwnPassword(10, 11));
        $this->assertFalse($this->um->canChangeOwnPassword(11, 10));
        $this->assertFalse($this->um->canChangeOwnPassword(0, 0));
    }

    public function testKetuaTimCannotResetOtherKetuaTimPassword(): void
    {
        // Ketua Tim (role tim) tidak pernah boleh me-reset password lewat
        // endpoint manager — baik untuk Ketua Tim lain maupun dirinya
        // sendiri (password sendiri hanya via /account/password).
        $this->assertFalse($this->um->canResetPassword(10, 'tim', 11, 'tim'));
        $this->assertFalse($this->um->canResetPassword(10, 'tim', 10, 'tim'));
        $this->assertFalse($this->um->canResetPassword(10, 'tim', 1, 'superadmin'));
    }

    public function testCanResetPasswordManagers(): void
    {
        // admin: hanya akun tim (Ketua Tim).
        $this->assertTrue($this->um->canResetPassword(2, 'admin', 10, 'tim'));
        $this->assertFalse($this->um->canResetPassword(2, 'admin', 3, 'admin'));
        $this->assertFalse($this->um->canResetPassword(2, 'admin', 2, 'admin'));
        $this->assertFalse($this->um->canResetPassword(2, 'admin', 1, 'superadmin'));
        // superadmin: admin/tim dan dirinya sendiri, bukan superadmin lain.
        $this->assertTrue($this->um->canResetPassword(1, 'superadmin', 10, 'tim'));
        $this->assertTrue($this->um->canResetPassword(1, 'superadmin', 2, 'admin'));
        $this->assertTrue($this->um->canResetPassword(1, 'superadmin', 1, 'superadmin'));
        $this->assertFalse($this->um->canResetPassword(1, 'superadmin', 99, 'superadmin'));
        $this->assertFalse($this->um->canResetPassword(0, '', 10, 'tim'));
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
