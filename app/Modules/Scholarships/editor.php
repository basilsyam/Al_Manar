<?php

declare(strict_types=1);

use App\Modules\Auth\Auth;
use App\Modules\Categories\CategoryRepository;
use App\Modules\Scholarships\FieldValidationException;
use App\Modules\Scholarships\ScholarshipRepository;
use App\Modules\Scholarships\ScholarshipService;
use App\Modules\Scholarships\ScholarshipValidator;

if (!isset($page, $method) || !Auth::isLoggedIn()) {
    http_response_code(403);
    exit;
}

$id = null;
$error = '';
$errorField = '';

$form = [
    'status'       => 'draft',
    'expiry_mode'  => 'manual',
    'category_ids' => [],
    'image_path'   => null,
    'published_at' => null,
];

if ($page === 'scholarship-edit') {
    $id = filter_var(
        $_GET['id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    $form = $id ? ScholarshipRepository::find($id) : null;

    if ($form === null) {
        http_response_code(404);
        exit('المنحة غير موجودة.');
    }
}

$existing = $form;
$currentStatus = (string) ($existing['status'] ?? 'draft');

if ($method === 'POST') {
    $form = $_POST;

    try {
        if (isset($form['delete'])) {
            if ($id === null || ($form['confirm_delete'] ?? '') !== 'yes') {
                throw new FieldValidationException('أكّد حذف المنحة أولًا.', 'confirm_delete');
            }
            ScholarshipService::delete($id);
            \App\Modules\Scholarships\PublicLandingData::invalidate();
            $_SESSION['scholarship_message'] = 'تم حذف المنحة.';
            header('Location: ' . almanar_admin_url('dashboard'), true, 303);
            exit;
        }

        $submitAction = $form['submit_action'] ?? null;
        if (is_string($submitAction)) {
            $form['status'] = match ($submitAction) {
                'draft'              => 'draft',
                'publish', 'restore' => 'published',
                'archive'            => 'archived',
                'save'               => ($id !== null ? $currentStatus : ($form['status'] ?? 'draft')),
                default              => (string) ($form['status'] ?? ''),
            };
        }

        if (($form['status'] ?? '') === 'published'
            && ($form['expiry_mode'] ?? '') === 'automatic'
            && is_string($form['deadline'] ?? null)
            && $form['deadline'] !== ''
            && $form['deadline'] < (new DateTimeImmutable('now', new DateTimeZone('Asia/Hebron')))->format('Y-m-d')) {
            throw new FieldValidationException('لتنشر المنحة، حدّث موعدها أو اختر الإخفاء اليدوي.', 'deadline');
        }

        ScholarshipService::save($id, $form, $_FILES['image'] ?? null);
        \App\Modules\Scholarships\PublicLandingData::invalidate();

        $savedStatus = (string) ($form['status'] ?? 'draft');
        $_SESSION['scholarship_message'] = match ($savedStatus) {
            'draft'     => 'تم حفظ المسودة.',
            'archived'  => 'تمت أرشفة المنحة.',
            'published' => ($id !== null && $currentStatus === 'published')
                ? 'تم حفظ التعديلات.'
                : 'تم نشر المنحة.',
            default     => 'تم حفظ المنحة.',
        };

        header('Location: ' . almanar_admin_url('dashboard'), true, 303);
        exit;
    } catch (FieldValidationException $exception) {
        $error = $exception->getMessage();
        $errorField = $exception->field();
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        report_failure($exception);

        if ((int) ($exception->errorInfo[1] ?? 0) === 1452) {
            $error = 'أحد التصنيفات لم يعد موجودًا. راجع الاختيارات واحفظ مرة ثانية.';
            $errorField = 'category_ids';
        } else {
            $error = 'تعذّر حفظ المنحة. حاول مرة ثانية.';
        }
    }

    // الحفاظ على مسار الصورة الحالية وتاريخ النشر الأصلي عند تعذر الحفظ.
    $form['image_path'] = $existing['image_path'] ?? null;
    $form['published_at'] = $existing['published_at'] ?? null;
}

$groups = [];
foreach (CategoryRepository::all() as $category) {
    $groups[$category['category_type']][] = $category;
}

$categoryTypes = CategoryRepository::types();
$groupVisibility = CategoryRepository::groupVisibility();
$fieldLabels = ScholarshipValidator::LABELS;
$appConfig = require dirname(__DIR__, 3) . '/config/app.php';
$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Hebron')))->format('Y-m-d');

$selected = array_filter((array) ($form['category_ids'] ?? []), 'is_scalar');
$selected = array_map('intval', $selected);

$escape = static function ($value): string {
    return htmlspecialchars(
        is_scalar($value) ? (string) $value : '',
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
};

require __DIR__ . '/editor-view.php';
