<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>دخول الإدارة | المنار</title>
    <link rel="icon" href="<?= htmlspecialchars(almanar_asset('assets/images/almanar-logo.jpeg'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(almanar_asset('assets/fonts/cairo.css'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(almanar_asset('assets/fonts/heritage.css'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars(almanar_asset('assets/css/admin.css'), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="admin-login">
    <main class="admin-wrap">
        <section class="form-card login-box">
            <img class="admin-brand" src="<?= htmlspecialchars(almanar_asset('assets/images/almanar-logo-128.webp'), ENT_QUOTES, 'UTF-8') ?>" width="56" height="56" alt="">
            <h1>دخول إدارة المنار</h1>

            <?php if ($error !== ''): ?>
                <p class="admin-alert" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>

            <form method="post" action="<?= htmlspecialchars(almanar_admin_url('login'), ENT_QUOTES, 'UTF-8') ?>" class="admin-stack">
                <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">

                <div class="field-group">
                    <label for="username">اسم المستخدم</label>
                    <input id="username" name="username" type="text" autocomplete="username" maxlength="100" required autofocus>
                </div>

                <div class="field-group">
                    <label for="password">كلمة المرور</label>
                    <div class="password-wrap">
                        <input id="password" name="password" type="password" autocomplete="current-password" maxlength="72" required>
                        <button type="button" class="password-toggle" data-toggle-password="password" aria-label="إظهار كلمة المرور" aria-pressed="false">إظهار</button>
                    </div>
                </div>

                <button class="btn-primary" type="submit">دخول</button>
            </form>
            <a class="admin-back" href="<?= htmlspecialchars(almanar_url('/'), ENT_QUOTES, 'UTF-8') ?>">العودة إلى موقع المنار</a>
        </section>
    </main>
    <script src="<?= htmlspecialchars(almanar_asset('assets/js/admin.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
