<?php
/** @var array<string,mixed> $accountUser @var array<int,array<string,mixed>> $recentOrders @var int $addressCount */
$currentAccountSection = 'home';
$statusLabels = ['pending'=>'در انتظار بررسی','awaiting_payment'=>'در انتظار پرداخت','processing'=>'در حال آماده‌سازی','shipped'=>'ارسال‌شده','completed'=>'تکمیل‌شده','cancelled'=>'لغوشده','refunded'=>'مرجوع‌شده'];
?>
<section class="account-page container">
    <header class="account-heading"><span class="eyebrow">حساب گیسو بیوتی</span><h1>سلام<?= trim((string) ($accountUser['name'] ?? '')) !== '' ? '، ' . e($accountUser['name']) : '' ?> ✨</h1><p>اطلاعات حساب، نشانی‌ها و سفارش‌هایت را از اینجا مدیریت کن.</p></header>
    <?php require __DIR__ . '/../partials/account-nav.php'; ?>
    <div class="account-grid">
        <section class="account-card account-welcome">
            <span class="account-card__icon" aria-hidden="true">♡</span><h2>خوش آمدی</h2>
            <p>شماره موبایل حساب</p><strong dir="ltr"><?= e($accountUser['mobile'] ?? '') ?></strong>
            <div class="account-actions"><a class="account-button" href="<?= e(url('/account/orders')) ?>">مشاهده سفارش‌ها</a><a class="account-button account-button--light" href="<?= e(url('/account/profile')) ?>">ویرایش نام</a></div>
        </section>
        <a class="account-card account-shortcut" href="<?= e(url('/account/addresses')) ?>"><span class="account-shortcut__number"><?= fa_num($addressCount) ?></span><span><strong>نشانی‌های من</strong><small>ذخیره و انتخاب نشانی پیش‌فرض</small></span><span aria-hidden="true">←</span></a>
        <a class="account-card account-shortcut" href="<?= e(url('/account/orders')) ?>"><span class="account-shortcut__number"><?= fa_num($orderCount) ?></span><span><strong>سفارش‌های من</strong><small>تاریخچه و پیگیری سفارش‌ها</small></span><span aria-hidden="true">←</span></a>
    </div>
    <section class="account-section">
        <div class="account-section__head"><h2>سفارش‌های اخیر</h2><a href="<?= e(url('/account/orders')) ?>">همه سفارش‌ها</a></div>
        <?php if ($recentOrders === []): ?>
            <div class="account-empty"><h3>هنوز سفارشی ثبت نکرده‌ای</h3><p>بعد از ثبت سفارش، وضعیت و جزئیات آن را همین‌جا می‌بینی.</p><a class="account-button" href="<?= e(url('/products')) ?>">دیدن محصولات</a></div>
        <?php else: ?>
            <div class="account-order-list">
                <?php foreach ($recentOrders as $order): ?>
                    <a class="account-order-row" href="<?= e(url('/account/orders/' . (int) $order['id'])) ?>"><span><strong><?= e($order['order_no']) ?></strong><small><?= e(fa_datetime($order['created_at'])) ?></small></span><span><?= e($statusLabels[$order['status']] ?? 'در حال بررسی') ?></span><strong><?= e(toman((int) $order['total_toman'])) ?></strong></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <form class="account-logout" action="<?= e(url('/auth/logout')) ?>" method="post"><?= csrf_field() ?><button class="account-text-button" type="submit">خروج از حساب</button></form>
</section>
