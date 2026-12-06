<?php
$renderDashboardList = static function () use ($scholarshipMessage, $scholarships, $statuses, $pageNumber, $hasNext, $paginationUrl): void {
    ?>
    <?php if ($scholarshipMessage !== ''): ?>
        <p class="admin-status" role="status" style="margin-top: .75rem;">
            <?= htmlspecialchars($scholarshipMessage, ENT_QUOTES, 'UTF-8') ?>
        </p>
    <?php endif; ?>

    <?php if ($scholarships === []): ?>
        <p class="admin-note" style="margin-top: .75rem;">لا توجد منح في هذه الصفحة.</p>
    <?php else: ?>
        <ul class="admin-list">
            <?php foreach ($scholarships as $scholarship): ?>
                <li>
                    <a href="<?= htmlspecialchars(almanar_admin_url('scholarship-edit', ['id' => (int) $scholarship['id']]), ENT_QUOTES, 'UTF-8') ?>">
                        <strong><?= htmlspecialchars($scholarship['title'], ENT_QUOTES, 'UTF-8') ?></strong>
                    </a>
                    <span class="admin-status-pill is-<?= htmlspecialchars($scholarship['status'], ENT_QUOTES, 'UTF-8') ?>">
                        <?= $statuses[$scholarship['status']] ?>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($pageNumber > 1 || $hasNext): ?>
        <nav class="publish-actions" aria-label="صفحات المنح">
            <?php if ($pageNumber > 1): ?>
                <a class="btn-secondary" href="<?= $paginationUrl($pageNumber - 1) ?>">السابق</a>
            <?php endif; ?>

            <span class="admin-note" style="margin:0;align-self:center;font-weight:700;">صفحة <?= (int) $pageNumber ?></span>

            <?php if ($hasNext): ?>
                <a class="btn-secondary" href="<?= $paginationUrl($pageNumber + 1) ?>">التالي</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
    <?php
};

header('Vary: X-Requested-With');
if ($dashboardPartial) {
    header('Content-Type: text/html; charset=UTF-8');
    $renderDashboardList();
    exit;
}
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>لوحة الإدارة | المنار</title>
    <link rel="icon" href="<?= htmlspecialchars(almanar_asset('assets/images/almanar-logo.jpeg'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(almanar_asset('assets/fonts/cairo.css'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(almanar_asset('assets/fonts/heritage.css'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(almanar_asset('assets/css/select.css'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(almanar_asset('assets/css/admin.css'), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body data-base-path="<?= htmlspecialchars(almanar_base_path(), ENT_QUOTES, 'UTF-8') ?>">
<?php require dirname(__DIR__, 2) . '/includes/admin-header.php'; ?>
<main class="admin-wrap admin-stack">
    <header class="admin-top">
        <div class="admin-title-row">
            <div>
                <h1>لوحة إدارة المنار</h1>
                <p class="admin-note">إدارة المنح والتصنيفات والنشر السريع</p>
            </div>
            <div class="admin-actions">
                <a class="btn-primary" href="<?= htmlspecialchars(almanar_admin_url('scholarship-create'), ENT_QUOTES, 'UTF-8') ?>">إضافة منحة جديدة</a>
                <a class="btn-secondary" href="<?= htmlspecialchars(almanar_url('/'), ENT_QUOTES, 'UTF-8') ?>">عرض الموقع</a>
            </div>
        </div>
    </header>
    <div id="admin-offline-sync" class="admin-sync-region" aria-live="polite" hidden></div>

    <section class="form-card" aria-labelledby="scholarships-heading">
        <h2 id="scholarships-heading">المنح</h2>

        <form method="get" action="<?= htmlspecialchars(almanar_admin_url('dashboard'), ENT_QUOTES, 'UTF-8') ?>" class="dash-filter" id="dashboard-search-form">
            <div class="field-group">
                <label for="dash-q">عنوان المنحة</label>
                <input id="dash-q" name="q" type="search" autocomplete="off" value="<?= htmlspecialchars($search, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
            </div>
            <div class="field-group">
                <label for="dash-status">الحالة</label>
                <select id="dash-status" name="status">
                    <option value="">الكل</option>
                    <?php foreach ($statuses as $key => $label): ?>
                        <option value="<?= $key ?>" <?= $key === $status ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <button class="btn-secondary" type="submit">بحث</button>
            </div>
        </form>

        <div id="dashboard-scholarships" aria-live="polite">
            <?php $renderDashboardList(); ?>
        </div>
    </section>

    <form method="post" action="<?= htmlspecialchars(almanar_admin_url('logout'), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
        <button class="btn-ghost" type="submit">تسجيل الخروج</button>
    </form>
</main>
<script src="<?= htmlspecialchars(almanar_asset('assets/js/almanar-select.js'), ENT_QUOTES, 'UTF-8') ?>?v=2" defer></script>
<script src="<?= htmlspecialchars(almanar_asset('assets/js/admin.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
