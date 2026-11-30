<?php

declare(strict_types=1);

namespace App\Modules\Auth;


final class Auth
{
    private static string $lastFailure = '';

    public static function lastFailure(): string
    {
        return self::$lastFailure;
    }

    public static function login(string $username, string $password): bool
    {
        self::$lastFailure = '';
        $address = function_exists('almanar_client_ip')
            ? almanar_client_ip()
            : ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');

        if (!LoginLimiter::reserve($address)) {
            self::$lastFailure = 'rate_limited';
            if (function_exists('almanar_log_security')) {
                almanar_log_security('auth_rate_limited');
            }
            return false;
        }

        $trimmedUser = trim($username);
        if (
            $trimmedUser === ''
            || strlen($trimmedUser) > 100
            || $password === ''
            || strlen($password) > 72
            || str_contains($password, "\0")
        ) {
            self::$lastFailure = 'invalid_credentials';
            if (function_exists('almanar_log_security')) {
                almanar_log_security('auth_login_failed', 'reason=bounds');
            }
            return false;
        }

        $admin = AuthRepository::find($trimmedUser);
        $hash = $admin['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        if (!password_verify($password, $hash) || !$admin) {
            self::$lastFailure = 'invalid_credentials';
            if (function_exists('almanar_log_security')) {
                almanar_log_security('auth_login_failed', 'user=' . substr($trimmedUser, 0, 40));
            }
            return false;
        }

        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            AuthRepository::replaceHash($hash, $newHash);
            $admin['password_hash'] = $newHash;
        }
        LoginLimiter::clear($address);
        if (!session_regenerate_id(true)) {
            return false;
        }
        $_SESSION['login_time'] = $_SESSION['last_seen'] = time();
        $_SESSION['admin_id'] = (int) $admin['id'];
        $_SESSION['auth_hash'] = hash('sha256', $admin['password_hash']);
        $_SESSION['csrf'] = bin2hex(random_bytes(32));

        return true;
    }

    public static function isLoggedIn(): bool
    {
        if (($_SESSION['admin_id'] ?? null) !== 1) {
            return false;
        }
        $account = AuthRepository::current();
        if (!$account || !is_string($_SESSION['auth_hash'] ?? null)
            || !hash_equals($_SESSION['auth_hash'], hash('sha256', $account['password_hash']))) {
            $_SESSION = ['csrf' => bin2hex(random_bytes(32))];
            session_regenerate_id(true);
            return false;
        }
        if (time() - ($_SESSION['last_seen'] ?? 0) >= 1800 || time() - ($_SESSION['login_time'] ?? 0) >= 28800) {
            $_SESSION = ['csrf' => bin2hex(random_bytes(32))];
            session_regenerate_id(true);
            return false;
        }
        $_SESSION['last_seen'] = time();
        return true;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => 1,
            'path'     => $cookie['path'],
            'domain'   => $cookie['domain'],
            'secure'   => $cookie['secure'],
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_destroy();
    }
}
