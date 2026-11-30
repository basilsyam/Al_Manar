<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

final class SearchLimiter
{
    public static function allow(string $address): bool
    {
        $cfg = function_exists('almanar_app_config')
            ? (almanar_app_config()['search_rate_limit'] ?? [])
            : [];

        if (empty($cfg['enabled'])) {
            return true;
        }

        $window = max(10, (int) ($cfg['window_seconds'] ?? 60));
        $maxRequests = max(5, (int) ($cfg['max_requests'] ?? 90));
        $bucket = hash('sha256', 'search:' . $address, true);
        $now = time();
        $cutoff = $now - $window;

        try {
            $db = Database::connection();
            $prune = $db->prepare('DELETE FROM search_limits WHERE started <= ? LIMIT 25');
            $prune->execute([$cutoff]);

            $insert = $db->prepare(
                'INSERT INTO search_limits (bucket, started, hits)
                 VALUES (?, ?, 1)
                 ON DUPLICATE KEY UPDATE
                     hits = IF(started <= ?, 1, LEAST(hits + 1, 65535)),
                     started = IF(started <= ?, ?, started)'
            );
            $insert->execute([$bucket, $now, $cutoff, $cutoff, $now]);

            $query = $db->prepare('SELECT hits FROM search_limits WHERE bucket = ?');
            $query->execute([$bucket]);
            $hits = (int) $query->fetchColumn();

            return $hits <= $maxRequests;
        } catch (Throwable $error) {
            if (function_exists('report_failure')) {
                report_failure($error);
            }
            return false;
        }
    }
}
