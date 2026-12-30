<?php
declare(strict_types=1);

class AuthController
{
    public const PASSWORD_MIN_LENGTH = 10;
    private const LOGIN_MAX_FAILED = 5;
    private const LOGIN_LOCK_MINUTES = 15;

    public function __construct(private PDO $pdo, private UserModel $userModel) {}

    public function showLogin(): void
    {
        $csrf_token = csrf_token();
        $error = $_SESSION['flash_error'] ?? '';
        unset($_SESSION['flash_error']);
        require __DIR__ . '/../Views/login.php';
    }

    private function failedLoginCount(string $usernameAttempt, string $ip): int
    {
        $detail = 'username:' . mb_substr($usernameAttempt, 0, 100, 'UTF-8');
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM audit_logs
             WHERE action = 'login_failed' AND ip_address = :ip AND detail = :detail
               AND created_at >= (NOW() - INTERVAL " . self::LOGIN_LOCK_MINUTES . " MINUTE)"
        );
        $stmt->execute([':ip' => $ip, ':detail' => $detail]);
        return (int)$stmt->fetchColumn();
    }

    public function login(): void
    {
        if (!verify_csrf()) {
            http_response_code(419);
            echo 'CSRF invalid';
            return;
        }
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        // Throttle: kunci sementara setelah terlalu banyak kegagalan dari IP yang sama.
        if ($username !== '' && $this->failedLoginCount($username, $ip) >= self::LOGIN_MAX_FAILED) {
            jembar_audit_log($this->pdo, null, null, 'denied', null, 'Login terkunci: username:' . mb_substr($username, 0, 100, 'UTF-8'));
            $_SESSION['flash_error'] = 'Terlalu banyak percobaan masuk. Coba lagi dalam 15 menit atau hubungi administrator.';
            header('Location: /login');
            exit;
        }

        $user = $this->userModel->findByUsername($username);
        $active = $user !== null && (int)$user['is_active'] === 1;
        // Verifikasi dummy untuk user tidak ada/nonaktif agar waktu respons tidak membocorkan keberadaan akun.
        $hash = $active ? (string)$user['password_hash'] : password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);
        $ok = password_verify($password, $hash);

        if ($active && $ok) {
            session_regenerate_id(true);
            unset($_SESSION['csrf_token']); // rotasi token CSRF setelah login
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['username'] = (string)$user['username'];
            $_SESSION['role'] = (string)$user['role'];
            $_SESSION['full_name'] = (string)$user['full_name'];
            $_SESSION['must_change_password'] = (int)($user['must_change_password'] ?? 0);
            $_SESSION['last_activity'] = time();
            $this->userModel->updateLastLogin((int)$user['id']);
            if (password_needs_rehash((string)$user['password_hash'], PASSWORD_BCRYPT)) {
                $this->userModel->updatePassword((int)$user['id'], $password);
            }
            jembar_audit_log($this->pdo, (int)$user['id'], null, 'login', null, 'Login berhasil');
            header('Location: ' . ((int)($user['must_change_password'] ?? 0) === 1 ? '/account/password' : '/dashboard'));
            exit;
        }
        jembar_audit_log($this->pdo, $user ? (int)$user['id'] : null, null, 'login_failed', null, 'username:' . mb_substr($username, 0, 100, 'UTF-8'));
        $_SESSION['flash_error'] = 'Username atau password salah';
        header('Location: /login');
        exit;
    }

    public function logout(): void
    {
        if (!verify_csrf()) {
            http_response_code(419);
            echo 'CSRF invalid';
            return;
        }
        $uid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
        jembar_audit_log($this->pdo, $uid, null, 'logout', null, 'Logout');
        jembar_destroy_session();
        header('Location: /login');
        exit;
    }

    private function requireActiveUser(): array
    {
        $user = jembar_current_user($this->pdo, $this->userModel);
        if ($user === null) {
            header('Location: /login');
            exit;
        }
        return $user;
    }

    public function showChangePassword(): void
    {
        $user = $this->requireActiveUser();
        $csrf_token = csrf_token();
        $error = $_SESSION['flash_error'] ?? '';
        $success = '';
        unset($_SESSION['flash_error']);
        $active = 'account';
        require __DIR__ . '/../Views/account_password.php';
    }

    public function changePassword(): void
    {
        $user = $this->requireActiveUser();
        if (!verify_csrf()) {
            http_response_code(419);
            echo 'CSRF invalid';
            return;
        }
        // Self-service hanya untuk akun sendiri: target selalu berasal dari
        // sesi. Parameter user_id yang menunjuk akun lain (mis. Ketua Tim
        // lain) ditolak eksplisit dan dicatat sebagai 'denied'.
        $actorId = (int)$user['id'];
        if (isset($_POST['user_id']) && !$this->userModel->canChangeOwnPassword($actorId, (int)$_POST['user_id'])) {
            jembar_audit_log($this->pdo, $actorId, null, 'denied', null, 'Percobaan mengubah password akun lain via /account/password ditolak');
            http_response_code(403);
            echo 'Forbidden';
            exit;
        }

        $old = (string)($_POST['old_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        if (!password_verify($old, (string)$user['password_hash'])) {
            $_SESSION['flash_error'] = 'Password saat ini tidak sesuai.';
            header('Location: /account/password');
            exit;
        }
        if (mb_strlen($new, 'UTF-8') < self::PASSWORD_MIN_LENGTH) {
            $_SESSION['flash_error'] = 'Password baru minimal ' . self::PASSWORD_MIN_LENGTH . ' karakter.';
            header('Location: /account/password');
            exit;
        }
        if ($new !== $confirm) {
            $_SESSION['flash_error'] = 'Konfirmasi password baru tidak sama.';
            header('Location: /account/password');
            exit;
        }
        if (password_verify($new, (string)$user['password_hash'])) {
            $_SESSION['flash_error'] = 'Password baru harus berbeda dari password saat ini.';
            header('Location: /account/password');
            exit;
        }
        if (!$this->userModel->updatePassword((int)$user['id'], $new, true)) {
            $_SESSION['flash_error'] = 'Gagal mengubah password.';
            header('Location: /account/password');
            exit;
        }
        $_SESSION['must_change_password'] = 0;
        jembar_audit_log($this->pdo, (int)$user['id'], null, 'password_change', null, 'Pengguna mengubah password sendiri');
        session_regenerate_id(true);
        unset($_SESSION['csrf_token']);
        $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Password berhasil diubah.'];
        header('Location: /dashboard');
        exit;
    }
}
