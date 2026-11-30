<?php
declare(strict_types=1);

$statusCode ??= 404;
$errorTitle ??= 'الصفحة غير متوفرة';
$errorMessage ??= 'تعذّر العثور على الصفحة المطلوبة.';

$contact = require dirname(__DIR__, 2) . '/config/about.php';
$escape = static fn($value): string => htmlspecialchars(
    (string) $value,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $escape($errorTitle) ?> | المنار</title>
    <?php require dirname(__DIR__, 2) . '/includes/pwa-head.php'; ?>
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/fonts/cairo.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/fonts/heritage.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/css/style.css')) ?>">
</head>
<body data-base-path="<?= $escape(almanar_base_path()) ?>">
<?php require dirname(__DIR__, 2) . '/includes/header.php'; ?>

<main id="main-content" class="wrap detail">
    <section class="detail-card" style="text-align: center; padding-block: 2rem;">
        <p style="margin: 0 0 .35rem; color: var(--rust-dark); font-weight: 800; font-size: 1.5rem;">
            <?= (int) $statusCode ?>
        </p>
        <h1 style="margin: 0 0 .5rem; color: var(--olive-dark); font-size: clamp(1.2rem, 1rem + .8vw, 1.55rem);">
            <?= $escape($errorTitle) ?>
        </h1>
        <p style="margin: 0 auto 1.25rem; max-width: 34em; color: var(--muted);">
            <?= $escape($errorMessage) ?>
        </p>
        <a class="btn" href="<?= $escape(almanar_url('/scholarships')) ?>">العودة إلى قائمة المنح</a>
    </section>
</main>

<?php require dirname(__DIR__, 2) . '/includes/footer.php'; ?>
</body>
</html>
