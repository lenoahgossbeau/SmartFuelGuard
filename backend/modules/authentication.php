<?php
// ============================================================
// SmartFuel Guard — modules/authentication.php
// Handles login, session management, access control
// ============================================================

require_once __DIR__ . '/../config.php';
require_once(__DIR__ . '/../../database/connection.php');
class Auth
{
    /**
     * Start session with secure settings.
     */
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_set_cookie_params([
                'lifetime' => SESSION_LIFETIME,
                'path'     => '/',
                'secure'   => isset($_SERVER['HTTPS']),
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
            session_start();
        }
    }

    /**
     * Attempt login. Returns true on success, false on failure.
     */
    public static function login(string $email, string $password): bool
    {
        $db   = Database::getInstance();
        $stmt = $db->prepare('SELECT user_id, fullname, email, password, role FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([trim($email)]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            self::startSession();
            session_regenerate_id(true);  // Prevent session fixation

            $_SESSION['user_id']  = $user['user_id'];
            $_SESSION['fullname'] = $user['fullname'];
            $_SESSION['email']    = $user['email'];
            $_SESSION['role']     = $user['role'];
            $_SESSION['login_at'] = time();

            return true;
        }

        return false;
    }

    /**
     * Destroy session and redirect to login.
     */
    public static function logout(): void
    {
        self::startSession();
        $_SESSION = [];
        session_destroy();
        header('Location: /login.php');
        exit;
    }

    /**
     * Check if the current visitor is authenticated.
     * Redirects to login.php if not.
     */
    public static function requireLogin(): void
    {
        self::startSession();

        $loggedIn    = isset($_SESSION['user_id']);
        $sessionAge  = time() - ($_SESSION['login_at'] ?? 0);
        $expired     = $sessionAge > SESSION_LIFETIME;

        if (!$loggedIn || $expired) {
            session_destroy();
            header('Location: /login.php?reason=session_expired');
            exit;
        }
    }

    /**
     * Check if the logged-in user has a given role.
     */
    public static function requireRole(string $role): void
    {
        self::requireLogin();
        if ($_SESSION['role'] !== $role) {
            http_response_code(403);
            die('<h1>403 Forbidden</h1><p>You do not have permission to access this page.</p>');
        }
    }

    /**
     * Return logged-in user info.
     */
    public static function user(): array
    {
        self::startSession();
        return [
            'user_id'  => $_SESSION['user_id']  ?? null,
            'fullname' => $_SESSION['fullname'] ?? 'Guest',
            'email'    => $_SESSION['email']    ?? '',
            'role'     => $_SESSION['role']     ?? '',
        ];
    }

    /**
     * Hash a password (use when creating/updating users).
     */
    public static function hashPassword(string $plaintext): string
    {
        return password_hash($plaintext, PASSWORD_BCRYPT, ['cost' => 12]);
    }
}
