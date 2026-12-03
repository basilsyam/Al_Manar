<?php
declare(strict_types=1);

namespace App\Modules\Scholarships;

use App\Modules\Categories\CategoryRepository;

final class PublicLandingData
{
    private const CACHE_FILE = __DIR__ . '/../../../storage/public-landing.json';

    public static function invalidate(): void
    {
        if (is_file(self::CACHE_FILE)) {
            file_put_contents(self::CACHE_FILE, '', LOCK_EX);
        }
    }

    public static function get(string $today): array
    {
        $cache = @fopen(self::CACHE_FILE, 'c+b');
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
                if (($entry['date'] ?? '') === $today && ($entry['expires'] ?? 0) > time()
                    && isset($entry['data']['categoryTypes'], $entry['data']['groups'], $entry['data']['rows'], $entry['data']['cardCategories'])) {
                    return $entry['data'];
                }
                if ($mode === LOCK_SH) {
                    flock($cache, LOCK_UN);
                }
            }
            $data = self::load($today);
            $json = json_encode(['date' => $today, 'expires' => time() + 30, 'data' => $data], JSON_THROW_ON_ERROR);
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
