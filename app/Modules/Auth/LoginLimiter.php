<?php
declare(strict_types=1);
namespace App\Modules\Auth;

use App\Core\Database;
use Throwable;

final class LoginLimiter
{
    private const WINDOW_SECONDS = 900;
    private const MAX_ATTEMPTS = 5;

    public static function bucketFor(string $address): string
    {
        return hash('sha256', $address, true);
    }

    public static function reserve(string $address): bool
    {
        $bucket = self::bucketFor($address);
        $db = Database::connection();
        $now = time();
        $cutoff = $now - self::WINDOW_SECONDS;

        $db->beginTransaction();
        try {
            $prune = $db->prepare('DELETE FROM login_limits WHERE started <= ? LIMIT 25');
            $prune->execute([$cutoff]);

            $insert = $db->prepare(
                'INSERT INTO login_limits (bucket, started, attempts)
                 VALUES (?, ?, 1)
                 ON DUPLICATE KEY UPDATE
                     attempts = IF(started <= ?, 1, LEAST(attempts + 1, 255)),
                     started = IF(started <= ?, ?, started)'
            );
            $insert->execute([$bucket, $now, $cutoff, $cutoff, $now]);

            $query = $db->prepare('SELECT attempts FROM login_limits WHERE bucket = ? FOR UPDATE');
            $query->execute([$bucket]);
            $attempts = (int) $query->fetchColumn();
            $db->commit();

            return $attempts <= self::MAX_ATTEMPTS;
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    public static function clear(string $address): void
    {
        Database::connection()->prepare('DELETE FROM login_limits WHERE bucket = ?')
            ->execute([self::bucketFor($address)]);
    }
}
