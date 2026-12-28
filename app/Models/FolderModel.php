<?php
declare(strict_types=1);

class FolderModel
{
    public function __construct(private PDO $pdo) {}

    public function getAccessibleFolders(int $userId, string $role): array
    {
        if (in_array($role, ['superadmin', 'admin'], true)) {
            $stmt = $this->pdo->query('SELECT * FROM folders WHERE is_active = 1 ORDER BY id');
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        $stmt = $this->pdo->prepare(
            'SELECT f.* FROM folders f JOIN folder_permissions fp ON fp.folder_id = f.id
             WHERE fp.user_id = :uid AND fp.can_read = 1 AND f.is_active = 1 ORDER BY f.id'
        );
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findAccessibleFolderById(int $folderId, int $userId, string $role): ?array
    {
        if (in_array($role, ['superadmin', 'admin'], true)) {
            $stmt = $this->pdo->prepare('SELECT * FROM folders WHERE id = :id AND is_active = 1 LIMIT 1');
            $stmt->execute([':id' => $folderId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row === false ? null : $row;
        }
        $stmt = $this->pdo->prepare(
            'SELECT f.* FROM folders f JOIN folder_permissions fp ON fp.folder_id = f.id
             WHERE f.id = :fid AND fp.user_id = :uid AND fp.can_read = 1 AND f.is_active = 1 LIMIT 1'
        );
        $stmt->execute([':fid' => $folderId, ':uid' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function checkPermission(int $userId, string $action, int $folderId, string $role): bool
    {
        if (in_array($role, ['superadmin', 'admin'], true)) {
            return true;
        }
        $col = match ($action) {
            'read', 'list', 'download' => 'can_read',
            'write', 'upload', 'mkdir', 'rename' => 'can_write',
            'delete' => 'can_delete',
            default => null,
        };
        if ($col === null) {
            return false;
        }
        $stmt = $this->pdo->prepare(
            "SELECT {$col} FROM folder_permissions WHERE user_id = :uid AND folder_id = :fid LIMIT 1"
        );
        $stmt->execute([':uid' => $userId, ':fid' => $folderId]);
        $val = $stmt->fetchColumn();
        return $val !== false && (int)$val === 1;
    }
}
