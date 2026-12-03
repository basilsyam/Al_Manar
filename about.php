<?php

declare(strict_types=1);

require_once __DIR__ . '/app/Core/bootstrap.php';

$contact = require __DIR__ . '/config/about.php';
$aboutPage = $contact['about_page'];
$tributes = $aboutPage['tributes'];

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
    <title>حول المنار | المنار</title>
    <?php require __DIR__ . '/includes/pwa-head.php'; ?>
    <link rel="preload" as="font" type="font/ttf" href="<?= $escape(almanar_asset('assets/fonts/cairo-400.ttf')) ?>" crossorigin>
    <link rel="preload" as="font" type="font/woff2" href="<?= $escape(almanar_asset('assets/fonts/el-messiri-arabic-700.woff2')) ?>" crossorigin>
    <link rel="preload" as="font" type="font/woff2" href="<?= $escape(almanar_asset('assets/fonts/amiri-arabic-400.woff2')) ?>" crossorigin>
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/fonts/cairo.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/fonts/heritage.css')) ?>">
    <link rel="stylesheet" href="<?= $escape(almanar_asset('assets/css/style.css')) ?>">
    <style>
        .about-main {
            padding-block: .85rem 1.75rem;
            max-width: 66rem;
        }

        .about-intro {
            text-align: center;
            margin-bottom: .75rem;
            animation: almanarAboutIn .28s var(--ease-out) backwards;
        }
        .about-intro h1 {
            margin: 0 0 .2rem;
            color: var(--olive-dark);
            font-family: var(--font-display);
            font-size: clamp(1.35rem, 1.15rem + .8vw, 1.85rem);
            font-weight: 700;
            line-height: 1.25;
        }
        .about-prayer {
            margin: 0 auto;
            max-inline-size: 46em;
            color: var(--muted);
            font-family: var(--font-heritage);
            font-size: clamp(.98rem, .92rem + .22vw, 1.12rem);
            line-height: 1.65;
        }

        /* شبكة التجاوب: عمودان متساويان للصور والأسماء على الجوال، وبطاقتان متصلتان من 576px فأكثر */
        .about-tribute-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: .55rem;
            align-items: stretch;
        }

        .about-person {
            margin: 0;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            background: #fcf4e3;
            border: 1px solid #d7c7a7;
            border-radius: .75rem;
            padding: .45rem .45rem .5rem;
            box-shadow: 0 2px 10px #64421308;
            transition: border-color var(--t-fast) ease, box-shadow var(--t-base) var(--ease-out);
            min-width: 0;
        }

        .about-photo-frame {
            width: 100%;
            max-width: 7.4rem;
            aspect-ratio: 3 / 3.5;
            max-height: clamp(92px, 19vh, 132px);
            border-radius: .42rem;
            overflow: hidden;
            background: #f3e6cc;
            border: 1px solid #e2d1b0;
            padding: 2px;
            margin-bottom: .25rem;
            flex: 0 0 auto;
        }
        .about-photo-frame picture {
            display: block;
            width: 100%;
            height: 100%;
        }
        .about-photo-frame img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: contain;
            border-radius: .3rem;
        }

        .about-person figcaption {
            display: grid;
            gap: .03rem;
            min-width: 0;
            width: 100%;
        }
        .about-person-name {
            color: var(--olive-dark);
            font-family: var(--font-display);
            font-size: clamp(.82rem, .76rem + .18vw, .96rem);
            font-weight: 700;
            line-height: 1.3;
            overflow-wrap: anywhere;
        }
        .about-person-kunya {
            color: var(--rust-dark);
            font-size: clamp(.72rem, .68rem + .12vw, .8rem);
            font-weight: 700;
            line-height: 1.28;
        }

        .about-letter {
            grid-column: 1 / -1;
            display: flex;
            flex-direction: column;
            background: var(--surface);
            border: 1px solid var(--line);
            border-radius: .85rem;
            padding: .75rem .9rem;
            box-shadow: 0 3px 12px #64421308;
            transition: border-color var(--t-fast) ease, box-shadow var(--t-base) var(--ease-out);
            min-width: 0;
        }
        .about-letter-for {
            display: flex;
            align-items: center;
            gap: .35rem;
            margin: 0 0 .2rem;
            color: var(--muted);
            font-size: .72rem;
            font-weight: 700;
        }
        .about-letter-for picture {
            display: contents;
        }
        .about-letter-for img {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            object-fit: contain;
            background: #f3e6cc;
            border: 1px solid #d7c7a7;
            flex: 0 0 auto;
        }
        .about-letter-for span {
            color: var(--olive-dark);
        }
        .about-letter h2 {
            margin: 0 0 .35rem;
            color: var(--olive-dark);
            font-family: var(--font-display);
            font-size: clamp(.98rem, .92rem + .22vw, 1.12rem);
            font-weight: 700;
            line-height: 1.3;
        }
        .about-letter-body {
            display: grid;
            gap: .4rem;
            margin-bottom: .5rem;
        }
        .about-letter-body p {
            margin: 0;
            color: var(--ink);
            font-size: clamp(.85rem, .81rem + .12vw, .92rem);
            line-height: 1.65;
        }
        .about-signature {
            margin: auto 0 0;
            padding-top: .42rem;
            border-top: 1px solid #d7c7a7;
            color: var(--olive);
            font-family: var(--font-heritage);
            font-size: .92rem;
            font-weight: 700;
        }

        .about-impact {
            margin-top: .75rem;
            background: #fcf4e3;
            border: 1px solid #d7c7a7;
            border-inline-start: 4px solid var(--olive);
            border-radius: .85rem;
            padding: .75rem .95rem;
            transition: border-color var(--t-fast) ease, box-shadow var(--t-base) var(--ease-out);
        }
        .about-impact h2 {
            margin: 0 0 .3rem;
            color: var(--olive-dark);
            font-family: var(--font-display);
            font-size: clamp(1rem, .92rem + .25vw, 1.15rem);
            font-weight: 700;
        }
        .about-impact p {
            margin: 0 0 .35rem;
            color: var(--ink);
            font-size: clamp(.85rem, .81rem + .12vw, .92rem);
            line-height: 1.65;
        }
        .about-impact p:last-child {
            margin-bottom: 0;
        }

        @media (max-width: 35.99rem) and (max-height: 41rem) {
            .about-main { padding-block: .22rem .6rem; }
            .about-intro { margin-bottom: .25rem; }
            .about-photo-frame { height: clamp(88px, 18vh, 114px); max-height: 114px; margin-bottom: .2rem; }
            .about-person { padding: .26rem .26rem .32rem; }
        }

        /* من 576px فأكثر: بطاقتان متصلتان، وفي الكمبيوتر تصبح الصورة والاسم صفًا أفقيًا مدمجًا لتسع الشاشة كلها بدون سكرول */
        @media (min-width: 36rem) {
            .about-main { padding-block: .32rem .45rem; }
            .about-intro { margin-bottom: .35rem; }

            .about-tribute-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                column-gap: .7rem;
                row-gap: 0;
            }

            .about-person-1 { grid-column: 1; grid-row: 1; }
            .about-person-2 { grid-column: 2; grid-row: 1; }
            .about-letter-1 { grid-column: 1; grid-row: 2; }
            .about-letter-2 { grid-column: 2; grid-row: 2; }

            .about-person {
                flex-direction: row;
                text-align: start;
                gap: .65rem;
                border-radius: .7rem .7rem 0 0;
                border-bottom: 0;
                padding: .42rem .7rem;
                box-shadow: none;
            }
            .about-photo-frame {
                width: 4.6rem;
                max-width: 4.6rem;
                aspect-ratio: 3 / 3.6;
                max-height: none;
                border-radius: .42rem;
                margin-bottom: 0;
            }
            .about-person-name { font-size: .96rem; }
            .about-person-kunya { font-size: .78rem; }

            .about-letter {
                grid-column: auto;
                border-radius: 0 0 .85rem .85rem;
                border-top: 1px solid #e6d7b9;
                background: #fcf4e3;
                padding: .65rem .9rem .75rem;
                box-shadow: 0 3px 10px #64421308;
            }
            .about-letter-for { display: none; }
            .about-impact { margin-top: .85rem; padding: .8rem 1rem; }
        }

        @media (min-width: 56rem) {
            .about-impact-body {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: .85rem;
            }
            .about-impact p { margin-bottom: 0; }
        }
        @keyframes almanarAboutIn {
            from { opacity: 0; transform: translateY(8px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @media (prefers-reduced-motion: reduce) {
            .about-intro { animation: none; }
            .about-person, .about-letter, .about-impact { transition: none; }
        }
    </style>
</head>
<body class="about-page" data-base-path="<?= $escape(almanar_base_path()) ?>">
<?php require __DIR__ . '/includes/header.php'; ?>

<main id="main-content" class="wrap about-main">
    <header class="about-intro">
        <h1><?= $escape($aboutPage['title']) ?></h1>
        <p class="about-prayer">«<?= $escape($aboutPage['prayer']) ?>»</p>
    </header>

    <section class="about-tribute-grid" aria-label="الإهداء والرسائل">
        <?php foreach ($tributes as $index => $person): ?>
            <?php $slot = $index + 1; ?>
            <figure class="about-person about-person-<?= $slot ?>" id="person-<?= $escape($person['key']) ?>">
                <div class="about-photo-frame">
                    <picture>
                        <?php if (!empty($person['webp'])): ?>
                            <source type="image/webp" srcset="<?= $escape(almanar_asset($person['webp'])) ?>">
                        <?php endif; ?>
                        <img
                            src="<?= $escape(almanar_asset($person['image'])) ?>"
                            alt="<?= $escape($person['alt']) ?>"
                            width="400"
                            height="480"
                            decoding="async"
                            loading="<?= $index === 0 ? 'eager' : 'lazy' ?>"
                        >
                    </picture>
                </div>
                <figcaption>
                    <span class="about-person-name"><?= $escape($person['name']) ?></span>
                    <span class="about-person-kunya"><?= $escape($person['kunya']) ?></span>
                </figcaption>
            </figure>
        <?php endforeach; ?>

        <?php foreach ($tributes as $index => $person): ?>
            <?php $slot = $index + 1; ?>
            <article class="about-letter about-letter-<?= $slot ?>" aria-labelledby="letter-title-<?= $escape($person['key']) ?>">
                <p class="about-letter-for">
                    <picture>
                        <?php if (!empty($person['webp'])): ?>
                            <source type="image/webp" srcset="<?= $escape(almanar_asset($person['webp'])) ?>">
                        <?php endif; ?>
                        <img src="<?= $escape(almanar_asset($person['image'])) ?>" loading="lazy" decoding="async" width="24" height="24" alt="">
                    </picture>
                    <span><?= $escape($person['name'] . ' ' . $person['kunya']) ?></span>
                </p>
                <h2 id="letter-title-<?= $escape($person['key']) ?>"><?= $escape($person['letter_title']) ?></h2>
                <div class="about-letter-body">
                    <?php foreach ($person['paragraphs'] as $paragraph): ?>
                        <p><?= $escape($paragraph) ?></p>
                    <?php endforeach; ?>
                </div>
                <p class="about-signature"><?= $escape($person['signature']) ?></p>
            </article>
        <?php endforeach; ?>
    </section>

    <section class="about-impact" id="about-impact" aria-labelledby="about-impact-heading">
        <h2 id="about-impact-heading"><?= $escape($aboutPage['impact_heading']) ?></h2>
        <div class="about-impact-body">
            <?php foreach ($aboutPage['impact_paragraphs'] as $paragraph): ?>
                <p><?= $escape($paragraph) ?></p>
            <?php endforeach; ?>
        </div>
    </section>
</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
