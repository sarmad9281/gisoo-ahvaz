<?php
/** @var bool $configured */
/** @var string|null $notice */
?>
<section class="admin-card" style="max-width:480px;margin:8vh auto">
    <div class="admin-brand">گیسو بیوتی · مدیریت فروشگاه</div>
    <h1>ورود مدیر</h1>
    <p>این ورود مستقل از حساب مشتری و پنل مالک است.</p>
    <?php if (is_string($notice) && $notice !== ''): ?><div class="admin-alert" role="alert"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($configured): ?>
        <form class="admin-form" method="post" action="<?= e(url('/admin/login')) ?>" autocomplete="on">
            <?= admin_csrf_field() ?>
            <label class="admin-label" for="admin-username">نام کاربری</label>
            <input class="admin-input" id="admin-username" name="username" type="text" maxlength="128" autocomplete="username" required autofocus>
            <label class="admin-label" for="admin-password">گذرواژه</label>
            <input class="admin-input" id="admin-password" name="password" type="password" maxlength="1024" autocomplete="current-password" required>
            <div class="admin-actions"><button class="admin-button" type="submit">ورود امن</button><a class="admin-button admin-button--quiet" href="<?= e(url('/')) ?>">بازگشت به سایت</a></div>
        </form>
    <?php else: ?>
        <div class="admin-alert" role="status">دسترسی مدیر پیکربندی نشده یا معتبر نیست. مدیر سایت باید تنظیمات امن را از مسیر محافظت‌شده انجام دهد.</div>
    <?php endif; ?>
</section>
