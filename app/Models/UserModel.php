<?php
declare(strict_types=1);

class UserModel
{
    public function __construct(private PDO $pdo) {}

    public function findByUsername(string $username): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE username = :u LIMIT 1');
        $stmt->execute([':u' => $username]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /** Akun aktif saja — dipakai untuk revalidasi sesi pada setiap request. */
    public function findActiveById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE id = :id AND is_active = 1 LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function hasMustChangeColumn(): bool
    {
        static $exists = null;
        if ($exists !== null) {
            return $exists;
        }
        $stmt = $this->pdo->query(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'must_change_password'"
        );
        $exists = (int)$stmt->fetchColumn() > 0;
        return $exists;
    }

    public function updateLastLogin(int $id): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
        $stmt->execute([':id' => $id]);
    }

    public function canManageRole(string $actorRole, string $targetRole): bool
    {
        if ($actorRole === 'superadmin') {
            return in_array($targetRole, ['admin', 'tim', 'viewer'], true);
        }
        if ($actorRole === 'admin') {
            return in_array($targetRole, ['tim', 'viewer'], true);
        }
        return false;
    }

    /**
     * Ganti password sendiri (self-service, POST /account/password):
     * akun hanya boleh diubah oleh pemiliknya sendiri. Berlaku untuk semua
     * role termasuk Ketua Tim (role 'tim') — tidak pernah untuk akun lain.
     */
    public function canChangeOwnPassword(int $actorId, int $targetId): bool
    {
        return $actorId > 0 && $actorId === $targetId;
    }

    /**
     * Reset password akun lain oleh manager (POST /users/password):
     * - superadmin: boleh untuk admin/tim/viewer dan dirinya sendiri, TIDAK untuk superadmin lain.
     * - admin: hanya untuk akun 'tim' dan 'viewer'.
     * - tim / viewer: tidak pernah — hanya bisa mengganti passwordnya sendiri
     *   via canChangeOwnPassword().
     */
    public function canResetPassword(int $actorId, string $actorRole, int $targetId, string $targetRole): bool
    {
        if ($actorId <= 0) {
            return false;
        }
        if ($actorRole === 'superadmin') {
            return !($targetRole === 'superadmin' && $targetId !== $actorId);
        }
        if ($actorRole === 'admin') {
            return in_array($targetRole, ['tim', 'viewer'], true);
        }
        return false;
    }

    public function createUser(string $username, string $fullName, string $passwordPlain, string $role = 'tim'): int
    {
        if (!in_array($role, ['superadmin', 'admin', 'tim', 'viewer'], true)) {
            throw new InvalidArgumentException('Role tidak valid');
        }
        $hash = password_hash($passwordPlain, PASSWORD_BCRYPT);
        if ($this->hasMustChangeColumn()) {
            $stmt = $this->pdo->prepare(
                'INSERT INTO users (username, full_name, password_hash, role, is_active, must_change_password) VALUES (:u, :f, :p, :r, 1, 0)'
            );
        } else {
            $stmt = $this->pdo->prepare(
                'INSERT INTO users (username, full_name, password_hash, role, is_active) VALUES (:u, :f, :p, :r, 1)'
            );
        }
        $stmt->execute([':u' => $username, ':f' => $fullName, ':p' => $hash, ':r' => $role]);
        return (int)$this->pdo->lastInsertId();
    }

    public function updatePassword(int $id, string $passwordPlain, bool $clearMustChange = false, bool $forceMustChange = false): bool
    {
        $hash = password_hash($passwordPlain, PASSWORD_BCRYPT);
        if ($this->hasMustChangeColumn() && $clearMustChange) {
            $stmt = $this->pdo->prepare('UPDATE users SET password_hash = :hash, must_change_password = 0 WHERE id = :id');
        } elseif ($this->hasMustChangeColumn() && $forceMustChange) {
            $stmt = $this->pdo->prepare('UPDATE users SET password_hash = :hash, must_change_password = 1 WHERE id = :id');
        } else {
            $stmt = $this->pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
        }
        return $stmt->execute([':hash' => $hash, ':id' => $id]);
    }

    public function updateUser(int $id, string $fullName, string $role, int $isActive): bool
    {
        if (!in_array($role, ['superadmin', 'admin', 'tim', 'viewer'], true)) {
            throw new InvalidArgumentException('Role tidak valid');
        }
        $stmt = $this->pdo->prepare(
            'UPDATE users SET full_name = :f, role = :r, is_active = :a WHERE id = :id'
        );
        return $stmt->execute([
            ':f' => $fullName,
            ':r' => $role,
            ':a' => $isActive ? 1 : 0,
            ':id' => $id,
        ]);
    }

    public function deleteById(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM users WHERE id = :id');
        return $stmt->execute([':id' => $id]);
    }
}
