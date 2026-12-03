<?php
$isAdminSession = function_exists('almanar_has_admin_session') && almanar_has_admin_session();
$requestPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$basePath = function_exists('almanar_base_path') ? almanar_base_path() : '';
if ($basePath !== '' && str_starts_with($requestPath, $basePath)) {
    $requestPath = substr($requestPath, strlen($basePath)) ?: '/';
}
$navSection = ($page ?? '') === 'login' ? 'login' : 'home';
$onList = ($page ?? '') === 'scholarships';
$homeHref = $onList ? '#intro' : almanar_url('/');
$listHref = $onList ? '#scholarships' : almanar_url('/scholarships') . '#scholarships';
if (basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) === 'about.php' || preg_match('~^/about(?:/|\.php)?$~', $requestPath)) {
    $navSection = 'about';
} elseif (($page ?? '') === 'scholarship' || preg_match('~^/scholarships?(?:/|$)~', $requestPath)) {
    $navSection = 'scholarships';
}
$activeAttr = static fn(string $key): string => $navSection === $key
    ? ' class="nav-link is-active" aria-current="page"'
    : ' class="nav-link"';
?>
<a class="skip-link" href="#main-content">انتقل إلى المحتوى</a>
<header class="mast">
    <div class="wrap bar">
        <a class="brand" href="<?= $escape($homeHref) ?>" aria-label="المنار، الرئيسية">
            <picture>
                <source type="image/webp" srcset="<?= $escape(almanar_asset('assets/images/almanar-logo-128.webp')) ?>">
                <img src="<?= $escape(almanar_asset('assets/images/almanar-logo.jpeg')) ?>" width="60" height="60" alt="">
            </picture>
            <span class="brand-text">
                <span class="brand-name">المنار</span>
                <span class="brand-tag">دليل المنح الدراسية</span>
            </span>
        </a>
        <?php $links = static function () use ($escape, $contact, $isAdminSession, $activeAttr, $navSection, $homeHref, $listHref) { ?>
            <div class="nav-links">
                <a<?= $activeAttr('home') ?> href="<?= $escape($homeHref) ?>">الرئيسية</a>
                <a<?= $activeAttr('scholarships') ?> href="<?= $escape($listHref) ?>">المنح الدراسية</a>
                <a<?= $activeAttr('about') ?> href="<?= $escape(almanar_url('/about')) ?>">حول المنار</a>
            </div>
            <div class="nav-actions">
                <?php if ($isAdminSession): ?>
                    <a class="nav-auth-link is-admin" href="<?= $escape(almanar_admin_url('dashboard')) ?>">لوحة التحكم</a>
                <?php else: ?>
                    <a class="nav-auth-link"<?= $navSection === 'login' ? ' aria-current="page"' : '' ?> href="<?= $escape(almanar_admin_url('login')) ?>">دخول الإدارة</a>
                <?php endif; ?>
                <a class="channel" href="<?= $escape($contact['whatsapp_channel']) ?>" target="_blank" rel="noopener noreferrer">تابع قناة واتساب</a>
            </div>
        <?php }; ?>
        <nav class="desktop" aria-label="القائمة الرئيسية"><?php $links(); ?></nav>
        <details class="mobile">
            <summary class="mobile-toggle" aria-label="فتح قائمة التنقل">
                <span class="mobile-toggle-icon" aria-hidden="true"><span></span><span></span><span></span></span>
                <span class="mobile-toggle-label">القائمة</span>
            </summary>
            <nav aria-label="القائمة الرئيسية"><?php $links(); ?></nav>
        </details>
    </div>
</header>
