<?php
$escapeAccount = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>إعدادات الحساب | المنار</title>
    <link rel="stylesheet" href="<?= $escapeAccount(almanar_asset('assets/fonts/cairo.css')) ?>">
    <link rel="stylesheet" href="<?= $escapeAccount(almanar_asset('assets/fonts/heritage.css')) ?>">
    <link rel="stylesheet" href="<?= $escapeAccount(almanar_asset('assets/css/admin.css')) ?>">
</head>
<body data-base-path="<?= $escapeAccount(almanar_base_path()) ?>">
<?php require dirname(__DIR__, 3) . '/includes/admin-header.php'; ?>
<main class="admin-wrap">
    <section class="form-card login-box">
        <h1>إعدادات الحساب</h1>
        <p class="admin-note">يمكنك تغيير اسم المستخدم أو كلمة المرور. أكّد كلمة المرور الحالية لحفظ التغييرات.</p>
        <?php if ($accountError !== ''): ?>
            <p class="admin-alert" role="alert"><?= $escapeAccount($accountError) ?></p>
        <?php endif; ?>
        <?php if ($accountMessage !== ''): ?>
            <p class="admin-status" role="status"><?= $escapeAccount($accountMessage) ?></p>
        <?php endif; ?>
        <form method="post" action="<?= $escapeAccount(almanar_admin_url('account')) ?>" class="admin-stack">
            <input type="hidden" name="csrf" value="<?= $escapeAccount($_SESSION['csrf']) ?>">
            <div class="field-group">
                <label for="account-username">اسم المستخدم</label>
                <input id="account-username" name="username" value="<?= $escapeAccount($accountName) ?>" maxlength="40" autocomplete="username" required>
            </div>
            <div class="field-group">
                <label for="current-password">كلمة المرور الحالية</label>
                <input id="current-password" name="current_password" type="password" autocomplete="current-password" maxlength="72" required>
            </div>
            <div class="field-group">
                <label for="new-password">كلمة المرور الجديدة</label>
                <input id="new-password" name="new_password" type="password" autocomplete="new-password" maxlength="72">
                <p class="admin-note">اتركها فارغة إذا أردت تغيير اسم المستخدم فقط. عند تغييرها استخدم 12 بايت على الأقل.</p>
            </div>
            <div class="field-group">
                <label for="confirm-password">تأكيد كلمة المرور الجديدة</label>
                <input id="confirm-password" name="confirm_password" type="password" autocomplete="new-password" maxlength="72">
            </div>
            <button class="btn-primary" type="submit">حفظ التغييرات</button>
        </form>
    </section>
</main>
<script src="<?= $escapeAccount(almanar_asset('assets/js/admin.js')) ?>" defer></script>
</body>
</html>
