<?php
declare(strict_types=1);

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
    <title>دون اتصال بالإنترنت | المنار</title>
    <?php require dirname(__DIR__, 2) . '/includes/pwa-head.php'; ?>
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/fonts/cairo.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/fonts/heritage.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/css/card.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/css/style.css')) ?>">
</head>
<body data-base-path="<?= $escape(almanar_base_path()) ?>">
<?php require dirname(__DIR__, 2) . '/includes/header.php'; ?>

<main id="main-content" class="wrap detail">
    <section class="detail-card" style="text-align: center; padding-block: 2rem;">
        <p style="margin: 0 0 .35rem; color: var(--olive); font-weight: 800; font-size: 1.25rem;">
            أنت تتصفح الآن وضع عدم الاتصال
        </p>
        <h1 style="margin: 0 0 .5rem; color: var(--olive-dark); font-size: clamp(1.2rem, 1rem + .8vw, 1.55rem);">
            تعذّر الاتصال بالإنترنت حاليًا
        </h1>
        <p style="margin: 0 auto 1.25rem; max-width: 34em; color: var(--muted);">
            تحقّق من اتصالك بالشبكة ثم أعد المحاولة، أو ارجع إلى الصفحة الرئيسية المحفوظة على جهازك.
        </p>
        <div style="display: flex; flex-wrap: wrap; gap: .6rem; justify-content: center;">
            <a class="btn" href="<?= $escape(almanar_url('/')) ?>">الصفحة الرئيسية</a>
            <a class="btn btn-outline" href="<?= $escape(almanar_url('/scholarships')) ?>">المنح الدراسية</a>
        </div>
    </section>

    <section id="offline-saved-section" class="offline-saved-section" hidden>
        <div class="results-head">
            <h2>المنح المحفوظة على جهازك</h2>
        </div>
        <div id="offline-saved-list" class="cards"></div>
    </section>
</main>

<?php require dirname(__DIR__, 2) . '/includes/footer.php'; ?>
</body>
</html>
