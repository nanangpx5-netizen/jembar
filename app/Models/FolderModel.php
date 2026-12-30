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
        if ($role === 'viewer') {
            $stmt = $this->pdo->query("SELECT * FROM folders WHERE is_active = 1 AND slug <> 'hapus' ORDER BY id");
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
        if ($role === 'viewer') {
            $stmt = $this->pdo->prepare("SELECT * FROM folders WHERE id = :id AND is_active = 1 AND slug <> 'hapus' LIMIT 1");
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
        if ($role === 'viewer') {
            return in_array($action, ['read', 'list', 'download'], true);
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

    /** Path relatif kanonis (separator /) dari target terhadap base; '' untuk base itu sendiri. */
    public static function relativePath(string $base, string $target): string
    {
        $normBase = rtrim(str_replace('\\', '/', $base), '/');
        $normTarget = str_replace('\\', '/', $target);
        if (strcasecmp($normTarget, $normBase) === 0) {
            return '';
        }
        if (stripos($normTarget, $normBase . '/') === 0) {
            return ltrim(substr($normTarget, strlen($normBase)), '/');
        }
        return $normTarget;
    }

    /**
     * Semua pembatasan share pada satu folder sebagai peta:
     * relative_path => [user_id => ['can_read'=>0|1,'can_write'=>0|1,'can_delete'=>0|1]].
     * Bila tabel belum dimigrasi, kembalikan [] (legacy: tanpa pembatasan) dan catat di log server.
     */
    public function getShareRestrictions(int $folderId): array
    {
        try {
            $stmt = $this->pdo->prepare('SELECT relative_path, user_id, can_read, can_write, can_delete FROM folder_shares WHERE folder_id = :fid');
            $stmt->execute([':fid' => $folderId]);
            $out = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $out[(string)$row['relative_path']][(int)$row['user_id']] = [
                    'can_read' => (int)$row['can_read'],
                    'can_write' => (int)$row['can_write'],
                    'can_delete' => (int)$row['can_delete'],
                ];
            }
            return $out;
        } catch (Throwable $e) {
            error_log('[JEMBAR] getShareRestrictions gagal: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Uji akses share untuk satu path (murni, tanpa DB):
     * - superadmin/admin selalu boleh; path root ('') selalu boleh.
     * - Pembatasan teratas (path terpendek yang merupakan item itu sendiri atau
     *   leluhurnya) yang berlaku untuk seluruh subtree-nya; bila tidak ada
     *   pembatasan pada path/leluhurnya, akses mengikuti izin folder induk (legacy).
     * - Bila ada pembatasan, hanya akun tim yang terdaftar pada path pembatas
     *   teratas dengan flag aksi yang sesuai yang boleh.
     */
    public function canAccessSharedPath(array $restrictions, int $userId, string $role, string $action, string $path): bool
    {
        if (in_array($role, ['superadmin', 'admin'], true)) {
            return true;
        }
        if ($role === 'viewer') {
            return in_array($action, ['read', 'list', 'download'], true);
        }
        $path = trim(str_replace('\\', '/', $path), '/');
        if ($path === '' || $restrictions === []) {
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
        $governing = null;
        foreach (array_keys($restrictions) as $r) {
            $r = (string)$r;
            if ($r === '' || ($path !== $r && !str_starts_with($path, $r . '/'))) {
                continue;
            }
            if ($governing === null || strlen($r) < strlen($governing)) {
                $governing = $r;
            }
        }
        if ($governing === null) {
            return true;
        }
        $flags = $restrictions[$governing][$userId] ?? null;
        return $flags !== null && (int)($flags[$col] ?? 0) === 1;
    }

    /** Ganti seluruh pembatasan pada satu path persis (transaksional). $sharesByUser: userId => flags. */
    public function replaceShares(int $folderId, string $relativePath, array $sharesByUser, ?int $grantedBy): void
    {
        $this->pdo->beginTransaction();
        try {
            $del = $this->pdo->prepare('DELETE FROM folder_shares WHERE folder_id = :fid AND relative_path = :p');
            $del->execute([':fid' => $folderId, ':p' => $relativePath]);
            $ins = $this->pdo->prepare(
                'INSERT INTO folder_shares (folder_id, relative_path, user_id, can_read, can_write, can_delete, granted_by)
                 VALUES (:fid, :p, :uid, :r, :w, :d, :gb)'
            );
            foreach ($sharesByUser as $uid => $flags) {
                $ins->execute([
                    ':fid' => $folderId,
                    ':p' => $relativePath,
                    ':uid' => (int)$uid,
                    ':r' => !empty($flags['can_read']) ? 1 : 0,
                    ':w' => !empty($flags['can_write']) ? 1 : 0,
                    ':d' => !empty($flags['can_delete']) ? 1 : 0,
                    ':gb' => $grantedBy,
                ]);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Hapus pembatasan pada satu path dan seluruh turunannya (dipakai setelah item dihapus). */
    public function deleteShareSubtree(int $folderId, string $relativePath): void
    {
        $relativePath = trim(str_replace('\\', '/', $relativePath), '/');
        if ($relativePath === '') {
            return;
        }
        try {
            $stmt = $this->pdo->prepare('SELECT id, relative_path FROM folder_shares WHERE folder_id = :fid');
            $stmt->execute([':fid' => $folderId]);
            $del = $this->pdo->prepare('DELETE FROM folder_shares WHERE id = :id');
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $p = (string)$row['relative_path'];
                if ($p === $relativePath || str_starts_with($p, $relativePath . '/')) {
                    $del->execute([':id' => (int)$row['id']]);
                }
            }
        } catch (Throwable $e) {
            error_log('[JEMBAR] deleteShareSubtree gagal: ' . $e->getMessage());
        }
    }

    /** Pindahkan awalan path seluruh baris share (dipakai setelah rename). */
    public function moveSharePath(int $folderId, string $oldPath, string $newPath): void
    {
        $oldPath = trim(str_replace('\\', '/', $oldPath), '/');
        $newPath = trim(str_replace('\\', '/', $newPath), '/');
        if ($oldPath === '' || $newPath === '' || $oldPath === $newPath) {
            return;
        }
        try {
            $stmt = $this->pdo->prepare('SELECT id, relative_path FROM folder_shares WHERE folder_id = :fid');
            $stmt->execute([':fid' => $folderId]);
            $upd = $this->pdo->prepare('UPDATE folder_shares SET relative_path = :p WHERE id = :id');
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $p = (string)$row['relative_path'];
                if ($p === $oldPath || str_starts_with($p, $oldPath . '/')) {
                    $upd->execute([':p' => $newPath . substr($p, strlen($oldPath)), ':id' => (int)$row['id']]);
                }
            }
        } catch (Throwable $e) {
            error_log('[JEMBAR] moveSharePath gagal: ' . $e->getMessage());
        }
    }
}
