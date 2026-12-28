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

    public function updateLastLogin(int $id): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
        $stmt->execute([':id' => $id]);
    }

    public function canManageRole(string $actorRole, string $targetRole): bool
    {
        if ($actorRole === 'superadmin') {
            return in_array($targetRole, ['admin', 'tim'], true);
        }
        if ($actorRole === 'admin') {
            return $targetRole === 'tim';
        }
        return false;
    }

    public function createUser(string $username, string $fullName, string $passwordPlain, string $role = 'tim'): int
    {
        if (!in_array($role, ['superadmin', 'admin', 'tim'], true)) {
            throw new InvalidArgumentException('Role tidak valid');
        }
        $hash = password_hash($passwordPlain, PASSWORD_BCRYPT);
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (username, full_name, password_hash, role, is_active) VALUES (:u, :f, :p, :r, 1)'
        );
        $stmt->execute([':u' => $username, ':f' => $fullName, ':p' => $hash, ':r' => $role]);
        return (int)$this->pdo->lastInsertId();
    }

    public function updatePassword(int $id, string $passwordPlain): bool
    {
        $hash = password_hash($passwordPlain, PASSWORD_BCRYPT);
        $stmt = $this->pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
        return $stmt->execute([':hash' => $hash, ':id' => $id]);
    }

    public function updateUser(int $id, string $fullName, string $role, int $isActive): bool
    {
        if (!in_array($role, ['superadmin', 'admin', 'tim'], true)) {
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
