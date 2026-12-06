<?php

if (!isset($page, $today, $categoryTypes)) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/card.php';

$escape = static fn($value): string => htmlspecialchars(
    (string) $value,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);

$rootDir = dirname(__DIR__, 3);
$isDetail = $page === 'scholarship';
$contact = require $rootDir . '/config/about.php';
$title = $isDetail ? $scholarship['title'] : 'المنح الدراسية';

$validImagePath = static function (?string $path) use ($rootDir): ?string {
    if (!is_string($path) || $path === '') {
        return null;
    }
    if (!preg_match('~\Auploads/scholarships/[a-f0-9]{32}\.(?:jpg|png|webp)\z~', $path)) {
        return null;
    }
    return is_file($rootDir . '/' . $path) ? $path : null;
};

$scheme = almanar_is_https() ? 'https' : 'http';
$rawHost = is_string($_SERVER['HTTP_HOST'] ?? null) ? $_SERVER['HTTP_HOST'] : '127.0.0.1';
$safeHost = preg_match('/\A[a-zA-Z0-9.\-:\[\]]+\z/', $rawHost) ? $rawHost : '127.0.0.1';
$baseOrigin = $scheme . '://' . $safeHost;

$detailImage = $isDetail ? $validImagePath($scholarship['image_path'] ?? null) : null;
$ogUrl = $isDetail
    ? $baseOrigin . almanar_url('/scholarship/' . (int) $scholarship['id'])
    : $baseOrigin . almanar_url('/');
$ogImage = $baseOrigin . almanar_asset($detailImage ?? 'assets/images/almanar-logo.jpeg');
$ogDescription = 'منصة المنار — نجمع لك المنح الحكومية للطلبة الفلسطينيين مع الشروط والمواعيد وروابط التقديم الرسمية.';
if ($isDetail) {
    $cleanDesc = preg_replace('/\s+/u', ' ', trim((string) ($scholarship['description'] ?? ''))) ?? '';
    if ($cleanDesc !== '') {
        $ogDescription = mb_substr($cleanDesc, 0, 160, 'UTF-8') . (mb_strlen($cleanDesc, 'UTF-8') > 160 ? '...' : '');
    }
}

if (!$isDetail) {
    header('Vary: X-Requested-With');
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'almanar-results') {
        header('Content-Type: text/html; charset=UTF-8');
        require __DIR__ . '/list-results.php';
        exit;
    }
}

?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $escape($title) ?> | المنار</title>
    <link rel="canonical" href="<?= $escape($ogUrl) ?>">
    <?php require $rootDir . '/includes/pwa-head.php'; ?>
    <meta name="description" content="<?= $escape($ogDescription) ?>">
    <meta property="og:type" content="<?= $isDetail ? 'article' : 'website' ?>">
    <meta property="og:site_name" content="المنار">
    <meta property="og:locale" content="ar_AR">
    <meta property="og:title" content="<?= $escape($title) ?> | المنار">
    <meta property="og:description" content="<?= $escape($ogDescription) ?>">
    <meta property="og:url" content="<?= $escape($ogUrl) ?>">
    <meta property="og:image" content="<?= $escape($ogImage) ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= $escape($title) ?> | المنار">
    <meta name="twitter:description" content="<?= $escape($ogDescription) ?>">
    <meta name="twitter:image" content="<?= $escape($ogImage) ?>">
    <link rel="preload" as="font" type="font/ttf" href="<?= $escape(almanar_asset('assets/fonts/cairo-400.ttf')) ?>" crossorigin>
    <link rel="preload" as="font" type="font/woff2" href="<?= $escape(almanar_asset('assets/fonts/el-messiri-arabic-700.woff2')) ?>" crossorigin>
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/fonts/cairo.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/fonts/heritage.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/css/card.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/css/select.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/css/style.css')) ?>">
</head>
<body data-base-path="<?= $escape(almanar_base_path()) ?>">
<?php require $rootDir . '/includes/header.php'; ?>

<main id="main-content" class="<?= $isDetail ? 'detail wrap' : '' ?>">
<?php if ($isDetail): ?>
    <?php
    $deadlineMeta = almanar_deadline_meta($scholarship['deadline'], $today);
    $groupedCats = [];
    foreach ($scholarship['categories'] as $category) {
        $groupedCats[$category['category_type']][] = $category['name'];
    }

    $links = [
        'application_url'  => ['label' => 'قدّم الآن', 'class' => 'btn'],
        'announcement_url' => ['label' => 'الإعلان الرسمي', 'class' => 'btn btn-outline'],
    ];
    $renderedActions = [];
    foreach ($links as $key => $meta) {
        $url = (string) ($scholarship[$key] ?? '');
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (filter_var($url, FILTER_VALIDATE_URL) && in_array($scheme, ['https', 'http'], true)) {
            $renderedActions[] = ['url' => $url, 'label' => $meta['label'], 'class' => $meta['class']];
        }
    }
    $whatsappShareText = $scholarship['title'] . "\n" . $ogUrl;
    $whatsappShareHref = 'https://wa.me/?text=' . rawurlencode($whatsappShareText);
    ?>

    <p class="back-wrap">
        <a class="back-link" href="<?= $escape($backToResultsUrl) ?>">العودة إلى نتائج البحث</a>
    </p>

    <article class="detail-card" data-categories="<?= $escape(json_encode($groupedCats, JSON_UNESCAPED_UNICODE)) ?>" data-share-url="<?= $escape($ogUrl) ?>" data-deadline="<?= $escape($scholarship['deadline'] ?? '') ?>">
        <div class="detail-hero-grid<?= $detailImage !== null ? ' has-media' : '' ?>">
            <?php if ($detailImage !== null): ?>
                <div class="detail-media">
                    <img
                        src="<?= $escape(almanar_asset($detailImage)) ?>"
                        width="1200"
                        height="600"
                        alt="<?= $escape($scholarship['title']) ?>"
                    >
                </div>
            <?php endif; ?>

            <header class="detail-head">
                <div class="detail-title-row">
                    <?php if ($detailImage === null): ?>
                        <img class="detail-mini-logo" src="<?= $escape(almanar_asset('assets/images/almanar-logo.jpeg')) ?>" width="36" height="36" alt="">
                    <?php endif; ?>
                    <h1><?= $escape($scholarship['title']) ?></h1>
                </div>

                <?php if (!empty($scholarship['provider'])): ?>
                    <p class="detail-provider">الجهة المانحة: <strong><?= $escape($scholarship['provider']) ?></strong></p>
                <?php endif; ?>

                <div class="detail-top-bar">
                    <span class="detail-deadline-text<?= $deadlineMeta['expired'] ? ' is-expired' : '' ?>">
                        <svg class="deadline-icon" viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                            <line x1="16" y1="2" x2="16" y2="6"/>
                            <line x1="8" y1="2" x2="8" y2="6"/>
                            <line x1="3" y1="10" x2="21" y2="10"/>
                        </svg>
                        <span><?= $escape($deadlineMeta['text']) ?></span>
                    </span>

                    <?php if ($renderedActions !== []): ?>
                        <div class="detail-top-actions">
                            <?php foreach ($renderedActions as $action): ?>
                                <a class="<?= $escape($action['class']) ?>" href="<?= $escape($action['url']) ?>" target="_blank" rel="noopener noreferrer">
                                    <?= $escape($action['label']) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </header>
        </div>

        <?php if ($groupedCats !== []): ?>
            <dl class="detail-tags">
                <?php foreach (array_keys($categoryTypes) as $type): ?>
                    <?php if (!empty($groupedCats[$type])): ?>
                        <div class="detail-tag-group">
                            <dt><?= $escape($categoryTypes[$type]) ?></dt>
                            <dd>
                                <?php foreach ($groupedCats[$type] as $name): ?>
                                    <span class="detail-pill<?= $type === 'funding' ? ' is-funding' : '' ?>"><?= $escape($name) ?></span>
                                <?php endforeach; ?>
                            </dd>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>

        <div class="detail-sections">
            <?php if (trim((string) $scholarship['description']) !== ''): ?>
                <section class="detail-section" id="description">
                    <h2>عن المنحة</h2>
                    <div class="detail-prose"><?= nl2br($escape($scholarship['description'])) ?></div>
                </section>
            <?php endif; ?>

            <?php
            $accordionSections = [
                'eligibility'        => 'شروط التقديم',
                'required_documents' => 'الأوراق المطلوبة',
                'application_steps'  => 'خطوات التقديم',
            ];
            ?>
            <?php foreach ($accordionSections as $key => $label): ?>
                <?php if (trim((string) $scholarship[$key]) !== ''): ?>
                    <details class="detail-accordion" id="<?= $escape($key) ?>">
                        <summary class="detail-summary"><?= $escape($label) ?></summary>
                        <div class="detail-prose detail-accordion-body"><?= nl2br($escape($scholarship[$key])) ?></div>
                    </details>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>

        <div class="detail-share-bar" id="share">
            <span class="detail-share-label">شارك المنحة:</span>
            <a class="btn btn-outline share-btn" href="<?= $escape($whatsappShareHref) ?>" target="_blank" rel="noopener noreferrer">
                مشاركة واتساب
            </a>
            <button type="button" class="btn btn-outline share-btn" data-copy-link="<?= $escape($ogUrl) ?>">
                نسخ الرابط
            </button>
        </div>
    </article>

<?php else: ?>

<section class="hero" id="intro">
<picture><source type="image/webp" srcset="<?= $escape(almanar_asset('assets/images/land-768.webp')) ?> 768w, <?= $escape(almanar_asset('assets/images/land-1440.webp')) ?> 1440w" sizes="(max-width: 47.99rem) 100vw, (max-width: 76rem) 58vw, 704px"><img src="<?= $escape(almanar_asset('assets/images/land.png')) ?>" width="1672" height="941" fetchpriority="high" decoding="async" alt="طالب يكتب في دفتره في ساحة جامعية"></picture>
<div class="wrap hero-inner"><div class="hero-copy"><h1>منح دراسية للطلبة الفلسطينيين</h1>
<p>نجمع لك المنح الحكومية من حول العالم، ونوضّح شروطها ومواعيدها بالعربي، لتصل إلى رابط التقديم الرسمي.</p><a class="btn" href="#scholarships">تصفّح المنح</a></div></div>
</section>
<section class="wrap results" id="scholarships">
<?php
$select = static function (string $type) use ($categoryTypes, $groups, $filters, $escape): void {
    ?>
    <label><?= $escape($categoryTypes[$type]) ?><select name="<?= $escape($type) ?>"><option value="">الكل</option>
    <?php foreach ($groups[$type] ?? [] as $item): ?><option value="<?= (int) $item['id'] ?>" <?= ($filters[$type] ?? null) === (int) $item['id'] ? 'selected' : '' ?>><?= $escape($item['name']) ?></option><?php endforeach; ?>
    </select></label>
    <?php
};
$specialtyTypes = array_keys(array_filter($categoryTypes, static fn(string $label): bool =>
    in_array($label, ['التخصص', 'التخصصات', 'التخصص الدراسي', 'التخصصات الدراسية'], true)));
$primaryTypes = array_unique(array_merge(['country', 'specialty'], $specialtyTypes, ['funding']));
$mainTypes = array_values(array_filter(
    $primaryTypes,
    static fn(string $type): bool => isset($categoryTypes[$type]) && ($type === 'specialty' || !empty($groups[$type]) || isset($filters[$type]))
));
$extraTypes = array_values(array_filter(
    array_diff(array_keys($categoryTypes), $primaryTypes),
    static fn(string $type): bool => !empty($groups[$type]) || isset($filters[$type])
));
?>
<?php if (empty($landingUnavailable)): ?>
<form method="get" action="<?= $escape(almanar_url('/scholarships')) ?>#scholarships" class="search">
<div class="fields"><label>بحث باسم المنحة<input name="q" type="search" maxlength="<?= max(20, (int) (almanar_app_config()['max_search_length'] ?? 150)) ?>" value="<?= $escape($search) ?>"></label><?php foreach ($mainTypes as $mainType) { $select($mainType); } ?>
<label>آخر موعد للتقديم<select name="deadline_order">
    <option value="">الأقرب أولًا</option>
    <option value="farthest" <?= $sort === 'farthest' ? 'selected' : '' ?>>الأبعد أولًا</option>
</select></label>
<button class="btn" type="submit">بحث</button></div>
<?php if ($extraTypes !== []): ?>
<details <?= array_intersect($extraTypes, array_keys($filters)) ? 'open' : '' ?>><summary>فلاتر إضافية</summary><div class="extra"><?php foreach ($extraTypes as $extraType) { $select($extraType); } ?></div></details>
<?php endif; ?>
</form>
<?php endif; ?>

<div id="scholarships-results" aria-live="polite">
    <?php require __DIR__ . '/list-results.php'; ?>
</div>

</section>
<?php
$impactReasons = [
    [
        'icon' => 'speed',
        'title' => 'سرعة النشر والتنبيه المبكّر',
        'text' => 'نرصد المنح فور إعلانها رسميًا لنضعها بين يديك مبكرًا، فتكون من أوائل المتقدّمين قبل ضيق الوقت.',
    ],
    [
        'icon' => 'shield',
        'title' => 'مصادر رسمية وموثوقة',
        'text' => 'نعتمد على البوابات الحكومية والجامعات مباشرةً، مع إرفاق رابط التقديم والإعلان الرسمي لكل منحة.',
    ],
    [
        'icon' => 'refresh',
        'title' => 'متابعة تحديثات المنح وشروطها',
        'text' => 'نواكب أي تمديد في المواعيد النهائية أو تعديل في الشروط والأوراق المطلوبة باستمرار دون إرباك.',
    ],
    [
        'icon' => 'list',
        'title' => 'ملخّص واضح يختصر جهدك',
        'text' => 'نرتّب الشروط والتخصصات ونوع التمويل وخطوات التقديم بلغة عربية دقيقة تغنيك عن البحث المتفرّق.',
    ],
];
$impactIcon = static function (string $name): string {
    return match ($name) {
        'speed' => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>',
        'shield' => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>',
        'refresh' => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>',
        'list' => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>',
        'story' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>',
        'bell' => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>',
        'arrow' => '<svg class="impact-btn-arrow" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>',
        default => '',
    };
};
?>
<section class="impact" id="impact" aria-labelledby="impact-heading">
    <div class="wrap impact-wrap">
        <header class="impact-hero">
            <span class="impact-eyebrow">لماذا يتابعنا الطلبة؟</span>
            <h2 id="impact-heading">أثرنا على أرض الواقع</h2>
            <p class="impact-lead">فالمنار لم تُنشأ لتُنشر فيها الفرص فحسب، بل لتصل كل منحة إلى صاحبها في وقتها الصحيح، بمصدر موثوق ومعلومة دقيقة تُغنيك عن التشتّت.</p>
            <div class="impact-actions">
                <a class="impact-btn impact-btn-primary" href="<?= $escape(almanar_url('/about')) ?>">
                    <?= $impactIcon('story') ?>
                    <span>اقرأ قصتنا</span>
                    <?= $impactIcon('arrow') ?>
                </a>
                <a class="impact-btn impact-btn-secondary" href="<?= $escape($contact['whatsapp_channel']) ?>" target="_blank" rel="noopener noreferrer">
                    <?= $impactIcon('bell') ?>
                    <span>تابع القناة لأسرع إشعار</span>
                    <?= $impactIcon('arrow') ?>
                </a>
            </div>
        </header>

        <div class="impact-grid">
            <?php foreach ($impactReasons as $reason): ?>
                <article class="impact-card">
                    <span class="impact-icon" aria-hidden="true"><?= $impactIcon($reason['icon']) ?></span>
                    <h3><?= $escape($reason['title']) ?></h3>
                    <p><?= $escape($reason['text']) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>
</main>
<?php require $rootDir . '/includes/footer.php'; ?>
</body>
</html>
