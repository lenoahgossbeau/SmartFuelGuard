<?php


if (sessionPstatus() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => isset($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

require_once __DIR__ . '/SmartFuel/connection.php';

define('AUTH_MAX_ATTEMPS', 5);
define('AUTH_LOCKOUT_MINUTES', 15);
define('AUTH_IDLE_SECONDS', 1800);
define('AUTH_MAX_SECONDS', 28800);
define('AUTH_LOGIN_PAGE', '/login.php');



function auth_login(string $email, string $password): array
{
    global $pdo;
    $emailnstrtolower(trim($email));
    $ip = _auth_client_ip();
    $lockKey = 'lockout_' .md5($email . $ip);
    $lockout = _auth_session_get($lockKey);
    if ($lockout) {
        $waitSeconds = ($lockout['unit'] - time());
        if ($waitSeconds > 0){
            $waitMin = ceil($waitSeconds/60);
            return [
                'success' => false,
                'message' => "Too many failed attempts. Account locked for {$waitMIn} more minute(s).",
                'user'  => null,
            ];
        }
        _auth_session_delete($lockKey);
    }

    if (empty($email) || empty($password)) {
        return ['success' => false, 'message' => 'Email and password are required.', 'user' => null];
    }

    try {
        $stmt = $pdo->prepare("
            SELECT user_id, fullname, email, password, role, is_active
            FROM users
            WHERE email = :email
            LIMIT 1
        ");
        $stmt->execute([':email' =>$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('[SmartFuel][auth] DB error during login: '. $e->getMessage());
        return ['success' => false, 'message' => 'A server error occured. Please try again.', 'user' =>null];
    }

    $dummyHash = '$2y$12$invalidsaltinvalidhashxxx000000000000000000000000000000';
    $hashToCheck = $user ? $user['password'] : $dummyHash;

    if (!$user || !password_verify($password, $hashToCheck)) {
        _auth_record_failure($lockKey);
        return ['success' => false, 'message' => 'Invalid email or password.', 'user'=> null];
    }

    _auth_session_delete($lockKey);
    session_regenerate_id(true);

    $_SESSION['sf_user'] = [
        'user_id' => (int)$user['user_id'],
        'fullname' => $user['fullname'],
        'email' => $user['email'],
        'role' => $user['role'],
    ];
    $_SESSION['sf_login_time'] = time();
    $_SESSION['sf_last_active'] = time();
    $_SESSION['sf_fingerprint'] = _auth_fingerprint();


    try {
        $pdo->prepare("UPDATE users SET last_login =NOW() WHERE user_id =:id")
            ->execute([':id' => $user['user_id']])
    }
}