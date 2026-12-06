<?php
$contact ??= require dirname(__DIR__) . '/config/about.php';
$escape ??= static fn($value): string => htmlspecialchars(
    (string) $value,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);

$footer = $contact['footer'] ?? [];
$platform = $footer['platform'] ?? [];
$developer = $footer['developer'] ?? [];

$platformPhone = (string) ($platform['whatsapp_phone'] ?? $contact['whatsapp_phone'] ?? '+970597833506');
$platformWaUrl = 'https://wa.me/' . ltrim($platformPhone, '+');
$developerPhone = (string) ($developer['whatsapp_phone'] ?? '+972599982722');
$developerWaUrl = 'https://wa.me/' . ltrim($developerPhone, '+');

$footerIcon = static function (string $name): string {
    return match ($name) {
        'whatsapp' => '<svg class="footer-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/><path d="M9.5 9.5c.3 1.4 1.6 3.1 3.2 4 .5.3 1 .2 1.4-.2l.7-.7c.3-.3.8-.3 1.1 0l1.1 1.1c.3.3.3.8 0 1.1-.6.7-1.6 1-2.5.8-2.4-.5-5.1-3.1-5.7-5.6-.2-.9.1-1.9.8-2.5.3-.3.8-.3 1.1 0l1.1 1.1c.3.3.3.8 0 1.1l-.7.7c-.4.4-.5.9-.2 1.4" stroke-width="1.5"/></svg>',
        'channel' => '<svg class="footer-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>',
        'instagram' => '<svg class="footer-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2.5" y="2.5" width="19" height="19" rx="5"/><circle cx="12" cy="12" r="4.2"/><circle cx="17.5" cy="6.5" r=".9" fill="currentColor" stroke="none"/></svg>',
        'phone' => '<svg class="footer-icon" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.86 19.86 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.86 19.86 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.58 2.81.7A2 2 0 0 1 22 16.92z"/></svg>',
        'install' => '<svg class="footer-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><polyline points="7 10 12 15 17 10"/><path d="M5 20h14"/></svg>',
        'arrow' => '<svg class="footer-arrow" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>',
        default => '',
    };
};
?>
<aside class="pwa-install-bar" id="pwa-install-bar" hidden aria-label="تثبيت تطبيق المنار">
    <div class="pwa-bar-body">
        <img loading="lazy" decoding="async" src="<?= $escape(almanar_asset('assets/images/icon-180.png')) ?>" width="40" height="40" alt="">
        <div class="pwa-bar-copy">
            <strong>ثبّت تطبيق المنار</strong>
            <span>وصول أسرع للمنح على جوالك حتى مع ضعف الإنترنت</span>
        </div>
    </div>
    <div class="pwa-bar-actions">
        <button type="button" class="pwa-bar-btn" data-pwa-install>تثبيت</button>
        <button type="button" class="pwa-bar-close" data-pwa-dismiss aria-label="إغلاق">×</button>
    </div>
</aside>

<dialog class="pwa-dialog" id="pwa-install-dialog" aria-labelledby="pwa-dialog-title">
    <div class="pwa-dialog-head">
        <h2 id="pwa-dialog-title">تثبيت تطبيق المنار على جهازك</h2>
        <button type="button" class="pwa-dialog-close" data-pwa-close aria-label="إغلاق">×</button>
    </div>
    <div class="pwa-dialog-body" id="pwa-dialog-steps"></div>
    <div class="pwa-dialog-foot">
        <button type="button" class="btn btn-outline" id="pwa-copy-site" hidden>نسخ رابط الموقع</button>
        <button type="button" class="btn" data-pwa-close>تم</button>
    </div>
</dialog>

<footer class="site-footer" id="footer">
    <div class="wrap footer-inner">
        <div class="footer-grid">
            <section class="footer-panel footer-panel-platform" aria-labelledby="footer-platform-heading">
                <div class="footer-brand">
                    <div class="footer-avatars">
                        <picture class="footer-logo">
                            <source type="image/webp" srcset="<?= $escape(almanar_asset('assets/images/almanar-logo-128.webp')) ?>">
                            <img loading="lazy" decoding="async" src="<?= $escape(almanar_asset('assets/images/almanar-logo.jpeg')) ?>" width="44" height="44" alt="شعار منصة المنار">
                        </picture>
                        <picture class="footer-avatar">
                            <source type="image/webp" srcset="<?= $escape(almanar_asset('assets/images/manager-avatar-160.webp')) ?>">
                            <img loading="lazy" decoding="async" src="<?= $escape(almanar_asset('assets/images/manager-avatar.jpeg')) ?>" width="44" height="44" alt="صورة مدير المنصة د. محمود صادق">
                        </picture>
                    </div>
                    <h2 id="footer-platform-heading" class="footer-heading">
                        <?= $escape($platform['title'] ?? 'منصة المنار') ?>
                    </h2>
                    <p class="footer-role">
                        <?= $escape($platform['manager_label'] ?? 'مدير المنصة: د. محمود صادق') ?>
                    </p>
                </div>

                <ul class="footer-actions">
                    <li>
                        <a class="footer-btn footer-btn-channel"
                           href="<?= $escape($platform['channel_url'] ?? $contact['whatsapp_channel']) ?>"
                           target="_blank" rel="noopener noreferrer">
                            <?= $footerIcon('channel') ?>
                            <span class="footer-btn-text"><?= $escape($platform['channel_label'] ?? 'تابع قناة المنار على واتساب') ?></span>
                            <?= $footerIcon('arrow') ?>
                        </a>
                    </li>
                    <li>
                        <a class="footer-btn footer-btn-ghost"
                           href="<?= $escape($platform['instagram_url'] ?? $contact['instagram']) ?>"
                           target="_blank" rel="noopener noreferrer">
                            <?= $footerIcon('instagram') ?>
                            <span class="footer-btn-text"><?= $escape($platform['instagram_label'] ?? 'إنستغرام المنار') ?></span>
                            <?= $footerIcon('arrow') ?>
                        </a>
                    </li>
                    <li class="footer-contact-row">
                        <a class="footer-btn footer-btn-whatsapp"
                           href="<?= $escape($platformWaUrl) ?>"
                           target="_blank" rel="noopener noreferrer">
                            <?= $footerIcon('whatsapp') ?>
                            <span class="footer-btn-text"><?= $escape($platform['whatsapp_label'] ?? 'راسل مدير المنصة على واتساب') ?></span>
                            <?= $footerIcon('arrow') ?>
                        </a>
                        <span class="footer-phone" dir="ltr">
                            <?= $footerIcon('phone') ?>
                            <span><?= $escape($platform['whatsapp_display'] ?? '+970 597 833 506') ?></span>
                        </span>
                    </li>
                </ul>
            </section>

            <section class="footer-panel footer-panel-developer" aria-labelledby="footer-developer-heading">
                <div class="footer-dev-head">
                    <picture class="footer-avatar">
                        <source type="image/webp" srcset="<?= $escape(almanar_asset('assets/images/developer-avatar-160.webp')) ?>">
                        <img loading="lazy" decoding="async" src="<?= $escape(almanar_asset('assets/images/developer-avatar.jpeg')) ?>" width="44" height="44" alt="صورة مطوّر المنصة م. باسل عبد القادر صيام">
                    </picture>
                    <h2 id="footer-developer-heading" class="footer-heading">
                        <?= $escape($developer['title'] ?? 'تطوير المنصة') ?>
                    </h2>
                    <p class="footer-role">
                        <?= $escape($developer['name_label'] ?? 'مطوّر المنصة: م. باسل عبد القادر صيام') ?>
                    </p>
                </div>

                <div class="footer-actions footer-dev-actions">
                    <div class="footer-contact-row">
                        <a class="footer-cta"
                           href="<?= $escape($developerWaUrl) ?>"
                           target="_blank" rel="noopener noreferrer">
                            <?= $footerIcon('whatsapp') ?>
                            <span class="footer-btn-text"><?= $escape($developer['cta_label'] ?? 'لطلب مشاريع برمجية') ?></span>
                            <?= $footerIcon('arrow') ?>
                        </a>
                        <span class="footer-phone" dir="ltr">
                            <?= $footerIcon('phone') ?>
                            <span><?= $escape($developer['whatsapp_display'] ?? '+972 599 982 722') ?></span>
                        </span>
                    </div>
                    <a class="footer-btn footer-btn-ghost"
                       href="<?= $escape($developer['instagram_url'] ?? 'https://www.instagram.com/basilsyam') ?>"
                       target="_blank" rel="noopener noreferrer">
                        <?= $footerIcon('instagram') ?>
                        <span class="footer-btn-text"><?= $escape($developer['instagram_label'] ?? 'إنستغرام المطوّر') ?></span>
                        <?= $footerIcon('arrow') ?>
                    </a>
                </div>
            </section>
        </div>

        <div class="footer-bottom">
            <small class="footer-copy">© <?= date('Y') ?> المنار</small>
            <button type="button" class="footer-install-trigger" id="footer-install-btn" data-pwa-install hidden>
                <?= $footerIcon('install') ?>
                <span>تثبيت التطبيق على الجوال</span>
            </button>
        </div>
    </div>
</footer>
<script src="<?= $escape(almanar_asset('assets/js/almanar-select.js')) ?>?v=2" defer></script>
<script src="<?= $escape(almanar_asset('assets/js/main.js')) ?>?v=filters3" defer></script>
