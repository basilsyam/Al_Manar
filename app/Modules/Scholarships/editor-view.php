<?php
if (!isset($escape, $groups, $categoryTypes, $appConfig, $today)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/card.php';

$rootDir = dirname(__DIR__, 3);
$statuses = [
    'draft'     => 'مسودة',
    'published' => 'منشورة',
    'archived'  => 'مؤرشفة',
];

$rawImagePath = $form['image_path'] ?? null;
$currentImage = (
    is_string($rawImagePath)
    && preg_match('~\Auploads/scholarships/[a-f0-9]{32}\.(?:jpg|png|webp)\z~', $rawImagePath)
    && is_file($rootDir . '/' . $rawImagePath)
) ? $rawImagePath : null;

$maxMb = round(((int) ($appConfig['max_image_bytes'] ?? 4194304)) / 1048576, 1);
$maxMpx = round(((int) ($appConfig['max_image_pixels'] ?? 6000000)) / 1000000, 1);

$postedNewCats = is_array($form['new_categories'] ?? null) ? $form['new_categories'] : [];
$postedNewText = is_array($form['new_categories_text'] ?? null) ? $form['new_categories_text'] : [];
$postedNewGroups = [];
if (is_array($form['new_groups'] ?? null)) {
    foreach ($form['new_groups'] as $tmpKey => $tmpLabel) {
        if (is_string($tmpKey) && preg_match('/\Anewgrp_[a-z0-9_]{1,32}\z/', $tmpKey) === 1 && is_string($tmpLabel) && trim($tmpLabel) !== '') {
            $postedNewGroups[$tmpKey] = trim($tmpLabel);
        }
    }
}
$editorCategoryTypes = $categoryTypes + $postedNewGroups;

$previewCats = ['country' => [], 'degree' => [], 'funding' => []];
foreach (['country', 'degree', 'funding'] as $type) {
    foreach ($groups[$type] ?? [] as $item) {
        if (in_array((int) $item['id'], $selected, true)) {
            $previewCats[$type][] = $item['name'];
        }
    }
    foreach ((array) ($postedNewCats[$type] ?? []) as $queued) {
        if (is_string($queued) && trim($queued) !== '' && !in_array(trim($queued), $previewCats[$type], true)) {
            $previewCats[$type][] = trim($queued);
        }
    }
    if (is_string($postedNewText[$type] ?? null)) {
        foreach (preg_split('/[,،]+/u', $postedNewText[$type]) ?: [] as $part) {
            $cleanPart = trim($part);
            if ($cleanPart !== '' && !in_array($cleanPart, $previewCats[$type], true)) {
                $previewCats[$type][] = $cleanPart;
            }
        }
    }
}

$previewDeadline = is_string($form['deadline'] ?? null) && trim($form['deadline']) !== ''
    ? trim($form['deadline'])
    : null;
$previewDeadlineMeta = almanar_deadline_meta($previewDeadline, $today);
$previewTitle = is_string($form['title'] ?? null) && trim($form['title']) !== ''
    ? trim($form['title'])
    : 'عنوان المنحة يظهر هنا';

$fieldError = static function (string $name) use ($error, $errorField, $escape): string {
    if ($error === '' || $errorField !== $name) {
        return '';
    }
    return '<p class="field-error" id="error-' . $escape($name) . '" role="alert">' . $escape($error) . '</p>';
};

$fieldAria = static function (string $name) use ($error, $errorField, $escape): string {
    if ($error === '' || $errorField !== $name) {
        return '';
    }
    return ' aria-invalid="true" aria-describedby="error-' . $escape($name) . '"';
};

$selectedExpiry = ($form['expiry_mode'] ?? 'manual') === 'automatic' ? 'automatic' : 'manual';
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $id === null ? 'إضافة منحة' : 'تعديل المنحة' ?> | المنار</title>
    <link rel="icon" href="<?= $escape(almanar_asset('assets/images/almanar-logo.jpeg')) ?>">
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/fonts/cairo.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/fonts/heritage.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/css/card.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/css/select.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/css/admin.css')) ?>">
</head>
<body data-base-path="<?= $escape(almanar_base_path()) ?>">
<?php require $rootDir . '/includes/admin-header.php'; ?>
<main class="admin-wrap">
    <header class="admin-top">
        <div class="admin-top-bar">
            <a class="admin-back" href="<?= $escape(almanar_admin_url('dashboard')) ?>">→ العودة إلى لوحة التحكم</a>
            <?php if ($id !== null && $currentStatus === 'published'): ?>
                <a class="btn-secondary" href="<?= $escape(almanar_url('/scholarship/' . $id)) ?>">معاينة صفحة الطالب</a>
            <?php endif; ?>
        </div>
        <div class="admin-title-row">
            <h1><?= $id === null ? 'إضافة منحة جديدة' : 'تعديل المنحة' ?></h1>
            <?php if ($id !== null): ?>
                <span class="admin-status-pill is-<?= $escape($currentStatus) ?>">
                    الحالة الحالية: <?= $escape($statuses[$currentStatus] ?? $currentStatus) ?>
                </span>
            <?php endif; ?>
        </div>
        <?php if ($id !== null && !empty($form['published_at'])): ?>
            <p class="admin-note">تاريخ النشر الأول (UTC): <span dir="ltr"><?= $escape($form['published_at']) ?></span></p>
        <?php endif; ?>
    </header>
    <div id="admin-offline-sync" class="admin-sync-region" aria-live="polite" hidden></div>

    <?php if ($error !== ''): ?>
        <div class="admin-alert" role="alert">
            <strong>تعذّر الحفظ:</strong> <?= $escape($error) ?>
        </div>
    <?php endif; ?>

    <nav class="editor-nav" aria-label="أقسام محرر المنحة">
        <a href="#sec-basic">المعلومات</a>
        <a href="#sec-image">الصورة</a>
        <a href="#sec-categories">التصنيفات</a>
        <a href="#sec-details">التفاصيل</a>
        <a href="#sec-timing-links">الموعد والروابط</a>
        <a href="#sec-preview">المعاينة والنشر</a>
    </nav>
    <form method="post" enctype="multipart/form-data" class="editor-form" data-today="<?= $escape($today) ?>">
        <input type="hidden" name="csrf" value="<?= $escape($_SESSION['csrf']) ?>">
        <?php if ($id === null): ?>
            <input type="hidden" name="request_key" value="<?= $escape(is_string($form['request_key'] ?? null) && preg_match('/\A[a-f0-9]{32}\z/', $form['request_key']) ? $form['request_key'] : bin2hex(random_bytes(16))) ?>">
        <?php endif; ?>
        <input type="hidden" name="status" value="<?= $escape($currentStatus) ?>">

        <div class="editor-main">
        <!-- أ. المعلومات الأساسية -->
        <section class="form-card" aria-labelledby="sec-basic">
            <h2 id="sec-basic">أ. المعلومات الأساسية</h2>

            <div class="two-col">
                <div class="field-group<?= $errorField === 'title' ? ' has-error' : '' ?>">
                    <label for="title">عنوان المنحة <span class="req">(مطلوب)</span></label>
                    <input
                        id="title"
                        name="title"
                        type="text"
                        maxlength="255"
                        value="<?= $escape($form['title'] ?? '') ?>"
                        required
                        <?= $fieldAria('title') ?>
                    >
                    <p class="field-hint">مثال: منحة الحكومة البلجيكية للبكالوريوس</p>
                    <?= $fieldError('title') ?>
                </div>

                <div class="field-group<?= $errorField === 'provider' ? ' has-error' : '' ?>">
                    <label for="provider">الجهة المانحة <span class="opt">(اختياري)</span></label>
                    <input
                        id="provider"
                        name="provider"
                        type="text"
                        maxlength="255"
                        value="<?= $escape($form['provider'] ?? '') ?>"
                        <?= $fieldAria('provider') ?>
                    >
                    <p class="field-hint">مثال: هيئة التعاون البلجيكية (اختياري)</p>
                    <?= $fieldError('provider') ?>
                </div>
            </div>

            <div class="field-group<?= $errorField === 'description' ? ' has-error' : '' ?>">
                <label for="description">وصف المنحة <span class="req">(مطلوب)</span></label>
                <textarea
                    id="description"
                    name="description"
                    rows="2"
                    required
                    <?= $fieldAria('description') ?>
                ><?= $escape($form['description'] ?? '') ?></textarea>
                <p class="field-hint">قدّم نبذة واضحة عن المنحة والتمويل والفرصة الدراسية بالعربية.</p>
                <?= $fieldError('description') ?>
            </div>
        </section>

        <!-- ب. صورة البطاقة -->
        <section class="form-card" aria-labelledby="sec-image">
            <h2 id="sec-image">ب. صورة البطاقة</h2>

            <div class="two-col">
                <div class="field-group<?= $errorField === 'image' ? ' has-error' : '' ?>">
                    <label for="image">اختر صورة الغلاف <span class="opt">(اختياري)</span></label>
                    <input
                        id="image"
                        name="image"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        <?= $fieldAria('image') ?>
                    >
                    <p class="field-hint">
                        هذه الصورة تظهر أعلى بطاقة المنحة. الصيغ المسموحة: JPEG أو PNG أو WebP، بحد أقصى <?= $escape($maxMb) ?> ميغابايت و<?= $escape($maxMpx) ?> ملايين بكسل.
                    </p>
                    <?= $fieldError('image') ?>
                </div>

                <div class="image-preview-box">
                    <p class="preview-caption" data-image-caption>
                        <?= $currentImage !== null ? 'الصورة الحالية (تبقى محفوظة إذا لم تختر بديلًا):' : 'معاينة صورة البطاقة (نسبة أفقية 2:1):' ?>
                    </p>
                    <div class="card-media admin-image-frame">
                        <img
                            src="<?= $currentImage !== null ? $escape(almanar_asset($currentImage)) : '' ?>"
                            width="800"
                            height="400"
                            alt="معاينة صورة المنحة"
                            data-image-upload-preview
                            <?= $currentImage !== null ? '' : 'hidden' ?>
                        >
                        <div class="card-placeholder" data-image-upload-placeholder <?= $currentImage !== null ? 'hidden' : '' ?> aria-hidden="true">
                            <svg viewBox="0 0 400 200" width="400" height="200" focusable="false">
                                <rect width="400" height="200" fill="#efe3c8"/>
                                <path d="M140 200V95c0-33.1 26.9-60 60-60s60 26.9 60 60v105" fill="none" stroke="#c8b38a" stroke-width="4"/>
                                <path d="M168 200v-96c0-17.7 14.3-32 32-32s32 14.3 32 32v96" fill="#e5d4b0"/>
                                <circle cx="200" cy="100" r="14" fill="#34451d" opacity="0.22"/>
                            </svg>
                            <span>بدون صورة — سيظهر البديل الافتراضي</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ج. تصنيفات المنحة -->
        <section class="form-card<?= $errorField === 'category_ids' ? ' has-error' : '' ?>" aria-labelledby="sec-categories">
            <h2 id="sec-categories">ج. تصنيفات المنحة</h2>
            <p class="field-hint">اختر من التصنيفات الموجودة، أو أضف خيارات جديدة داخل أي قسم، أو أنشئ تصنيفًا رئيسيًا جديدًا بالكامل (مثل: مميزات إضافية).</p>
            <?= $fieldError('category_ids') ?>

            <?php
            $catPlaceholders = [
                'country'   => 'أضف دولة (مثال: فرنسا، إسبانيا)',
                'degree'    => 'أضف درجة (مثال: دبلوم، زمالة)',
                'funding'   => 'أضف تمويلًا (مثال: منحة جزئية)',
                'specialty' => 'أضف تخصصًا (مثال: ذكاء اصطناعي)',
            ];
            ?>

            <div class="category-groups" data-category-groups>
                <?php foreach ($editorCategoryTypes as $type => $typeLabel): ?>
                    <?php
                    $items = $groups[$type] ?? [];
                    $queuedItems = array_filter((array) ($postedNewCats[$type] ?? []), 'is_string');
                    $typedValue = is_string($postedNewText[$type] ?? null) ? $postedNewText[$type] : '';
                    $isPostedDynamicGroup = isset($postedNewGroups[$type]);
                    $placeholder = $catPlaceholders[$type] ?? ('أضف عناصر داخل ' . $typeLabel . '...');
                    ?>
                    <fieldset class="category-fieldset<?= $isPostedDynamicGroup ? ' is-new-group' : '' ?><?= !empty($groupVisibility[$type]) ? ' is-hidden-item' : '' ?>" data-category-fieldset="<?= $escape($type) ?>"<?= $isPostedDynamicGroup ? ' data-dynamic-group="1"' : '' ?>>
                        <div class="fieldset-legend-row">
                            <legend><?= $escape($typeLabel) ?></legend>
                            <?php if (!$isPostedDynamicGroup): ?>
                                <div class="group-manage-bar" data-group-manage="<?= $escape($type) ?>">
                                    <input
                                        type="text"
                                        class="group-rename-input"
                                        value="<?= $escape($typeLabel) ?>"
                                        maxlength="100"
                                        aria-label="تعديل اسم التصنيف الرئيسي"
                                        data-group-rename-input="<?= $escape($type) ?>"
                                    >
                                    <button
                                        type="button"
                                        class="btn-chip-add btn-group-rename"
                                        data-rename-group-btn="<?= $escape($type) ?>"
                                        title="حفظ اسم التصنيف الرئيسي"
                                    >حفظ</button>
                                    <button type="button" class="btn-secondary"
                                        data-visibility-group="<?= $escape($type) ?>"
                                        data-hidden="<?= !empty($groupVisibility[$type]) ? '1' : '0' ?>"><?= !empty($groupVisibility[$type]) ? 'إظهار' : 'إخفاء' ?></button>
                                    <button
                                        type="button"
                                        class="btn-group-delete"
                                        data-delete-group-slug="<?= $escape($type) ?>"
                                        data-group-label="<?= $escape($typeLabel) ?>"
                                        title="حذف التصنيف الرئيسي «<?= $escape($typeLabel) ?>»"
                                    >حذف النوع</button>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php if ($isPostedDynamicGroup): ?>
                            <input type="hidden" name="new_groups[<?= $escape($type) ?>]" value="<?= $escape($typeLabel) ?>">
                        <?php endif; ?>

                        <div class="checkbox-grid" data-category-grid="<?= $escape($type) ?>">
                            <?php foreach ($items as $item): ?>
                                <?php $categoryId = (int) $item['id']; ?>
                                <div class="category-item <?= !empty($item['is_hidden']) ? 'is-hidden-item' : '' ?>">
                                <label class="check-chip">
                                    <input
                                        type="checkbox"
                                        name="category_ids[]"
                                        value="<?= $categoryId ?>"
                                        data-category-type="<?= $escape($type) ?>"
                                        data-category-name="<?= $escape($item['name']) ?>"
                                        <?= in_array($categoryId, $selected, true) ? 'checked' : '' ?>
                                    >
                                    <span><?= $escape($item['name']) ?></span>
                                </label>
                                    <button type="button" class="category-action" data-rename-category-id="<?= $categoryId ?>" data-category-name="<?= $escape($item['name']) ?>">تعديل</button>
                                    <button type="button" class="category-action" data-visibility-category="<?= $categoryId ?>" data-hidden="<?= !empty($item['is_hidden']) ? '1' : '0' ?>"><?= !empty($item['is_hidden']) ? 'إظهار' : 'إخفاء' ?></button>
                                    <button
                                        type="button"
                                        class="chip-delete-btn"
                                        data-delete-category-id="<?= $categoryId ?>"
                                        data-category-name="<?= $escape($item['name']) ?>"
                                        title="حذف «<?= $escape($item['name']) ?>»"
                                        aria-label="حذف «<?= $escape($item['name']) ?>»"
                                    >حذف</button>
                                </div>
                            <?php endforeach; ?>

                            <?php foreach ($queuedItems as $queuedName): ?>
                                <?php $cleanQueued = trim($queuedName); ?>
                                <?php if ($cleanQueued !== ''): ?>
                                    <label class="check-chip">
                                        <input
                                            type="checkbox"
                                            name="new_categories[<?= $escape($type) ?>][]"
                                            value="<?= $escape($cleanQueued) ?>"
                                            data-category-type="<?= $escape($type) ?>"
                                            data-category-name="<?= $escape($cleanQueued) ?>"
                                            checked
                                        >
                                        <span><?= $escape($cleanQueued) ?></span>
                                    </label>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>

                        <div class="category-add-row">
                            <label class="sr-only" for="new-cat-<?= $escape($type) ?>">إضافة <?= $escape($typeLabel) ?></label>
                            <input
                                id="new-cat-<?= $escape($type) ?>"
                                name="new_categories_text[<?= $escape($type) ?>]"
                                type="text"
                                maxlength="150"
                                list="datalist-<?= $escape($type) ?>"
                                placeholder="<?= $escape($placeholder) ?>"
                                value="<?= $escape($typedValue) ?>"
                                data-new-category-input="<?= $escape($type) ?>"
                            >
                            <button
                                class="btn-chip-add"
                                type="button"
                                data-add-category-btn="<?= $escape($type) ?>"
                            >إضافة</button>
                            <datalist id="datalist-<?= $escape($type) ?>">
                                <?php foreach ($items as $item): ?>
                                    <option value="<?= $escape($item['name']) ?>">
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                    </fieldset>
                <?php endforeach; ?>
            </div>

            <div class="group-add-bar">
                <label class="sr-only" for="new-group-label">اسم التصنيف الرئيسي الجديد</label>
                <input
                    id="new-group-label"
                    type="text"
                    maxlength="100"
                    placeholder="إضافة تصنيف رئيسي جديد (مثال: مميزات إضافية، لغة الدراسة)"
                    data-new-group-input
                >
                <button
                    class="btn-chip-add"
                    type="button"
                    data-add-group-btn
                >+ إضافة تصنيف جديد</button>
            </div>
        </section>

        <!-- د. تفاصيل التقديم -->
        <section class="form-card" aria-labelledby="sec-details">
            <h2 id="sec-details">د. تفاصيل التقديم</h2>

            <div class="three-col">
                <div class="field-group<?= $errorField === 'eligibility' ? ' has-error' : '' ?>">
                    <label for="eligibility">شروط التقديم <span class="opt">(اختياري)</span></label>
                    <textarea
                        id="eligibility"
                        name="eligibility"
                        rows="2"
                        <?= $fieldAria('eligibility') ?>
                    ><?= $escape($form['eligibility'] ?? '') ?></textarea>
                    <p class="field-hint">الجنسية، المعدل، العمر، أو اللغة.</p>
                    <?= $fieldError('eligibility') ?>
                </div>

                <div class="field-group<?= $errorField === 'required_documents' ? ' has-error' : '' ?>">
                    <label for="required_documents">الأوراق المطلوبة <span class="opt">(اختياري)</span></label>
                    <textarea
                        id="required_documents"
                        name="required_documents"
                        rows="2"
                        <?= $fieldAria('required_documents') ?>
                    ><?= $escape($form['required_documents'] ?? '') ?></textarea>
                    <p class="field-hint">جواز السفر، كشف الدرجات، التوصيات.</p>
                    <?= $fieldError('required_documents') ?>
                </div>

                <div class="field-group<?= $errorField === 'application_steps' ? ' has-error' : '' ?>">
                    <label for="application_steps">خطوات التقديم <span class="opt">(اختياري)</span></label>
                    <textarea
                        id="application_steps"
                        name="application_steps"
                        rows="2"
                        <?= $fieldAria('application_steps') ?>
                    ><?= $escape($form['application_steps'] ?? '') ?></textarea>
                    <p class="field-hint">الخطوات بالترتيب حتى الإرسال.</p>
                    <?= $fieldError('application_steps') ?>
                </div>
            </div>
        </section>

        <!-- هـ. الموعد والروابط -->
        <section class="form-card" aria-labelledby="sec-timing-links">
            <h2 id="sec-timing-links">هـ. الموعد والروابط</h2>

            <div class="two-col">
                <div class="field-group<?= $errorField === 'deadline' ? ' has-error' : '' ?>">
                    <label for="deadline">
                        آخر موعد للتقديم
                        <span class="opt" data-deadline-badge>
                            <?= $selectedExpiry === 'automatic' ? '(مطلوب مع الإخفاء التلقائي)' : '(اختياري مع الإخفاء اليدوي)' ?>
                        </span>
                    </label>
                    <input
                        id="deadline"
                        name="deadline"
                        type="date"
                        dir="ltr"
                        value="<?= $escape($form['deadline'] ?? '') ?>"
                        <?= $selectedExpiry === 'automatic' ? 'required' : '' ?>
                        <?= $fieldAria('deadline') ?>
                    >
                    <?= $fieldError('deadline') ?>
                </div>

                <div class="field-group<?= $errorField === 'expiry_mode' ? ' has-error' : '' ?>">
                    <label for="expiry_mode">طريقة الإخفاء</label>
                    <select id="expiry_mode" name="expiry_mode" <?= $fieldAria('expiry_mode') ?>>
                        <option value="manual" <?= $selectedExpiry === 'manual' ? 'selected' : '' ?>>يدوي</option>
                        <option value="automatic" <?= $selectedExpiry === 'automatic' ? 'selected' : '' ?>>تلقائي بعد الموعد</option>
                    </select>
                    <p class="field-hint" data-expiry-hint>
                        <?= $selectedExpiry === 'automatic'
                            ? 'التاريخ مطلوب: تبقى المنحة ظاهرة طوال يوم الموعد وتختفي تلقائيًا في اليوم التالي.'
                            : 'عند اختيار «يدوي» يمكن ترك التاريخ فارغًا، وتبقى المنحة ظاهرة حتى تؤرشفها يدويًا.' ?>
                    </p>
                    <?= $fieldError('expiry_mode') ?>
                </div>
            </div>

            <div class="two-col">
                <div class="field-group<?= $errorField === 'application_url' ? ' has-error' : '' ?>">
                    <label for="application_url">رابط التقديم <span class="opt">(اختياري)</span></label>
                    <input
                        id="application_url"
                        name="application_url"
                        type="url"
                        dir="ltr"
                        placeholder="https://example.org/apply"
                        value="<?= $escape($form['application_url'] ?? '') ?>"
                        <?= $fieldAria('application_url') ?>
                    >
                    <p class="field-hint">اختياري — يظهر للطالب كزر <strong>«قدّم الآن»</strong> في صفحة التفاصيل.</p>
                    <?= $fieldError('application_url') ?>
                </div>

                <div class="field-group<?= $errorField === 'announcement_url' ? ' has-error' : '' ?>">
                    <label for="announcement_url">رابط الإعلان الرسمي <span class="opt">(اختياري)</span></label>
                    <input
                        id="announcement_url"
                        name="announcement_url"
                        type="url"
                        dir="ltr"
                        placeholder="https://example.org/announcement"
                        value="<?= $escape($form['announcement_url'] ?? '') ?>"
                        <?= $fieldAria('announcement_url') ?>
                    >
                    <p class="field-hint">اختياري — يظهر للطالب كزر <strong>«الإعلان الرسمي»</strong> في صفحة التفاصيل.</p>
                    <?= $fieldError('announcement_url') ?>
                </div>
            </div>
        </section>

        </div>

        <!-- و. المعاينة والنشر -->
        <aside class="editor-side">
        <section class="form-card" aria-labelledby="sec-preview">
            <h2 id="sec-preview">و. المعاينة والنشر</h2>
            <p class="field-hint">معاينة صغيرة تستخدم نفس بطاقة الطالب (المعاينة لا تنشر المنحة).</p>

            <div class="preview-stage">
                <?php
                almanar_render_scholarship_card([
                    'title'            => $previewTitle,
                    'image_path'       => $currentImage !== null ? almanar_asset($currentImage) : null,
                    'countries'        => $previewCats['country'],
                    'degrees'          => $previewCats['degree'],
                    'fundings'         => $previewCats['funding'],
                    'deadline_text'    => $previewDeadlineMeta['text'],
                    'deadline_expired' => $previewDeadlineMeta['expired'],
                ], $escape, true);
                ?>
            </div>

            <div class="publish-actions">
                <?php if ($id === null): ?>
                    <button class="btn-primary" type="submit" name="submit_action" value="publish">نشر المنحة</button>
                    <button class="btn-secondary" type="submit" name="submit_action" value="draft">حفظ كمسودة</button>
                <?php elseif ($currentStatus === 'published'): ?>
                    <button class="btn-primary" type="submit" name="submit_action" value="save">حفظ التعديلات</button>
                    <button class="btn-secondary" type="submit" name="submit_action" value="archive">أرشفة المنحة</button>
                    <button class="btn-ghost" type="submit" name="submit_action" value="draft">تحويل إلى مسودة</button>
                <?php elseif ($currentStatus === 'archived'): ?>
                    <button class="btn-primary" type="submit" name="submit_action" value="restore">استعادة ونشر المنحة</button>
                    <button class="btn-secondary" type="submit" name="submit_action" value="save">حفظ في الأرشيف</button>
                    <button class="btn-ghost" type="submit" name="submit_action" value="draft">تحويل إلى مسودة</button>
                <?php else: ?>
                    <button class="btn-primary" type="submit" name="submit_action" value="publish">نشر المنحة</button>
                    <button class="btn-secondary" type="submit" name="submit_action" value="draft">حفظ كمسودة</button>
                    <button class="btn-ghost" type="submit" name="submit_action" value="archive">أرشفة المنحة</button>
                <?php endif; ?>
            </div>
        </section>
        </aside>
    </form>

    <?php if ($id !== null): ?>
        <section class="form-card danger-card" aria-labelledby="sec-delete">
            <h2 id="sec-delete">حذف المنحة</h2>
            <form method="post" class="delete-form">
                <input type="hidden" name="csrf" value="<?= $escape($_SESSION['csrf']) ?>">
                <label class="delete-check">
                    <input type="checkbox" name="confirm_delete" value="yes" required>
                    <span>أؤكد حذف هذه المنحة نهائيًا</span>
                </label>
                <?= $fieldError('confirm_delete') ?>
                <button class="btn-danger" type="submit" name="delete" value="yes">حذف المنحة</button>
            </form>
        </section>
    <?php endif; ?>
</main>
<script src="<?= $escape(almanar_asset('assets/js/almanar-select.js')) ?>" defer></script>
<script src="<?= $escape(almanar_asset('assets/js/admin.js')) ?>" defer></script>
</body>
</html>
