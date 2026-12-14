<?php
/** @var bool $locked */
/** @var string $message */
/** @var string|null $notice */
/** @var string $supportPhone */
/** @var string $supportWhatsApp */
/** @var string $supportInstagram */
/** @var bool $supportEnabled */
/** @var string|null $supportError */
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= e($title ?? 'پنل مالک') ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
    <style>
        body{margin:0;background:#fff8fa;color:#35242c;font-family:inherit;min-height:100vh}.owner-wrap{width:min(900px,calc(100% - 32px));margin:42px auto}
        .owner-top{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:22px}.owner-brand{color:#d9437d;font-weight:800}.owner-top h1{font-size:27px;margin:8px 0 0}
        .owner-card{background:white;border:1px solid #f2dce5;border-radius:22px;padding:24px;margin:16px 0;box-shadow:0 14px 44px #9b476310}.owner-card h2{font-size:19px;margin:0 0 12px}.owner-card p{color:#806e75;line-height:1.8}
        .status{display:inline-flex;align-items:center;gap:9px;border-radius:999px;padding:9px 14px;font-weight:800}.status--on{background:#fff0f2;color:#b53254}.status--off{background:#eaf8f1;color:#28784f}.dot{width:9px;height:9px;border-radius:50%;background:currentColor}
        label{display:block;font-weight:700;margin:18px 0 8px}textarea{width:100%;box-sizing:border-box;min-height:130px;border:1px solid #ead8df;border-radius:13px;padding:13px;font:inherit;line-height:1.8;resize:vertical}
        .support-input{width:100%;box-sizing:border-box;min-height:46px;border:1px solid #ead8df;border-radius:13px;padding:10px 13px;background:#fff;font:inherit;direction:ltr;text-align:left}
        .check-row{display:flex;align-items:center;gap:10px;margin-top:16px;font-weight:700}.check-row input{width:19px;height:19px;accent-color:#df4b85}
        .notice.notice--error{margin-top:12px;background:#fff0f0;color:#a33131;border:1px solid #f1caca}
        .button{display:inline-block;border:0;border-radius:12px;padding:11px 18px;background:#df4b85;color:#fff;text-decoration:none;font:inherit;font-weight:800;cursor:pointer}.button--quiet{background:#f8edf1;color:#914865}.actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:18px}.notice{padding:12px 14px;border-radius:12px;background:#eaf8f1;color:#28784f;line-height:1.8}
    </style>
</head>
<body>
<main class="owner-wrap">
    <header class="owner-top">
        <div><div class="owner-brand">گیسو بیوتی · پنل مالک</div><h1>مدیریت وضعیت سایت</h1></div>
        <span class="status <?= $locked ? 'status--on' : 'status--off' ?>"><span class="dot"></span><?= $locked ? 'قفل سایت فعال است' : 'فروشگاه در دسترس است' ?></span>
    </header>
    <?php if (!empty($notice)): ?><div class="notice" role="status"><?= e($notice) ?></div><?php endif; ?>
    <section class="owner-card">
        <h2>قفل موقت فروشگاه</h2>
        <p>با فعال‌کردن قفل، بازدیدکنندگان صفحه نگهداری را می‌بینند. ورود شما به پنل مالک و فایل‌های استاتیک باز می‌ماند.</p>
        <form method="post" action="<?= e(url('/malek/site-lock')) ?>">
            <?= csrf_field() ?>
            <label for="site-lock-message">پیام قابل نمایش به مشتریان</label>
            <textarea id="site-lock-message" name="site_lock_message" maxlength="1000" required><?= e($message) ?></textarea>
            <label class="check-row" for="site-lock-enabled"><input id="site-lock-enabled" type="checkbox" name="site_lock_enabled" value="1" <?= $locked ? 'checked' : '' ?>> فعال‌کردن قفل سایت</label>
            <div class="actions"><button class="button" type="submit">ذخیره تنظیمات</button><a class="button button--quiet" href="<?= e(url('/')) ?>">مشاهده سایت</a></div>
        </form>
    </section>
    <section class="owner-card">
        <h2>پشتیبانی و شبکه‌های اجتماعی</h2>
        <p>شماره‌ها و نشانی شبکه‌های اجتماعی از این بخش قابل تنظیم هستند. کانال خالی یا نامعتبر در سایت نمایش داده نمی‌شود.</p>
        <?php if (!empty($supportError)): ?><div class="notice notice--error" role="alert"><?= e($supportError) ?></div><?php endif; ?>
        <form method="post" action="<?= e(url('/malek/support')) ?>">
            <?= csrf_field() ?>
            <label for="support-phone">شماره تلفن پشتیبانی</label>
            <input class="support-input" id="support-phone" name="support_phone" type="text" maxlength="20" inputmode="tel" placeholder="۰۹۱۲۳۴۵۶۷۸۹" value="<?= e($supportPhone ?? '') ?>" autocomplete="tel">
            <label for="support-whatsapp">شماره یا لینک واتساپ</label>
            <input class="support-input" id="support-whatsapp" name="support_whatsapp" type="text" maxlength="200" placeholder="۰۹۱۲۳۴۵۶۷۸۹" value="<?= e($supportWhatsApp ?? '') ?>" autocomplete="off">
            <label for="support-instagram">آیدی یا لینک اینستاگرام</label>
            <input class="support-input" id="support-instagram" name="support_instagram_url" type="text" maxlength="200" placeholder="gisooahvaz" value="<?= e($supportInstagram ?? '') ?>" autocomplete="off">
            <label class="check-row" for="support-fab-enabled"><input id="support-fab-enabled" type="checkbox" name="support_fab_enabled" value="1" <?= !empty($supportEnabled) ? 'checked' : '' ?>> نمایش دکمه‌ی شناور پشتیبانی در سایت</label>
            <div class="actions"><button class="button" type="submit">ذخیره تنظیمات</button></div>
        </form>
    </section>
    <section class="owner-card">
        <h2>نشست مالک</h2>
        <p>دسترسی این پنل مستقل از نشست مشتری است.</p>
        <form method="post" action="<?= e(url('/malek/logout')) ?>"><?= csrf_field() ?><button class="button button--quiet" type="submit">خروج امن</button></form>
    </section>
</main>
</body>
</html>
