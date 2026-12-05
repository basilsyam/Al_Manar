<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Hebron');

function almanar_app_config(): array
{
    static $config = null;
    if ($config === null) {
        $config = require dirname(__DIR__, 2) . '/config/app.php';
    }
    return $config;
}

function almanar_request_id(): string
{
    static $requestId = null;
    if ($requestId === null) {
        $requestId = bin2hex(random_bytes(6));
    }
    return $requestId;
}

function almanar_ip_in_cidr(string $ip, string $cidr): bool
{
    if (!str_contains($cidr, '/')) {
        return $ip === $cidr;
    }
    [$subnet, $bitsRaw] = explode('/', $cidr, 2);
    $ipBin = @inet_pton($ip);
    $subBin = @inet_pton($subnet);
    if ($ipBin === false || $subBin === false || strlen($ipBin) !== strlen($subBin)) {
        return false;
    }
    $maxBits = strlen($ipBin) * 8;
    $bits = filter_var($bitsRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $maxBits]]);
    if ($bits === false) {
        return false;
    }
    $bytes = intdiv($bits, 8);
    $rem = $bits % 8;
    if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subBin, 0, $bytes)) {
        return false;
    }
    if ($rem === 0) {
        return true;
    }
    $mask = (0xFF << (8 - $rem)) & 0xFF;
    return (ord($ipBin[$bytes]) & $mask) === (ord($subBin[$bytes]) & $mask);
}

function almanar_trusted_proxies(): array
{
    $env = function_exists('getenv') ? getenv('ALMANAR_TRUSTED_PROXIES') : false;
    if (is_string($env) && trim($env) !== '') {
        return array_values(array_filter(array_map('trim', explode(',', $env)), static fn(string $v): bool => $v !== ''));
    }
    $cfg = almanar_app_config()['trusted_proxies'] ?? [];
    return is_array($cfg) ? $cfg : [];
}

function almanar_is_trusted_proxy(string $remoteAddr): bool
{
    foreach (almanar_trusted_proxies() as $trusted) {
        if (is_string($trusted) && $trusted !== '' && almanar_ip_in_cidr($remoteAddr, $trusted)) {
            return true;
        }
    }
    return false;
}

function almanar_client_ip(): string
{
    $remote = trim((string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
    if (filter_var($remote, FILTER_VALIDATE_IP) === false) {
        $remote = '127.0.0.1';
    }
    if (!almanar_is_trusted_proxy($remote)) {
        return $remote;
    }

    $cfIp = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
    if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP) !== false) {
        return $cfIp;
    }

    $xff = trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
    if ($xff !== '') {
        $parts = array_reverse(array_map('trim', explode(',', $xff)));
        foreach ($parts as $candidate) {
            if (filter_var($candidate, FILTER_VALIDATE_IP) === false) {
                break;
            }
            if (!almanar_is_trusted_proxy($candidate)) {
                return $candidate;
            }
        }
    }
    return $remote;
}

function almanar_is_https(): bool
{
    $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
    if ($https === 'on' || $https === '1') {
        return true;
    }
    if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
        return true;
    }
    $remote = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    if ($remote !== '' && almanar_is_trusted_proxy($remote)) {
        $proto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
        if ($proto === 'https') {
            return true;
        }
        $cfVisitor = (string) ($_SERVER['HTTP_CF_VISITOR'] ?? '');
        if ($cfVisitor !== '' && str_contains($cfVisitor, '"https"')) {
            return true;
        }
    }
    return false;
}

if (PHP_SAPI !== 'cli') {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' blob: data:; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
}

function almanar_base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $dir = rtrim(dirname($script), '/');
    $base = ($dir === '' || $dir === '.' || $dir === '\\') ? '' : $dir;
    return $base;
}

function almanar_asset(string $path): string
{
    if (preg_match('~\Auploads/scholarships/([a-f0-9]{32}\.(?:jpg|png|webp))\z~', $path, $match)) {
        return almanar_base_path() . '/index.php?scholarship_image=' . $match[1];
    }
    return almanar_base_path() . '/' . ltrim($path, '/');
}

function almanar_url(string $path = '/', array $query = []): string
{
    $clean = '/' . ltrim($path, '/');
    $url = almanar_base_path() . ($clean === '/' ? '/' : rtrim($clean, '/'));
    if ($query !== []) {
        $url .= '?' . http_build_query($query);
    }
    return $url;
}

function almanar_start_session(bool $readOnly = false): bool
{
    $options = [
        'use_strict_mode' => true,
        'use_only_cookies' => true,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'cookie_secure' => almanar_is_https(),
        'read_and_close' => $readOnly,
    ];
    if (@session_start($options)) {
        return true;
    }
    if (session_module_name() !== 'files') {
        return false;
    }
    $directory = dirname(__DIR__, 2) . '/storage/sessions';
    if (!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory)) {
        return false;
    }
    return @session_start($options + ['save_path' => $directory]);
}

function almanar_has_admin_session(): bool
{
    if (PHP_SAPI === 'cli') {
        return false;
    }
    $validState = static function (): bool {
        if (($_SESSION['admin_id'] ?? null) !== 1) {
            return false;
        }
        $now = time();
        return ($now - (int) ($_SESSION['last_seen'] ?? 0)) < 1800
            && ($now - (int) ($_SESSION['login_time'] ?? 0)) < 28800;
    };

    if (session_status() === PHP_SESSION_ACTIVE) {
        return $validState();
    }

    $cookieName = session_name();
    $cookieVal = $_COOKIE[$cookieName] ?? null;
    if (!is_string($cookieVal) || preg_match('/\A[a-zA-Z0-9,-]{16,128}\z/', $cookieVal) !== 1) {
        return false;
    }

    $started = almanar_start_session(true);
    if (!$started) {
        return false;
    }

    $isAdmin = $validState();
    if ($isAdmin && !headers_sent()) {
        header('Vary: Cookie');
        header('Cache-Control: private, no-store, max-age=0');
    }
    return $isAdmin;
}

function almanar_admin_url(string $route = 'login', array $query = []): string
{
    $id = $query['id'] ?? null;
    unset($query['id'], $query['page']);
    $path = match ($route) {
        'dashboard'          => '/manage/dashboard',
        'account'            => '/manage/account',
        'logout'             => '/manage/logout',
        'scholarship-create' => '/manage/scholarships/create',
        'scholarship-edit'   => '/manage/scholarships/' . (int) $id . '/edit',
        default              => '/manage/login',
    };
    return almanar_url($path, $query);
}

spl_autoload_register(static function (string $name): void {
    if (str_starts_with($name, 'App\\')) {
        $path = dirname(__DIR__) . '/' . str_replace('\\', '/', substr($name, 4)) . '.php';
        if (is_file($path)) {
            require_once $path;
        }
    }
});

ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
$config = almanar_app_config();
$almanarLogFile = dirname(__DIR__, 2) . '/storage/logs/application.log';
ini_set('log_errors', $config['log_errors'] ? '1' : '0');
ini_set('error_log', $almanarLogFile);

function almanar_sanitize_log(string $text, int $max = 260): string
{
    $clean = preg_replace('/[\r\n\t\x00-\x1F\x7F]+/', ' ', $text) ?? '';
    $patterns = [
        '/(password|pass|passwd|pwd|csrf|token|secret|cookie|phpsessid|authorization|dsn)\s*([=:])\s*[^\s,;]+/i' => '$1$2[REDACTED]',
        '/mysql:[^\s]+/i' => 'mysql:[REDACTED]',
    ];
    foreach ($patterns as $pattern => $replacement) {
        $clean = preg_replace($pattern, $replacement, $clean) ?? $clean;
    }
    $clean = trim($clean);
    if (strlen($clean) > $max) {
        $clean = substr($clean, 0, $max - 3) . '...';
    }
    return $clean;
}

function almanar_rotate_log(string $logPath): void
{
    $cfg = almanar_app_config();
    $maxBytes = max(65536, (int) ($cfg['log_max_bytes'] ?? 524288));
    $maxFiles = max(1, min(10, (int) ($cfg['log_max_files'] ?? 3)));
    clearstatcache(true, $logPath);
    if (!is_file($logPath) || (int) @filesize($logPath) < $maxBytes) {
        return;
    }
    $lockHandle = @fopen($logPath . '.lock', 'c');
    if ($lockHandle === false || !@flock($lockHandle, LOCK_EX | LOCK_NB)) {
        if (is_resource($lockHandle)) {
            fclose($lockHandle);
        }
        return;
    }
    try {
        clearstatcache(true, $logPath);
        if (!is_file($logPath) || (int) @filesize($logPath) < $maxBytes) {
            return;
        }
        $oldest = $logPath . '.' . $maxFiles;
        if (is_file($oldest)) {
            @unlink($oldest);
        }
        for ($i = $maxFiles - 1; $i >= 1; $i--) {
            $src = $logPath . '.' . $i;
            if (is_file($src)) {
                @rename($src, $logPath . '.' . ($i + 1));
            }
        }
        @rename($logPath, $logPath . '.1');
    } finally {
        @flock($lockHandle, LOCK_UN);
        @fclose($lockHandle);
    }
}

function almanar_write_log(string $eventType, string $message, string $file = '', int $line = 0): void
{
    if (!filter_var(ini_get('log_errors'), FILTER_VALIDATE_BOOLEAN)) {
        return;
    }
    $logPath = (string) ini_get('error_log');
    if ($logPath === '') {
        $logPath = dirname(__DIR__, 2) . '/storage/logs/application.log';
    }
    almanar_rotate_log($logPath);
    $method = PHP_SAPI === 'cli' ? 'CLI' : (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
    $uriPath = PHP_SAPI === 'cli'
        ? basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'cli'))
        : ((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
    $uriPath = almanar_sanitize_log($uriPath, 120);
    $safeMsg = almanar_sanitize_log($message, 260);
    $loc = $file !== '' ? (' at ' . basename($file) . ':' . $line) : '';
    error_log(sprintf('[req:%s] [%s] [%s %s] %s%s', almanar_request_id(), almanar_sanitize_log($eventType, 40), $method, $uriPath, $safeMsg, $loc));
}

function almanar_log_security(string $event, string $detail = ''): void
{
    $ipHash = substr(hash('sha256', almanar_client_ip()), 0, 12);
    almanar_write_log('security:' . $event, trim("ip=$ipHash $detail"));
}

function report_failure(Throwable $error): void
{
    almanar_write_log(
        get_class($error),
        sprintf('code=%s msg=%s', (string) $error->getCode(), $error->getMessage()),
        $error->getFile(),
        $error->getLine()
    );
}

set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
    if (error_reporting() & $level) {
        almanar_write_log('php_' . $level, $message, $file, $line);
    }
    return true;
});

set_exception_handler(static function (Throwable $error): void {
    report_failure($error);
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        http_response_code(500);
    }
    echo 'تعذّر إكمال الطلب. حاول مرة أخرى لاحقًا.';
    exit(1);
});
