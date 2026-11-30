<?php

declare(strict_types=1);

namespace App\Modules\Categories;

use InvalidArgumentException;
use PDOException;

final class CategoryController
{
    /**
     * Handle a category action from either a POST form or an AJAX JSON request.
     * Returns a human-readable Arabic message string.
     */
    public static function handle(array $input): string
    {
        $action = $input['action'] ?? '';
        $name   = is_string($input['name'] ?? null) ? $input['name'] : '';

        try {
            if (in_array($action, ['hide_group', 'show_group'], true)) {
                $slug = is_string($input['slug'] ?? null) ? $input['slug'] : '';
                if (!isset(CategoryRepository::types()[$slug])) {
                    throw new InvalidArgumentException('التصنيف الرئيسي غير موجود.');
                }
                CategoryRepository::setVisibility('group', $slug, $action === 'hide_group');
                return 'تم تحديث ظهور التصنيف الرئيسي.';
            }
            /* ── Group-level operations ───────────────────────────────── */

            if ($action === 'rename_group') {
                $slug = is_string($input['slug'] ?? null) ? trim($input['slug']) : '';
                if ($slug === '') {
                    throw new InvalidArgumentException('معرِّف التصنيف الرئيسي مطلوب.');
                }
                CategoryRepository::renameGroup($slug, $name);
                return 'تم حفظ اسم التصنيف الرئيسي.';
            }

            if ($action === 'delete_group') {
                $slug = is_string($input['slug'] ?? null) ? trim($input['slug']) : '';
                if ($slug === '') {
                    throw new InvalidArgumentException('معرِّف التصنيف الرئيسي مطلوب.');
                }
                CategoryRepository::deleteGroup($slug);
                return 'تم حذف التصنيف الرئيسي وجميع عناصره.';
            }

            /* ── Item-level create ────────────────────────────────────── */

            if ($action === 'create_category') {
                $type = is_string($input['category_type'] ?? null)
                    ? $input['category_type']
                    : '';

                CategoryRepository::create($type, $name);
                return 'تمت إضافة التصنيف.';
            }

            /* ── Item-level update/delete (require a numeric id) ──────── */

            $id = filter_var(
                $input['id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($id === false) {
                throw new InvalidArgumentException('رقم التصنيف غير صحيح.');
            }

            if ($action === 'rename_category') {
                CategoryRepository::rename($id, $name);
                return 'تم حفظ اسم التصنيف.';
            }

            if (in_array($action, ['hide_category', 'show_category'], true)) {
                CategoryRepository::setVisibility('category', (string) $id, $action === 'hide_category');
                return 'تم تحديث ظهور التصنيف.';
            }

            if ($action === 'delete_category') {
                CategoryRepository::delete($id);
                return 'تم حذف التصنيف.';
            }

            return 'العملية المطلوبة غير معروفة.';

        } catch (InvalidArgumentException $error) {
            return $error->getMessage();
        } catch (PDOException $error) {
            $code = (int) ($error->errorInfo[1] ?? 0);

            if ($code === 1062) {
                return 'هذا الاسم موجود مسبقًا ضمن نفس النوع.';
            }

            if ($code === 1451) {
                return 'هذا التصنيف مرتبط بمنحة. أزل ارتباطه بها قبل حذفه.';
            }

            \report_failure($error);
            return 'تعذّر حفظ التغيير. حاول مرة ثانية.';
        }
    }
}
