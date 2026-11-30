<?php

declare(strict_types=1);

namespace App\Modules\Scholarships;

use App\Core\Database;
use App\Modules\Categories\CategoryRepository;
use InvalidArgumentException;
use PDO;
use Throwable;

final class ScholarshipRepository
{
    public static function archiveExpired(string $today): int
    {
        $query = Database::connection()->prepare(
            "UPDATE scholarships SET status = 'archived'
             WHERE status = 'published' AND expiry_mode = 'automatic'
               AND deadline IS NOT NULL AND deadline < ?"
        );
        $query->execute([$today]);
        return $query->rowCount();
    }

    public static function find(int $id): ?array
    {
        $db = Database::connection();

        $statement = $db->prepare(
            'SELECT * FROM scholarships WHERE id = ?'
        );
        $statement->execute([$id]);

        $scholarship = $statement->fetch();

        if (!$scholarship) {
            return null;
        }

        $statement = $db->prepare(
            'SELECT category_id
             FROM scholarship_categories
             WHERE scholarship_id = ?
             ORDER BY category_id'
        );
        $statement->execute([$id]);

        $scholarship['category_ids'] = array_map(
            'intval',
            $statement->fetchAll(PDO::FETCH_COLUMN)
        );

        return $scholarship;
    }

    public static function page(int $offset, string $search = '', string $status = ''): array
    {
        $conditions = [];
        $args = [];
        if ($status !== '') {
            $conditions[] = 'status = ?';
            $args[] = $status;
        }
        if ($search !== '') {
            $conditions[] = "title LIKE ? ESCAPE '!'";
            $args[] = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        }
        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $query = Database::connection()->prepare('SELECT id, title, status FROM scholarships' . $where . ' ORDER BY id DESC LIMIT 21 OFFSET ?');
        foreach ($args as $i => $value) {
            $query->bindValue($i+1, $value);
        }
        $query->bindValue(count($args)+1, $offset, PDO::PARAM_INT);
        $query->execute();
        return $query->fetchAll();
    }

    public static function delete(int $id): ?string
    {
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $query = $db->prepare('SELECT image_path FROM scholarships WHERE id = ? FOR UPDATE');
            $query->execute([$id]);
            $row = $query->fetch();
            if (!$row) {
                throw new InvalidArgumentException('المنحة غير موجودة.');
            }
            $db->prepare('DELETE FROM scholarships WHERE id = ?')->execute([$id]);
            $db->commit();
            return $row['image_path'];
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    public static function persist(?int $id, array $fields, array $categoryIds, ?string $image, array $newCategories = [], array $newGroups = [], ?string $requestKey = null): ?string
    {
        $oldImage = null;
        if ($image !== null) {
            $fields['image_path'] = $image;
        }
        $db = Database::connection();
        $db->beginTransaction();

        try {
            if ($id === null && $requestKey !== null) {
                $lock = $db->prepare('SELECT id FROM admin_account WHERE id = 1 FOR UPDATE');
                $lock->execute();
                $existingRequest = $db->prepare('SELECT scholarship_id FROM scholarship_requests WHERE request_key = ?');
                $existingRequest->execute([$requestKey]);
                if ($existingRequest->fetchColumn() !== false) {
                    $db->commit();
                    return $image;
                }
            }
            $resolvedGroupMap = [];
            foreach ($newGroups as $tempKey => $groupLabel) {
                $resolvedGroupMap[(string) $tempKey] = CategoryRepository::resolveOrCreateGroup((string) $groupLabel);
            }
            foreach ($newCategories as $type => $names) {
                $resolvedType = $resolvedGroupMap[(string) $type] ?? (string) $type;
                foreach ($names as $name) {
                    $resolvedId = CategoryRepository::resolveOrCreate($resolvedType, (string) $name);
                    $categoryIds[$resolvedId] = $resolvedId;
                }
            }
            $publishedAt = null;

            if ($id !== null) {
                $statement = $db->prepare(
                    'SELECT published_at, image_path FROM scholarships WHERE id = ? FOR UPDATE'
                );
                $statement->execute([$id]);
                $previous = $statement->fetch();

                if (!$previous) {
                    throw new InvalidArgumentException('المنحة لم تعد موجودة.');
                }

                $publishedAt = $previous['published_at'];
                $oldImage = $previous['image_path'];
            }

            if ($fields['status'] === 'published' && $publishedAt === null) {
                $publishedAt = gmdate('Y-m-d H:i:s');
            }

            $fields['published_at'] = $publishedAt;

            // أسماء الأعمدة مأخوذة من الحقول المحددة داخل هذا الملف.
            $columns = array_keys($fields);

            if ($id === null) {
                $sql = 'INSERT INTO scholarships (' . implode(', ', $columns) . ')
                        VALUES (:' . implode(', :', $columns) . ')';

                $db->prepare($sql)->execute($fields);
                $id = (int) $db->lastInsertId();
                if ($requestKey !== null) {
                    $db->prepare('INSERT INTO scholarship_requests (request_key, scholarship_id) VALUES (?, ?)')
                        ->execute([$requestKey, $id]);
                }
            } else {
                $assignments = array_map(
                    static fn(string $column): string => "$column = :$column",
                    $columns
                );

                $sql = 'UPDATE scholarships SET '
                    . implode(', ', $assignments)
                    . ' WHERE id = :id';

                $fields['id'] = $id;
                $db->prepare($sql)->execute($fields);

                $db->prepare(
                    'DELETE FROM scholarship_categories WHERE scholarship_id = ?'
                )->execute([$id]);
            }

            $link = $db->prepare(
                'INSERT INTO scholarship_categories (scholarship_id, category_id)
                 VALUES (?, ?)'
            );

            foreach ($categoryIds as $categoryId) {
                $link->execute([$id, $categoryId]);
            }

            $db->commit();
            return $image === null ? null : $oldImage;
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            throw $error;
        }
    }
}
