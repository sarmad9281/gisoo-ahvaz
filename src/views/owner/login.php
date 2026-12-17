<?php
/** @var bool $configured */
/** @var string|null $notice */
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= e($title ?? 'ورود مالک') ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/admin-panel.css')) ?>">
</head>
<body class="owner-body owner-body--auth">
<main class="panel-auth"><section class="owner-card panel-auth__card">
    <div class="owner-brand">Gisoo BEAUTY · پنل مالک</div>
    <h1>ورود امن</h1>
    <p>برای مدیریت وضعیت فروشگاه، اطلاعات مالک را وارد کنید.</p>
    <?php if (!empty($notice)): ?><div class="owner-notice" role="alert"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($configured): ?>
        <form method="post" action="<?= e(url('/malek/login')) ?>" autocomplete="on">
            <?= csrf_field() ?>
            <label for="username">نام کاربری</label>
            <input id="username" name="username" autocomplete="username" required>
            <label for="password">گذرواژه</label>
            <input id="password" type="password" name="password" autocomplete="current-password" required>
            <button class="owner-button" type="submit">ورود به پنل</button>
        </form>
    <?php else: ?>
        <div class="owner-notice" role="status">owner access is not configured</div>
    <?php endif; ?>
    <a class="owner-home" href="<?= e(url('/')) ?>">بازگشت به فروشگاه</a>
</section></main>
</body>
</html>
