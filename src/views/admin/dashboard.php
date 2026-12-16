<?php
/** @var string|null $notice */
?>
<header class="admin-head">
    <div><div class="admin-brand">گیسو بیوتی · مدیریت فروشگاه</div><h1>پنل مدیریت</h1></div>
    <form method="post" action="<?= e(url('/admin/logout')) ?>"><?= admin_csrf_field() ?><button class="admin-button admin-button--quiet" type="submit">خروج امن</button></form>
</header>
<?php if (is_string($notice) && $notice !== ''): ?><div class="admin-notice" role="status"><?= e($notice) ?></div><?php endif; ?>
<section class="admin-card">
    <h2>وضعیت فروش</h2>
    <p><span class="admin-status"><?= !empty($salesEnabled) ? 'فروش فعال است' : 'فروش فعلاً بسته است' ?></span></p>
    <p>وضعیت فروش را می‌توانید در تنظیمات تغییر دهید.</p>
</section>
<section class="admin-card">
    <h2>تنظیمات مجاز</h2>
    <p>در این بخش فقط اطلاعات کارت‌به‌کارت و هزینه‌های ارسال قابل مدیریت است.</p>
    <nav class="admin-nav"><a class="admin-button" href="<?= e(url('/admin/orders')) ?>">مدیریت سفارش‌ها<?= !empty($reviewCount) ? e(' (' . fa_num($reviewCount) . ' منتظر بررسی)') : '' ?></a><a class="admin-button" href="<?= e(url('/admin/products')) ?>">مدیریت محصولات و انبار</a><a class="admin-button" href="<?= e(url('/admin/categories')) ?>">مدیریت دسته‌ها</a><a class="admin-button admin-button--quiet" href="<?= e(url('/admin/settings')) ?>">تنظیمات مجاز پرداخت و ارسال</a><a class="admin-button admin-button--quiet" href="<?= e(url('/')) ?>">مشاهده سایت</a></nav>
</section>
