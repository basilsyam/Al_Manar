<?php

declare(strict_types=1);

namespace App\Modules\Scholarships;

use App\Core\Database;
use PDO;

final class PublicScholarshipRepository
{
    public const PAGE_SIZE = 4;

    private const VISIBLE = "
        s.status = 'published'
        AND (s.expiry_mode = 'manual' OR s.deadline >= ?)
    ";

    private static function normalizeArabic(string $text): string
    {
        $stripped = preg_replace('/[\x{0640}\x{064B}-\x{065F}\x{0670}]/u', '', $text) ?? $text;
        return strtr($stripped, [
            'أ' => 'ا',
            'إ' => 'ا',
            'آ' => 'ا',
            'ة' => 'ه',
            'ى' => 'ي',
        ]);
    }

    public static function search(
        string $today,
        string $search,
        array $filters,
        int $page,
        bool $farthestFirst = false
    ): array {
        $conditions = [self::VISIBLE];
        $parameters = [$today];

        $search = preg_replace('/\s+/u', ' ', trim($search)) ?? trim($search);

        if ($search !== '') {
            // يوحّد الألف والتاء المربوطة والياء ويعامل % و _ كجزء من النص.
            $normalized = self::normalizeArabic($search);
            $literal = strtr($normalized, ['!' => '!!', '%' => '!%', '_' => '!_']);
            $titleExpr = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(s.title, 'أ', 'ا'), 'إ', 'ا'), 'آ', 'ا'), 'ة', 'ه'), 'ى', 'ي')";
            $conditions[] = "$titleExpr LIKE ? ESCAPE '!'";
            $parameters[] = '%' . $literal . '%';
        }

        foreach ($filters as $type => $categoryId) {
            $conditions[] = '
                EXISTS (
                    SELECT 1
                    FROM scholarship_categories AS sc
                    JOIN categories AS c ON c.id = sc.category_id
                    JOIN category_groups g ON g.slug = c.category_type
                    WHERE sc.scholarship_id = s.id AND c.is_hidden = 0 AND g.is_hidden = 0
                      AND c.category_type = ?
                      AND c.id = ?
                )
            ';

            $parameters[] = $type;
            $parameters[] = $categoryId;
        }

        $sql = '
            SELECT s.id, s.title, s.image_path, s.deadline
            FROM scholarships AS s
            WHERE ' . implode(' AND ', $conditions) . '
            ORDER BY
                CASE
                    WHEN s.deadline IS NOT NULL AND s.deadline >= ? THEN 0
                    WHEN s.deadline IS NULL THEN 1
                    ELSE 2
                END ASC,
                CASE WHEN s.deadline IS NOT NULL AND s.deadline >= ? THEN s.deadline END ' . ($farthestFirst ? 'DESC' : 'ASC') . ',
                s.published_at DESC,
                s.id DESC
            LIMIT ? OFFSET ?
        ';

        $parameters[] = $today;
        $parameters[] = $today;
        $parameters[] = self::PAGE_SIZE + 1;
        $parameters[] = ($page - 1) * self::PAGE_SIZE;

        $statement = Database::connection()->prepare($sql);

        foreach ($parameters as $index => $value) {
            $statement->bindValue(
                $index + 1,
                $value,
                is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
            );
        }

        $statement->execute();

        return $statement->fetchAll();
    }

    public static function cardCategories(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $query = Database::connection()->prepare("SELECT sc.scholarship_id, c.category_type, c.name
            FROM scholarship_categories sc JOIN categories c ON c.id=sc.category_id
            JOIN category_groups g ON g.slug = c.category_type
            WHERE sc.scholarship_id IN ($marks) AND c.category_type IN ('country', 'degree', 'funding', 'specialty')
              AND c.is_hidden = 0 AND g.is_hidden = 0
            ORDER BY c.name");
        $query->execute($ids);
        $result = [];
        foreach ($query as $row) {
            $result[$row['scholarship_id']][$row['category_type']][] = $row['name'];
        }
        return $result;
    }

    public static function findVisible(int $id, string $today): ?array
    {
        $db = Database::connection();

        $statement = $db->prepare(
            'SELECT s.id, s.title, s.provider, s.image_path, s.description,
                    s.eligibility, s.required_documents, s.application_steps,
                    s.deadline, s.expiry_mode, s.application_url, s.announcement_url
             FROM scholarships AS s
             WHERE s.id = ? AND ' . self::VISIBLE
        );

        $statement->execute([$id, $today]);
        $scholarship = $statement->fetch();

        if (!$scholarship) {
            return null;
        }

        $statement = $db->prepare(
            'SELECT c.category_type, c.name
             FROM scholarship_categories AS sc
             JOIN categories AS c ON c.id = sc.category_id
             JOIN category_groups AS g ON g.slug = c.category_type
             WHERE sc.scholarship_id = ? AND c.is_hidden = 0 AND g.is_hidden = 0
             ORDER BY c.category_type, c.name'
        );

        $statement->execute([$id]);
        $scholarship['categories'] = $statement->fetchAll();

        return $scholarship;
    }
}
