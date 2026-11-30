<?php
$currentAdminPage = $page ?? '';
$csrfToken = (string) ($_SESSION['csrf'] ?? '');
?>
<header class="admin-navbar" aria-label="شريط تنقل الإدارة">
    <div class="admin-navbar-inner">
        <a class="admin-navbar-brand" href="<?= htmlspecialchars(almanar_admin_url('dashboard'), ENT_QUOTES, 'UTF-8') ?>">
            <img src="<?= htmlspecialchars(almanar_asset('assets/images/almanar-logo-128.webp'), ENT_QUOTES, 'UTF-8') ?>" width="34" height="34" alt="">
            <span>إدارة المنار</span>
        </a>
        <nav class="admin-navbar-links" aria-label="روابط لوحة التحكم">
            <a class="admin-nav-link<?= $currentAdminPage === 'dashboard' ? ' is-active' : '' ?>"
               href="<?= htmlspecialchars(almanar_admin_url('dashboard'), ENT_QUOTES, 'UTF-8') ?>"
               <?= $currentAdminPage === 'dashboard' ? 'aria-current="page"' : '' ?>>لوحة التحكم</a>
            <a class="admin-nav-link<?= $currentAdminPage === 'scholarship-create' ? ' is-active' : '' ?>"
               href="<?= htmlspecialchars(almanar_admin_url('scholarship-create'), ENT_QUOTES, 'UTF-8') ?>"
               <?= $currentAdminPage === 'scholarship-create' ? 'aria-current="page"' : '' ?>>+ إضافة منحة</a>
            <a class="admin-nav-link"
               href="<?= htmlspecialchars(almanar_url('/'), ENT_QUOTES, 'UTF-8') ?>">عرض الموقع</a>
            <a class="admin-nav-link<?= $currentAdminPage === 'account' ? ' is-active' : '' ?>"
               href="<?= htmlspecialchars(almanar_admin_url('account'), ENT_QUOTES, 'UTF-8') ?>">إعدادات الحساب</a>
            <form method="post" action="<?= htmlspecialchars(almanar_admin_url('logout'), ENT_QUOTES, 'UTF-8') ?>" class="admin-logout-inline">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <button class="admin-nav-link is-logout" type="submit">تسجيل الخروج</button>
            </form>
        </nav>
    </div>
</header>
