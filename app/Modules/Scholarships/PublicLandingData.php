<?php
declare(strict_types=1);

namespace App\Modules\Scholarships;

use App\Modules\Categories\CategoryRepository;

final class PublicLandingData
{
    private const CACHE_FILE = __DIR__ . '/../../../storage/public-landing.json';

    public static function invalidate(): void
    {
        if (is_file(self::CACHE_FILE) && function_exists('flock')) {
            file_put_contents(self::CACHE_FILE, '', LOCK_EX);
        }
    }

    public static function get(string $today): array
    {
        $cache = function_exists('flock') ? @fopen(self::CACHE_FILE, 'c+b') : false;
        if (!$cache) {
            return self::load($today);
        }
        try {
            // Readers share the lock. Only one request rebuilds an expired snapshot.
            foreach ([LOCK_SH, LOCK_EX] as $mode) {
                if (!flock($cache, $mode)) {
                    return self::load($today);
                }
                rewind($cache);
                $entry = json_decode(stream_get_contents($cache), true);
                $usable = ($entry['date'] ?? '') === $today
                    && isset($entry['data']['categoryTypes'], $entry['data']['groups'], $entry['data']['rows'], $entry['data']['cardCategories']);
                if ($usable && ($entry['expires'] ?? 0) > time()) {
                    return $entry['data'];
                }
                if ($mode === LOCK_SH) {
                    flock($cache, LOCK_UN);
                }
            }
            try {
                $data = self::load($today);
                $entry = ['date' => $today, 'generated' => time(), 'expires' => time() + 300, 'data' => $data];
            } catch (\Throwable $error) {
                if (!$usable || ($entry['generated'] ?? $entry['expires'] ?? 0) < time() - 900) {
                    throw $error;
                }
                \report_failure($error);
                $data = $entry['data'];
                $entry['generated'] ??= $entry['expires'];
                $entry['expires'] = time() + 30;
            }
            $json = json_encode($entry, JSON_THROW_ON_ERROR);
            rewind($cache);
            ftruncate($cache, 0);
            fwrite($cache, $json);
            fflush($cache);
            return $data;
        } finally {
            fclose($cache);
        }
    }

    private static function load(string $today): array
    {
        $categoryTypes = CategoryRepository::types(true);
        $groups = [];
        foreach (CategoryRepository::activeForPublic($today) as $category) {
            $groups[$category['category_type']][] = $category;
        }
        $rows = PublicScholarshipRepository::search($today, '', [], 1);
        $ids = array_column(array_slice($rows, 0, PublicScholarshipRepository::PAGE_SIZE), 'id');
        $cardCategories = PublicScholarshipRepository::cardCategories($ids);
        return compact('categoryTypes', 'groups', 'rows', 'cardCategories');
    }
}
