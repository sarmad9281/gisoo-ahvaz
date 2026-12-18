<?php
/** @var array<string,mixed> $accountUser @var array<int,array<string,mixed>> $recentOrders @var int $addressCount */
$currentAccountSection = 'home';
$statusLabels = ['pending'=>'در انتظار بررسی','awaiting_payment'=>'در انتظار پرداخت','processing'=>'در حال آماده‌سازی','shipped'=>'ارسال‌شده','completed'=>'تکمیل‌شده','cancelled'=>'لغوشده','refunded'=>'مرجوع‌شده'];
$statusColors = ['pending'=>'warning','awaiting_payment'=>'warning','processing'=>'plum','shipped'=>'info','completed'=>'success','cancelled'=>'danger','refunded'=>'danger'];
?>
<section class="account-page container">
    <header class="account-heading"><h1>سلام<?= trim((string) ($accountUser['name'] ?? '')) !== '' ? '، ' . e($accountUser['name']) : '' ?></h1><p>اطلاعات حساب، نشانی‌ها و سفارش‌های خود را در این بخش مدیریت کنید.</p></header>
    <?php require __DIR__ . '/../partials/account-nav.php'; ?>
    <div class="account-grid">
        <section class="account-card account-welcome">
            <div class="account-welcome__head"><span class="account-welcome__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg></span><div><h2>خوش آمدید</h2><p>شماره موبایل حساب</p><strong class="account-welcome__mobile" dir="ltr"><?= e($accountUser['mobile'] ?? '') ?></strong></div></div>
            <div class="account-actions"><a class="account-button" href="<?= e(url('/account/orders')) ?>">پیگیری سفارش‌ها</a><a class="account-button account-button--light" href="<?= e(url('/account/profile')) ?>">ویرایش نام</a></div>
        </section>
        <div class="account-stats"><a class="account-card account-shortcut" href="<?= e(url('/account/addresses')) ?>"><span class="account-shortcut__number"><?= e(fa_num($addressCount)) ?></span><span><strong>نشانی‌های من</strong><small>نشانی ثبت‌شده</small></span></a>
        <a class="account-card account-shortcut" href="<?= e(url('/account/orders')) ?>"><span class="account-shortcut__number"><?= e(fa_num($orderCount)) ?></span><span><strong>سفارش‌های من</strong><small>سفارش ثبت‌شده</small></span></a></div>
    </div>
    <section class="account-section">
        <div class="account-section__head"><h2>سفارش‌های اخیر</h2><a href="<?= e(url('/account/orders')) ?>">همه سفارش‌ها</a></div>
        <?php if ($recentOrders === []): ?>
            <div class="account-empty"><h3>هنوز سفارشی ثبت نکرده‌اید</h3><p>پس از ثبت سفارش، وضعیت و جزئیات آن در این بخش نمایش داده می‌شود.</p><a class="account-button" href="<?= e(url('/products')) ?>">دیدن محصولات</a></div>
        <?php else: ?>
            <div class="account-order-list">
                <?php foreach ($recentOrders as $order): ?>
                    <a class="account-order-row" href="<?= e(url('/account/orders/' . (int) $order['id'])) ?>"><span><strong dir="ltr"><?= e($order['order_no']) ?></strong><small><?= e(fa_datetime($order['created_at'])) ?></small><small class="account-order-next"><?= e(order_tracking_hint($order)) ?></small></span><span class="account-status-pill account-status-pill--<?= e($statusColors[$order['status']] ?? 'warning') ?>"><?= e($statusLabels[$order['status']] ?? 'در حال بررسی') ?></span><strong class="account-order-row__total"><?= e(toman((int) $order['total_toman'])) ?></strong></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <form class="account-logout" action="<?= e(url('/auth/logout')) ?>" method="post"><?= csrf_field() ?><button class="account-text-button" type="submit">خروج از حساب</button></form>
</section>
