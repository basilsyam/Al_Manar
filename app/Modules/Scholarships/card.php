<?php

declare(strict_types=1);

/**
 * Formats YYYY-MM-DD into a clear Arabic date such as "31 يناير 2026".
 */
function almanar_format_arabic_date(string $date): string
{
    $months = [
        1  => 'يناير',
        2  => 'فبراير',
        3  => 'مارس',
        4  => 'أبريل',
        5  => 'مايو',
        6  => 'يونيو',
        7  => 'يوليو',
        8  => 'أغسطس',
        9  => 'سبتمبر',
        10 => 'أكتوبر',
        11 => 'نوفمبر',
        12 => 'ديسمبر',
    ];

    if (!preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $date, $parts)) {
        return $date;
    }

    $year = (int) $parts[1];
    $month = (int) $parts[2];
    $day = (int) $parts[3];

    if (!isset($months[$month])) {
        return $date;
    }

    return $day . ' ' . $months[$month] . ' ' . $year;
}

/**
 * Returns Arabic deadline label and status flags based on today's date in Asia/Hebron.
 *
 * @return array{text: string, status: string, expired: bool, missing: bool}
 */
function almanar_deadline_meta(?string $deadline, string $today): array
{
    if ($deadline === null || $deadline === '') {
        return [
            'text'    => 'الموعد غير معلن',
            'status'  => 'الموعد غير معلن',
            'expired' => false,
            'missing' => true,
        ];
    }

    $formatted = almanar_format_arabic_date($deadline);

    if ($deadline < $today) {
        return [
            'text'    => 'انتهى التقديم: ' . $formatted,
            'status'  => 'انتهى التقديم',
            'expired' => true,
            'missing' => false,
        ];
    }

    return [
        'text'    => 'آخر موعد: ' . $formatted,
        'status'  => 'التقديم متاح',
        'expired' => false,
        'missing' => false,
    ];
}

/**
 * Renders the reusable Design #2 scholarship card for public listing and admin preview.
 *
 * @param array{
 *   title: string,
 *   image_path?: ?string,
 *   countries?: string[],
 *   degrees?: string[],
 *   fundings?: string[],
 *   deadline_text: string,
 *   deadline_expired?: bool,
 *   url?: string
 * } $card
 */
function almanar_render_scholarship_card(array $card, callable $escape, bool $isPreview = false): void
{
    $imagePath = $card['image_path'] ?? null;
    $hasImage = is_string($imagePath) && $imagePath !== '';
    $countries = $card['countries'] ?? [];
    $degrees = $card['degrees'] ?? [];
    $fundings = $card['fundings'] ?? [];

    $metaParts = [];
    if ($countries !== []) {
        $metaParts[] = implode('، ', $countries);
    }
    if ($degrees !== []) {
        $metaParts[] = implode('، ', $degrees);
    }
    if (!empty($card['specialties'])) {
        $metaParts[] = implode('، ', $card['specialties']);
    }
    $metaLine = implode(' · ', $metaParts);
    $expired = !empty($card['deadline_expired']);
    ?>
    <article class="scholarship-card<?= $isPreview ? ' is-preview' : '' ?>" data-deadline="<?= $escape($card['deadline'] ?? '') ?>" data-categories="<?= $escape(json_encode($card['categories'] ?? [], JSON_UNESCAPED_UNICODE)) ?>" data-specialties="<?= $escape(implode('، ', $card['specialties'] ?? [])) ?>"<?= $isPreview ? ' id="admin-card-preview"' : '' ?>>
        <div class="card-media">
            <?php if ($isPreview): ?>
                <img
                    src="<?= $hasImage ? $escape($imagePath) : '' ?>"
                    width="800"
                    height="400"
                    alt="<?= $escape($card['title']) ?>"
                    data-preview-img
                    <?= $hasImage ? '' : 'hidden' ?>
                >
                <div class="card-placeholder" data-preview-placeholder <?= $hasImage ? 'hidden' : '' ?> aria-hidden="true">
                    <svg viewBox="0 0 400 200" width="400" height="200" focusable="false">
                        <rect width="400" height="200" fill="#efe3c8"/>
                        <path d="M140 200V95c0-33.1 26.9-60 60-60s60 26.9 60 60v105" fill="none" stroke="#c8b38a" stroke-width="4"/>
                        <path d="M168 200v-96c0-17.7 14.3-32 32-32s32 14.3 32 32v96" fill="#e5d4b0"/>
                        <circle cx="200" cy="100" r="14" fill="#34451d" opacity="0.22"/>
                    </svg>
                    <span>المنار</span>
                </div>
            <?php elseif ($hasImage): ?>
                <img
                    src="<?= $escape($imagePath) ?>"
                    width="800"
                    height="400"
                    loading="lazy"
                    decoding="async"
                    alt="<?= $escape($card['title']) ?>"
                >
            <?php else: ?>
                <div class="card-placeholder" aria-hidden="true">
                    <svg viewBox="0 0 400 200" width="400" height="200" focusable="false">
                        <rect width="400" height="200" fill="#efe3c8"/>
                        <path d="M140 200V95c0-33.1 26.9-60 60-60s60 26.9 60 60v105" fill="none" stroke="#c8b38a" stroke-width="4"/>
                        <path d="M168 200v-96c0-17.7 14.3-32 32-32s32 14.3 32 32v96" fill="#e5d4b0"/>
                        <circle cx="200" cy="100" r="14" fill="#34451d" opacity="0.22"/>
                    </svg>
                    <span>المنار</span>
                </div>
            <?php endif; ?>
        </div>

        <div class="card-body">
            <?php if ($isPreview): ?>
                <p class="card-meta" data-preview-meta <?= $metaLine === '' ? 'hidden' : '' ?>><?= $escape($metaLine) ?></p>
            <?php elseif ($metaLine !== ''): ?>
                <p class="card-meta"><?= $escape($metaLine) ?></p>
            <?php endif; ?>

            <h3 class="card-title"<?= $isPreview ? ' data-preview-title' : '' ?>><?= $escape($card['title']) ?></h3>

            <?php if ($isPreview): ?>
                <div class="card-badges" data-preview-funding <?= $fundings === [] ? 'hidden' : '' ?>>
                    <?php foreach ($fundings as $fundingName): ?>
                        <span class="funding-pill"><?= $escape($fundingName) ?></span>
                    <?php endforeach; ?>
                </div>
            <?php elseif ($fundings !== []): ?>
                <div class="card-badges">
                    <?php foreach ($fundings as $fundingName): ?>
                        <span class="funding-pill"><?= $escape($fundingName) ?></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <p class="card-deadline<?= $expired ? ' is-expired' : '' ?>"<?= $isPreview ? ' data-preview-deadline-wrap' : '' ?>>
                <svg class="deadline-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                    <line x1="16" y1="2" x2="16" y2="6"/>
                    <line x1="8" y1="2" x2="8" y2="6"/>
                    <line x1="3" y1="10" x2="21" y2="10"/>
                </svg>
                <span<?= $isPreview ? ' data-preview-deadline' : '' ?>><?= $escape($card['deadline_text']) ?></span>
            </p>
        </div>

        <div class="card-action">
            <?php if ($isPreview): ?>
                <span class="card-btn" aria-disabled="true">التفاصيل والتسجيل</span>
            <?php else: ?>
                <a class="card-btn" href="<?= $escape($card['url']) ?>">التفاصيل والتسجيل</a>
            <?php endif; ?>
        </div>
    </article>
    <?php
}
