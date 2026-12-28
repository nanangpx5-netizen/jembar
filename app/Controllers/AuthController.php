<?php
declare(strict_types=1);

class AuthController
{
    public function __construct(private PDO $pdo, private UserModel $userModel) {}

    public function showLogin(): void
    {
        $csrf_token = csrf_token();
        $error = $_SESSION['flash_error'] ?? '';
        unset($_SESSION['flash_error']);
        require __DIR__ . '/../Views/login.php';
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
        $user = $this->userModel->findByUsername($username);
        if ($user && (int)$user['is_active'] === 1 && password_verify($password, (string)$user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['username'] = (string)$user['username'];
            $_SESSION['role'] = (string)$user['role'];
            $_SESSION['full_name'] = (string)$user['full_name'];
            $this->userModel->updateLastLogin((int)$user['id']);
            jembar_audit_log($this->pdo, (int)$user['id'], null, 'login', null, 'Login berhasil');
            header('Location: /dashboard');
            exit;
        }
        jembar_audit_log($this->pdo, $user ? (int)$user['id'] : null, null, 'login_failed', null, 'Login gagal');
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
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], (bool)$p['secure'], (bool)$p['httponly']);
        }
        session_destroy();
        header('Location: /login');
        exit;
    }
}
