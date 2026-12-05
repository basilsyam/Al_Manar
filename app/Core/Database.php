<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;

final class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection === null) {
            $root = dirname(__DIR__, 2);
            $config = is_file($root . '/config/database.php')
                ? require $root . '/config/database.php'
                : [];

            if (is_file($root . '/config/database.local.php')) {
                $local = require $root . '/config/database.local.php';
                if (is_array($local)) {
                    $config = array_replace($config, $local);
                }
            }

            foreach (['database', 'host', 'port', 'username', 'password'] as $key) {
                $value = function_exists('getenv') ? getenv('ALMANAR_DB_' . strtoupper($key)) : false;
                if ($value !== false) {
                    $config[$key] = $key === 'port' ? (int) $value : $value;
                }
            }

            $host = strtolower(trim((string) ($config['host'] ?? '')));
            $username = (string) ($config['username'] ?? '');
            $password = (string) ($config['password'] ?? '');
            $isLoopbackHost = in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
            $httpHost = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
            $isRemoteHttp = $httpHost !== '' && !preg_match('/\A(?:127\.0\.0\.1|localhost|\[::1\])(?::\d+)?\z/', $httpHost);
            $isProdEnv = function_exists('getenv') && strtolower((string) getenv('ALMANAR_ENV')) === 'production';

            if ($host === '' || empty($config['database']) || $username === '') {
                throw new RuntimeException('Database configuration is incomplete.');
            }
            if (($isProdEnv || !$isLoopbackHost || $isRemoteHttp) && ($username === 'root' || $password === '')) {
                throw new RuntimeException('Unsafe database credentials are forbidden outside local development.');
            }

            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $config['host'],
                (int) ($config['port'] ?? 3306),
                $config['database']
            );

            self::$connection = new PDO(
                $dsn,
                $username,
                $password,
                [
                    PDO::ATTR_TIMEOUT            => 3,
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        }

        return self::$connection;
    }
}
