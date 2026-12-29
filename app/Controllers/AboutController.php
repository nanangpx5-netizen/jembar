<?php
declare(strict_types=1);

class AboutController
{
    private const ALLOWED_CATEGORIES = ['Bug / Error', 'Tampilan / UI', 'Hak Akses / RBAC', 'Saran Fitur'];
    private const ALLOWED_STATUSES = ['open', 'in_progress', 'resolved'];

    public function __construct(private PDO $pdo, private UserModel $userModel) {}

    private function requireLogin(): array
    {
        $user = jembar_current_user($this->pdo, $this->userModel);
        if ($user === null) {
            header('Location: /login');
            exit;
        }
        if ((int)($user['must_change_password'] ?? 0) === 1) {
            header('Location: /account/password');
            exit;
        }
        return $user;
    }

    private function ensureTable(): void
    {
        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS `bug_reports` (
              `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              `user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
              `category` VARCHAR(50) NOT NULL,
              `subject` VARCHAR(150) NOT NULL,
              `page_url` VARCHAR(255) NULL DEFAULT NULL,
              `description` TEXT NOT NULL,
              `status` ENUM('open', 'in_progress', 'resolved') NOT NULL DEFAULT 'open',
              `admin_note` VARCHAR(500) NULL DEFAULT NULL,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_bug_status_created` (`status`, `created_at`),
              KEY `idx_bug_user` (`user_id`),
              CONSTRAINT `fk_bug_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );
    }

    public function index(): void
    {
        $user = $this->requireLogin();
        $this->ensureTable();

        $userId = (int)$user['id'];
        $role = (string)$user['role'];
        $full_name = (string)$user['full_name'];
        $csrf_token = csrf_token();
        $isManager = in_array($role, ['superadmin', 'admin'], true);

        $flash = $_SESSION['flash_about'] ?? null;
        unset($_SESSION['flash_about']);

        if ($isManager) {
            $stmt = $this->pdo->query(
                'SELECT b.*, u.username, u.full_name AS reporter_name
                 FROM bug_reports b
                 LEFT JOIN users u ON u.id = b.user_id
                 ORDER BY b.created_at DESC, b.id DESC
                 LIMIT 50'
            );
            $reports = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT b.*, u.username, u.full_name AS reporter_name
                 FROM bug_reports b
                 LEFT JOIN users u ON u.id = b.user_id
                 WHERE b.user_id = :uid
                 ORDER BY b.created_at DESC, b.id DESC
                 LIMIT 30'
            );
            $stmt->execute([':uid' => $userId]);
            $reports = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        require __DIR__ . '/../Views/about.php';
    }

    public function submitReport(): void
    {
        $user = $this->requireLogin();
        if (!verify_csrf()) {
            http_response_code(419);
            echo 'CSRF invalid';
            return;
        }
        $this->ensureTable();

        $userId = (int)$user['id'];
        $category = trim((string)($_POST['category'] ?? 'Bug / Error'));
        if (!in_array($category, self::ALLOWED_CATEGORIES, true)) {
            $category = 'Bug / Error';
        }
        $subject = trim((string)($_POST['subject'] ?? ''));
        $pageUrl = trim((string)($_POST['page_url'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));

        if ($subject === '' || mb_strlen($subject, 'UTF-8') < 4 || $description === '' || mb_strlen($description, 'UTF-8') < 8) {
            $_SESSION['flash_about'] = ['type' => 'error', 'msg' => 'Judul (min. 4 karakter) dan deskripsi aduan (min. 8 karakter) wajib diisi.'];
            header('Location: /about');
            exit;
        }

        $subject = mb_substr($subject, 0, 150, 'UTF-8');
        $pageUrl = $pageUrl !== '' ? mb_substr($pageUrl, 0, 255, 'UTF-8') : null;
        $description = mb_substr($description, 0, 4000, 'UTF-8');

        $stmt = $this->pdo->prepare(
            'INSERT INTO bug_reports (user_id, category, subject, page_url, description, status)
             VALUES (:uid, :cat, :subj, :url, :descr, "open")'
        );
        $stmt->execute([
            ':uid' => $userId,
            ':cat' => $category,
            ':subj' => $subject,
            ':url' => $pageUrl,
            ':descr' => $description,
        ]);

        jembar_audit_log($this->pdo, $userId, null, 'list', 'bug_report:' . $this->pdo->lastInsertId(), 'Aduan baru: ' . $subject);
        $_SESSION['flash_about'] = ['type' => 'success', 'msg' => 'Laporan aduan berhasil dikirim. Terima kasih atas masukan Anda.'];
        header('Location: /about');
        exit;
    }

    public function updateStatus(): void
    {
        $user = $this->requireLogin();
        if (!verify_csrf()) {
            http_response_code(419);
            echo 'CSRF invalid';
            return;
        }
        $userId = (int)$user['id'];
        $role = (string)$user['role'];
        if (!in_array($role, ['superadmin', 'admin'], true)) {
            jembar_audit_log($this->pdo, $userId, null, 'denied', 'bug_report', 'Ubah status aduan tanpa izin');
            http_response_code(403);
            echo 'Forbidden';
            return;
        }
        $this->ensureTable();

        $reportId = (int)($_POST['report_id'] ?? 0);
        $status = trim((string)($_POST['status'] ?? 'open'));
        $adminNote = trim((string)($_POST['admin_note'] ?? ''));

        if ($reportId <= 0 || !in_array($status, self::ALLOWED_STATUSES, true)) {
            $_SESSION['flash_about'] = ['type' => 'error', 'msg' => 'Parameter status aduan tidak valid.'];
            header('Location: /about');
            exit;
        }

        $stmt = $this->pdo->prepare('UPDATE bug_reports SET status = :st, admin_note = :note WHERE id = :id');
        $stmt->execute([
            ':st' => $status,
            ':note' => $adminNote !== '' ? mb_substr($adminNote, 0, 500, 'UTF-8') : null,
            ':id' => $reportId,
        ]);

        $_SESSION['flash_about'] = ['type' => 'success', 'msg' => 'Status aduan #' . $reportId . ' diperbarui menjadi "' . $status . '".'];
        header('Location: /about');
        exit;
    }
}
