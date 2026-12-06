<?php

declare(strict_types=1);

namespace App\Modules\Categories;

use App\Core\Database;
use InvalidArgumentException;

final class CategoryRepository
{
    public const TYPES = [
        'country'   => 'الدولة',
        'degree'    => 'الدرجة الدراسية',
        'specialty' => 'التخصص',
        'funding'   => 'نوع التمويل',
    ];

    public static function types(bool $visibleOnly = false): array
    {
        $rows = Database::connection()
            ->query('SELECT slug, label FROM category_groups'
                . ($visibleOnly ? ' WHERE is_hidden = 0' : '')
                . ' ORDER BY sort_order ASC, label ASC')
            ->fetchAll();

        $types = [];
        foreach ($rows as $row) {
            $types[(string) $row['slug']] = (string) $row['label'];
        }

        return $types;
    }

    public static function groupVisibility(): array
    {
        return Database::connection()->query('SELECT slug, is_hidden FROM category_groups')
            ->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    public static function setVisibility(string $kind, string $identifier, bool $hidden): void
    {
        if ($kind === 'category') {
            $query = Database::connection()->prepare('UPDATE categories SET is_hidden = ? WHERE id = ?');
        } else {
            $query = Database::connection()->prepare('UPDATE category_groups SET is_hidden = ? WHERE slug = ?');
        }
        $query->execute([(int) $hidden, $identifier]);
        if (!$query->rowCount()) {
            $exists = $kind === 'category'
                ? Database::connection()->prepare('SELECT 1 FROM categories WHERE id = ?')
                : Database::connection()->prepare('SELECT 1 FROM category_groups WHERE slug = ?');
            $exists->execute([$identifier]);
            if (!$exists->fetchColumn()) {
                throw new InvalidArgumentException('التصنيف غير موجود.');
            }
        }
    }

    public static function resolveOrCreateGroup(string $label): string
    {
        $clean = preg_replace('/\s+/u', ' ', trim($label)) ?? trim($label);
        if (preg_match('/\A.{1,100}\z/u', $clean) !== 1) {
            throw new InvalidArgumentException('اكتب اسم التصنيف الرئيسي من حرف واحد إلى 100 حرف.');
        }

        $db = Database::connection();
        $find = $db->prepare('SELECT slug FROM category_groups WHERE label = ? LIMIT 1');
        $find->execute([$clean]);
        $existing = $find->fetchColumn();
        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $nextOrder = (int) $db->query('SELECT COALESCE(MAX(sort_order), 4) + 1 FROM category_groups')->fetchColumn();
        $slug = 'g_' . bin2hex(random_bytes(4));

        $insert = $db->prepare('INSERT INTO category_groups (slug, label, sort_order) VALUES (?, ?, ?)');
        $insert->execute([$slug, $clean, $nextOrder]);

        return $slug;
    }

    public static function all(): array
    {
        return Database::connection()
            ->query('SELECT id, category_type, name, is_hidden
                     FROM categories
                     ORDER BY category_type, name')
            ->fetchAll();
    }

    public static function activeForPublic(string $today): array
    {
        $statement = Database::connection()->prepare(
            "SELECT c.id, c.category_type, c.name
             FROM categories AS c
             JOIN category_groups AS g ON g.slug = c.category_type
             WHERE c.is_hidden = 0 AND g.is_hidden = 0 AND (c.category_type = 'specialty'
                 OR g.label IN ('التخصص', 'التخصصات', 'التخصص الدراسي', 'التخصصات الدراسية') OR EXISTS (
                 SELECT 1
                 FROM scholarship_categories AS sc
                 JOIN scholarships AS s ON s.id = sc.scholarship_id
                 WHERE sc.category_id = c.id
                   AND s.status = 'published'
                   AND (s.expiry_mode = 'manual' OR s.deadline >= ?)
             ))
             ORDER BY c.category_type, c.name"
        );
        $statement->execute([$today]);

        return $statement->fetchAll();
    }

    public static function splitNames(string $input): array
    {
        $parts = preg_split('/[,،;؛*•●▪\r\n]+/u', $input) ?: [];
        return array_values(array_unique(array_filter(array_map('trim', $parts), 'strlen')));
    }

    public static function create(string $type, string $name): void
    {
        $name = self::name($name);

        if (!isset(self::types()[$type])) {
            throw new InvalidArgumentException('اختَر نوع تصنيف صحيح.');
        }

        $statement = Database::connection()->prepare(
            'INSERT INTO categories (category_type, name)
             VALUES (:type, :name)'
        );

        $statement->execute(['type' => $type, 'name' => $name]);
    }

    public static function resolveOrCreate(string $type, string $name): int
    {
        $name = self::name($name);

        if (!isset(self::types()[$type])) {
            throw new InvalidArgumentException('اختَر نوع تصنيف صحيح.');
        }

        $db = Database::connection();
        $find = $db->prepare(
            'SELECT id FROM categories WHERE category_type = ? AND name = ? LIMIT 1'
        );
        $find->execute([$type, $name]);
        $existingId = $find->fetchColumn();

        if ($existingId !== false) {
            return (int) $existingId;
        }

        $insert = $db->prepare(
            'INSERT INTO categories (category_type, name) VALUES (:type, :name)'
        );
        $insert->execute(['type' => $type, 'name' => $name]);

        return (int) $db->lastInsertId();
    }

    private static function name(string $name): string
    {
        $name = trim($name);
        if (self::splitNames($name) !== [$name]) {
            throw new InvalidArgumentException('أدخل خيارًا واحدًا في كل مرة.');
        }
        if (preg_match('/\A.{1,150}\z/u', $name) !== 1) {
            throw new InvalidArgumentException('اكتب اسمًا من حرف واحد إلى 150 حرفًا.');
        }

        return $name;
    }

    public static function rename(int $id, string $name): void
    {
        $db = Database::connection();
        $query = $db->prepare('UPDATE categories SET name = ? WHERE id = ?');
        $query->execute([self::name($name), $id]);
        if (!$query->rowCount()) {
            $exists = $db->prepare('SELECT 1 FROM categories WHERE id = ?');
            $exists->execute([$id]);
            if (!$exists->fetchColumn()) {
                throw new InvalidArgumentException('التصنيف غير موجود.');
            }
        }
    }

    public static function delete(int $id): void
    {
        $query = Database::connection()->prepare('DELETE FROM categories WHERE id = ?');
        $query->execute([$id]);
        if (!$query->rowCount()) {
            throw new InvalidArgumentException('التصنيف غير موجود.');
        }
    }

    public static function renameGroup(string $slug, string $newLabel): void
    {
        $clean = preg_replace('/\s+/u', ' ', trim($newLabel)) ?? trim($newLabel);
        if (preg_match('/\A.{1,100}\z/u', $clean) !== 1) {
            throw new InvalidArgumentException('اكتب اسمًا من حرف واحد إلى 100 حرف.');
        }
        $stmt = Database::connection()->prepare('UPDATE category_groups SET label = ? WHERE slug = ?');
        $stmt->execute([$clean, $slug]);
        if (!$stmt->rowCount()) {
            $exists = Database::connection()->prepare('SELECT 1 FROM category_groups WHERE slug = ?');
            $exists->execute([$slug]);
            if (!$exists->fetchColumn()) {
                throw new InvalidArgumentException('التصنيف الرئيسي غير موجود.');
            }
        }
    }

    public static function deleteGroup(string $slug): void
    {
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT slug FROM category_groups WHERE slug = ? FOR UPDATE');
            $stmt->execute([$slug]);
            if (!$stmt->fetchColumn()) {
                throw new InvalidArgumentException('التصنيف الرئيسي غير موجود.');
            }
            $db->prepare('DELETE FROM categories WHERE category_type = ?')->execute([$slug]);
            $db->prepare('DELETE FROM category_groups WHERE slug = ?')->execute([$slug]);
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }
}
