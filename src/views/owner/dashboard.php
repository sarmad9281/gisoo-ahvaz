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
    <link rel="stylesheet" href="<?= e(asset('css/admin-panel.css')) ?>">
    <script defer src="<?= e(asset('js/admin-panel.js')) ?>"></script>
</head>
<body class="owner-body">
<header class="owner-topbar"><span class="owner-brand">Gisoo BEAUTY · پنل مالک</span><span class="status <?= $locked ? 'status--on' : 'status--off' ?>"><?= $locked ? 'قفل سایت فعال است' : 'فروشگاه در دسترس است' ?></span><span class="topbar-spacer"></span><a href="<?= e(url('/')) ?>" target="_blank" rel="noopener">مشاهده سایت</a><form method="post" action="<?= e(url('/malek/logout')) ?>"><?= csrf_field() ?><button class="button button--quiet" type="submit">خروج امن</button></form></header>
<main class="owner-wrap"><header class="admin-head"><div><div class="admin-brand">مدیریت امن فروشگاه</div><h1>مدیریت وضعیت سایت</h1></div></header>
<div class="admin-kpi-grid"><div class="admin-kpi"><small>وضعیت سایت</small><strong><?= $locked ? 'قفل' : 'باز' ?></strong></div><div class="admin-kpi"><small>وضعیت فروش</small><strong><?= $snapshot['salesEnabled'] ? 'فعال' : 'بسته' ?></strong></div><div class="admin-kpi"><small>اتصال دیتابیس</small><strong><?= $snapshot['dbConnected'] ? 'متصل' : 'قطع' ?></strong><small>محصول فعال: <?= $snapshot['activeProducts'] === null ? '—' : e(fa_num($snapshot['activeProducts'])) ?></small></div><div class="admin-kpi"><small>رسیدهای منتظر بررسی</small><strong><?= $snapshot['pendingOrders'] === null ? '—' : e(fa_num($snapshot['pendingOrders'])) ?></strong><small><?= e($snapshot['serverTime']) ?></small></div></div>
    <?php if (!empty($notice)): ?><div class="notice" role="status"><?= e($notice) ?></div><?php endif; ?>
    <div class="admin-two-col"><section class="owner-card owner-lock-card <?= $locked ? 'is-locked' : 'is-open' ?>">
        <h2>قفل موقت فروشگاه</h2>
        <p>با فعال‌کردن قفل، بازدیدکنندگان صفحه نگهداری را می‌بینند. ورود شما به پنل مالک و فایل‌های استاتیک باز می‌ماند.</p>
        <p class="admin-alert">با فعال شدن قفل سایت، دسترسی به پنل مدیریت نیز مسدود می‌شود.</p><form method="post" action="<?= e(url('/malek/site-lock')) ?>">
            <?= csrf_field() ?>
            <label for="site-lock-message">پیام قابل نمایش به مشتریان</label>
            <textarea id="site-lock-message" name="site_lock_message" maxlength="1000" required><?= e($message) ?></textarea><p class="lock-preview" data-lock-preview></p>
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
            <label for="support-phone">شماره تلفن پشتیبانی <span class="admin-badge <?= $supportPhone !== '' ? 'admin-badge--success' : 'admin-badge--neutral' ?>"><?= $supportPhone !== '' ? 'ثبت‌شده' : 'خالی' ?></span></label>
            <input class="support-input" id="support-phone" name="support_phone" type="text" maxlength="20" inputmode="tel" placeholder="۰۹۱۲۳۴۵۶۷۸۹" value="<?= e($supportPhone ?? '') ?>" autocomplete="tel">
            <label for="support-whatsapp">شماره یا لینک واتساپ <span class="admin-badge <?= $supportWhatsApp !== '' ? 'admin-badge--success' : 'admin-badge--neutral' ?>"><?= $supportWhatsApp !== '' ? 'ثبت‌شده' : 'خالی' ?></span></label>
            <input class="support-input" id="support-whatsapp" name="support_whatsapp" type="text" maxlength="200" placeholder="۰۹۱۲۳۴۵۶۷۸۹" value="<?= e($supportWhatsApp ?? '') ?>" autocomplete="off">
            <label for="support-instagram">آیدی یا لینک اینستاگرام <span class="admin-badge <?= $supportInstagram !== '' ? 'admin-badge--success' : 'admin-badge--neutral' ?>"><?= $supportInstagram !== '' ? 'ثبت‌شده' : 'خالی' ?></span></label>
            <input class="support-input" id="support-instagram" name="support_instagram_url" type="text" maxlength="200" placeholder="gisooahvaz" value="<?= e($supportInstagram ?? '') ?>" autocomplete="off">
            <label class="check-row" for="support-fab-enabled"><input id="support-fab-enabled" type="checkbox" name="support_fab_enabled" value="1" <?= !empty($supportEnabled) ? 'checked' : '' ?>> نمایش دکمه‌ی شناور پشتیبانی در سایت</label>
            <h3>متن و آدرس فوتر</h3>
            <label for="footer-slogan">شعار زیر نام فروشگاه</label>
            <input class="support-input" id="footer-slogan" name="footer_slogan" maxlength="80" value="<?= e($footerSettings['footer_slogan'] ?? '') ?>">
            <label for="shop-about">معرفی فروشگاه</label>
            <textarea class="support-input" id="shop-about" name="shop_about" maxlength="400"><?= e($footerSettings['shop_about'] ?? '') ?></textarea>
            <label for="footer-trust">جمله اعتماد</label>
            <input class="support-input" id="footer-trust" name="footer_trust" maxlength="120" value="<?= e($footerSettings['footer_trust'] ?? '') ?>">
            <label for="footer-tagline">متن وسط فوتر</label>
            <input class="support-input" id="footer-tagline" name="footer_tagline" type="text" maxlength="160" placeholder="ساخته‌شده با عشق در اهواز" value="<?= e($footerSettings['footer_tagline'] ?? '') ?>">
            <label for="footer-copyright">متن حقوق</label>
            <input class="support-input" id="footer-copyright" name="footer_copyright" maxlength="80" placeholder="تمامی حقوق محفوظ است." value="<?= e($footerSettings['footer_copyright'] ?? '') ?>">
            <label for="shop-address">آدرس مغازه</label>
            <input class="support-input" id="shop-address" name="shop_address" maxlength="220" value="<?= e($footerSettings['shop_address'] ?? '') ?>">
            <label for="shop-map-url">لینک نقشه</label>
            <input class="support-input" id="shop-map-url" name="shop_map_url" type="text" maxlength="300" placeholder="https://..." value="<?= e($footerSettings['shop_map_url'] ?? '') ?>">
            <input type="hidden" name="footer_enamad_visible" value="0">
            <label class="check-row" for="footer-enamad-visible"><input id="footer-enamad-visible" type="checkbox" name="footer_enamad_visible" value="1" <?= ($footerSettings['footer_enamad_visible'] ?? '') === '1' ? 'checked' : '' ?>> نمایش جای اینماد</label>
            <h3>ارتباط با سازنده</h3><p>این نشانی‌ها مستقل از پشتیبانی فروشگاه هستند.</p>
            <label for="maker-telegram">تلگرام سازنده</label>
            <input class="support-input" id="maker-telegram" name="maker_telegram" type="text" maxlength="200" placeholder="@username" value="<?= e($footerSettings['maker_telegram'] ?? '') ?>">
            <label for="maker-whatsapp">واتساپ سازنده</label>
            <input class="support-input" id="maker-whatsapp" name="maker_whatsapp" type="text" maxlength="200" placeholder="شماره یا لینک واتساپ" value="<?= e($footerSettings['maker_whatsapp'] ?? '') ?>">
            <label for="maker-instagram">اینستاگرام سازنده</label>
            <input class="support-input" id="maker-instagram" name="maker_instagram" type="text" maxlength="200" placeholder="@username" value="<?= e($footerSettings['maker_instagram'] ?? '') ?>">
            <label for="maker-website">وب‌سایت یا رزومه سازنده</label>
            <input class="support-input" id="maker-website" name="maker_website" type="url" maxlength="300" placeholder="https://..." value="<?= e($footerSettings['maker_website'] ?? '') ?>">
            <div class="actions"><button class="button" type="submit">ذخیره تنظیمات</button></div>
        </form>
    </section>
    </div><section class="owner-card"><h2>امنیت نشست و دسترسی‌ها</h2>
<p>کاربر: <?= e($ownerUsername) ?> · پایان نشست پس از ۲ ساعت عدم فعالیت</p><p>این نشست از مدیریت و مشتریان مستقل است.</p>
<p><span class="admin-badge <?= $snapshot['adminConfigured'] ? 'admin-badge--success' : 'admin-badge--warning' ?>">پنل مدیریت: <?= $snapshot['adminConfigured'] ? 'پیکربندی‌شده' : 'پیکربندی‌نشده' ?></span></p>
<a class="button button--quiet" href="<?= e(url('/admin')) ?>">پنل مدیریت</a><?php if ($locked): ?><p>تا باز شدن قفل سایت، دسترسی به مدیریت مسدود است.</p><?php endif; ?></section>
</main>
</body>
</html>
