<?php

declare(strict_types=1);

namespace App\Modules\Scholarships;

use App\Modules\Categories\CategoryRepository;

final class ScholarshipValidator
{
    public const LABELS = [
        'title'              => 'عنوان المنحة',
        'description'        => 'وصف المنحة',
        'provider'           => 'الجهة المانحة',
        'eligibility'        => 'شروط التقديم',
        'required_documents' => 'الأوراق المطلوبة',
        'application_steps'  => 'خطوات التقديم',
        'deadline'           => 'آخر موعد للتقديم',
        'application_url'    => 'رابط التقديم',
        'announcement_url'   => 'رابط الإعلان الرسمي',
    ];

    public static function validate(array $input): array
    {
        $fields = [];

        foreach (self::LABELS as $key => $label) {
            $value = $input[$key] ?? '';

            if (!is_string($value)) {
                throw new FieldValidationException("راجع حقل {$label}.", $key);
            }

            if (!preg_match('//u', $value)) {
                throw new FieldValidationException('النص غير صالح.', $key);
            }
            $fields[$key] = trim($value) === '' ? null : $value;
        }

        if ($fields['title'] === null) {
            throw new FieldValidationException('أدخل عنوان المنحة.', 'title');
        }

        if ($fields['description'] === null) {
            throw new FieldValidationException('أدخل وصف المنحة.', 'description');
        }

        foreach (['title', 'provider'] as $key) {
            if (preg_match('/\A.{0,255}\z/u', $fields[$key] ?? '') !== 1) {
                throw new FieldValidationException(
                    'الحد الأقصى للعنوان واسم الجهة 255 حرفًا.',
                    $key
                );
            }
        }

        foreach (['description', 'eligibility', 'required_documents', 'application_steps'] as $key) {
            if (strlen($fields[$key] ?? '') > 65535) {
                throw new FieldValidationException(
                    'النص طويل جدًا في حقل ' . self::LABELS[$key],
                    $key
                );
            }
        }

        foreach (['application_url', 'announcement_url'] as $key) {
            $url = $fields[$key];

            if ($url === null) {
                continue;
            }

            $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

            if (
                strlen($url) > 2048
                || filter_var($url, FILTER_VALIDATE_URL) === false
                || !in_array($scheme, ['http', 'https'], true)
            ) {
                throw new FieldValidationException(
                    'أدخل رابطًا صالحًا يبدأ بـ http:// أو https:// في حقل ' . self::LABELS[$key],
                    $key
                );
            }
        }

        $deadline = $fields['deadline'];

        if ($deadline !== null) {
            $validDate = preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $deadline, $parts)
                && (int) $parts[1] >= 1000
                && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);

            if (!$validDate) {
                throw new FieldValidationException('راجع تاريخ آخر موعد للتقديم.', 'deadline');
            }
        }

        $status = $input['status'] ?? '';
        $mode = $input['expiry_mode'] ?? '';

        if (!in_array($status, ['draft', 'published', 'archived'], true)) {
            throw new FieldValidationException('اختَر حالة صحيحة للمنحة.', 'status');
        }

        if (!in_array($mode, ['manual', 'automatic'], true)) {
            throw new FieldValidationException('اختَر طريقة الإخفاء.', 'expiry_mode');
        }

        if ($mode === 'automatic' && $deadline === null) {
            throw new FieldValidationException('الإخفاء التلقائي يحتاج إلى تحديد آخر موعد للتقديم.', 'deadline');
        }

        $fields['status'] = $status;
        $fields['expiry_mode'] = $mode;

        $selected = $input['category_ids'] ?? [];

        if (!is_array($selected)) {
            throw new FieldValidationException('راجع التصنيفات المختارة.', 'category_ids');
        }

        $categoryIds = [];

        foreach ($selected as $value) {
            $categoryId = filter_var(
                $value,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if ($categoryId === false) {
                throw new FieldValidationException('أحد التصنيفات غير صالح.', 'category_ids');
            }

            $categoryIds[$categoryId] = $categoryId;
        }

        $rawNewGroups = $input['new_groups'] ?? [];
        if (!is_array($rawNewGroups)) {
            throw new FieldValidationException('راجع التصنيفات الرئيسية المضافة.', 'category_ids');
        }
        $newGroups = [];
        foreach ($rawNewGroups as $tempKey => $rawGroupLabel) {
            if (!is_string($tempKey) || preg_match('/\Anewgrp_[a-z0-9_]{1,32}\z/', $tempKey) !== 1 || !is_string($rawGroupLabel)) {
                throw new FieldValidationException('راجع التصنيفات الرئيسية المضافة.', 'category_ids');
            }
            if (!preg_match('//u', $rawGroupLabel)) {
                throw new FieldValidationException('النص غير صالح في اسم التصنيف.', 'category_ids');
            }
            $groupLabel = preg_replace('/\s+/u', ' ', trim($rawGroupLabel)) ?? trim($rawGroupLabel);
            if ($groupLabel === '') {
                continue;
            }
            if (preg_match('/\A.{1,100}\z/u', $groupLabel) !== 1) {
                throw new FieldValidationException('الحد الأقصى لاسم التصنيف الرئيسي 100 حرف.', 'category_ids');
            }
            $newGroups[$tempKey] = $groupLabel;
        }

        $rawNewCategories = $input['new_categories'] ?? [];
        $rawNewText = $input['new_categories_text'] ?? [];
        if (!is_array($rawNewCategories) || !is_array($rawNewText)) {
            throw new FieldValidationException('راجع التصنيفات المكتوبة.', 'category_ids');
        }

        $allowedTypeKeys = array_unique(array_merge(
            array_keys(CategoryRepository::types()),
            array_keys($newGroups)
        ));

        $newCategories = [];
        foreach ($allowedTypeKeys as $type) {
            $chunks = [];
            $arrVal = $rawNewCategories[$type] ?? null;
            if (is_string($arrVal)) {
                $chunks[] = $arrVal;
            } elseif (is_array($arrVal)) {
                foreach ($arrVal as $item) {
                    if (!is_string($item)) {
                        throw new FieldValidationException('راجع التصنيفات المكتوبة.', 'category_ids');
                    }
                    $chunks[] = $item;
                }
            } elseif ($arrVal !== null) {
                throw new FieldValidationException('راجع التصنيفات المكتوبة.', 'category_ids');
            }

            $textVal = $rawNewText[$type] ?? null;
            if (is_string($textVal)) {
                $chunks[] = $textVal;
            } elseif ($textVal !== null) {
                throw new FieldValidationException('راجع التصنيفات المكتوبة.', 'category_ids');
            }

            foreach ($chunks as $rawText) {
                if (!preg_match('//u', $rawText)) {
                    throw new FieldValidationException('النص غير صالح في التصنيفات.', 'category_ids');
                }
                $parts = CategoryRepository::splitNames($rawText);
                foreach ($parts as $part) {
                    $name = preg_replace('/\s+/u', ' ', trim($part)) ?? trim($part);
                    if ($name === '') {
                        continue;
                    }
                    if (preg_match('/\A.{1,150}\z/u', $name) !== 1) {
                        throw new FieldValidationException(
                            'الحد الأقصى لاسم التصنيف الجديد 150 حرفًا.',
                            'category_ids'
                        );
                    }
                    $newCategories[$type][$name] = $name;
                }
            }
        }

        return [$fields, $categoryIds, array_map('array_values', $newCategories), $newGroups];
    }
}
