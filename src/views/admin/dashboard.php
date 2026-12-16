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
    <h2>خلاصه وضعیت</h2>
    <div class="admin-grid">
        <p><a href="<?= e(url('/admin/reviews?status=pending')) ?>">دیدگاه‌های منتظر تأیید: <?= e(fa_num($pendingReviewsCount)) ?></a></p>
        <p><a href="<?= e(url('/admin/orders?filter=review')) ?>">منتظر بررسی رسید: <?= e(fa_num($reviewCount)) ?></a></p>
        <p><a href="<?= e(url('/admin/orders?filter=processing')) ?>">در حال آماده‌سازی: <?= e(fa_num($processingCount)) ?></a></p>
        <p><a href="<?= e(url('/admin/products?low_stock=1')) ?>">محصولات کم‌موجودی: <?= e(fa_num($lowStockCount)) ?></a></p>
        <p>محصولات فعال: <?= e(fa_num($activeProductsCount)) ?></p><p>مشتریان: <?= e(fa_num($customersCount)) ?></p>
    </div>
</section>
<section class="admin-card">
    <h2>بخش‌های مدیریت فروشگاه</h2>
    <p>از این بخش می‌توانید سفارش‌ها، محصولات، دسته‌بندی‌ها و تنظیمات پرداخت و ارسال را مدیریت کنید.</p>
    <nav class="admin-nav"><a class="admin-button" href="<?= e(url('/admin/reviews')) ?>">مدیریت دیدگاه‌ها<?= !empty($pendingReviewsCount) ? e(' (' . fa_num($pendingReviewsCount) . ' منتظر تأیید)') : '' ?></a><a class="admin-button" href="<?= e(url('/admin/homepage')) ?>">محتوای صفحه اصلی</a><a class="admin-button" href="<?= e(url('/admin/coupons')) ?>">مدیریت کدهای تخفیف</a><a class="admin-button" href="<?= e(url('/admin/users')) ?>">مدیریت مشتریان</a><a class="admin-button" href="<?= e(url('/admin/orders')) ?>">مدیریت سفارش‌ها<?= !empty($reviewCount) ? e(' (' . fa_num($reviewCount) . ' منتظر بررسی)') : '' ?></a><a class="admin-button" href="<?= e(url('/admin/products')) ?>">مدیریت محصولات و انبار</a><a class="admin-button" href="<?= e(url('/admin/categories')) ?>">مدیریت دسته‌ها</a><a class="admin-button admin-button--quiet" href="<?= e(url('/admin/settings')) ?>">تنظیمات پرداخت و ارسال</a><a class="admin-button admin-button--quiet" href="<?= e(url('/')) ?>">مشاهده سایت</a></nav>
</section>
