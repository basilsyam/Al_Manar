<?php
declare(strict_types=1);

namespace App\Modules\Scholarships;

use App\Core\Database;

final class PublicCatalogUpdate
{
    public static function apply(): void
    {
        $db = Database::connection();
        $version = 'public_specialties_uppsala_20261205';
        $check = $db->prepare('SELECT 1 FROM schema_migrations WHERE version = ?');
        $check->execute([$version]);
        if ($check->fetchColumn()) {
            return;
        }
        $db->beginTransaction();
        try {
            $claim = $db->prepare('INSERT IGNORE INTO schema_migrations (version) VALUES (?)');
            $claim->execute([$version]);
            if ($claim->rowCount()) {
                $db->exec("INSERT IGNORE INTO category_groups (slug, label, sort_order)
                           SELECT 'specialty', 'التخصص', 4 FROM DUAL WHERE NOT EXISTS (
                               SELECT 1 FROM category_groups WHERE slug = 'specialty'
                               OR label IN ('التخصص', 'التخصصات', 'التخصص الدراسي', 'التخصصات الدراسية')
                           )");
                $db->exec("UPDATE category_groups SET is_hidden = 0 WHERE slug = 'specialty'
                           OR label IN ('التخصص', 'التخصصات', 'التخصص الدراسي', 'التخصصات الدراسية')");
                $links = $db->query("SELECT sc.scholarship_id, sc.category_id
                    FROM scholarship_categories sc JOIN scholarships s ON s.id = sc.scholarship_id
                    JOIN categories c ON c.id = sc.category_id
                    WHERE c.category_type = 'country' AND c.name = 'سويسرا'
                    AND s.title LIKE '%أوبسالا%' AND s.title LIKE '%السويد%' FOR UPDATE")->fetchAll();
                if ($links) {
                    $db->exec("INSERT INTO categories (category_type, name) VALUES ('country', 'السويد')
                               ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)");
                    $sweden = (int) $db->lastInsertId();
                    $add = $db->prepare('INSERT IGNORE INTO scholarship_categories (scholarship_id, category_id) VALUES (?, ?)');
                    $remove = $db->prepare('DELETE FROM scholarship_categories WHERE scholarship_id = ? AND category_id = ?');
                    foreach ($links as $link) {
                        $add->execute([$link['scholarship_id'], $sweden]);
                        $remove->execute([$link['scholarship_id'], $link['category_id']]);
                    }
                }
            }
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        PublicLandingData::invalidate();
    }
}
