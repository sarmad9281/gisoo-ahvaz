<?php
/** @var array<string,mixed> $orderPage */
$currentAccountSection = 'orders';
$paymentLabels = ['unpaid'=>'در انتظار ارسال رسید','pending'=>'رسید ارسال‌شده · در انتظار بررسی','paid'=>'پرداخت‌شده','rejected'=>'رسید ردشده','refunded'=>'بازپرداخت‌شده'];
$statusLabels = ['pending'=>'در انتظار بررسی','awaiting_payment'=>'در انتظار پرداخت','processing'=>'در حال آماده‌سازی','shipped'=>'ارسال‌شده','completed'=>'تکمیل‌شده','cancelled'=>'لغوشده','refunded'=>'مرجوع‌شده'];
?>
<section class="account-page container">
    <header class="account-heading"><span class="eyebrow">تاریخچه خرید</span><h1>پیگیری سفارش</h1><p>شماره سفارش و وضعیت ارسال اینجاست.</p></header>
    <?php require __DIR__ . '/../partials/account-nav.php'; ?>
    <?php if ($orderPage['items'] === []): ?>
        <div class="account-empty"><h2>هنوز سفارشی نداری</h2><p>پس از ثبت سفارش، کد و جزئیات سفارش‌ها در این صفحه نمایش داده می‌شود.</p><a class="account-button" href="<?= e(url('/products')) ?>">دیدن محصولات</a></div>
    <?php else: ?>
        <div class="account-order-list account-order-list--full">
            <?php foreach ($orderPage['items'] as $order): ?>
                <article class="account-card account-order-card">
                    <div class="account-order-card__top"><div><span class="account-muted">کد سفارش</span><strong><?= e($order['order_no']) ?></strong></div><span class="account-badge"><?= e($statusLabels[$order['status']] ?? 'در حال بررسی') ?></span></div>
                    <p class="account-order-next"><?= e(order_tracking_hint($order)) ?></p><p><?= e($paymentLabels[$order['payment_status']] ?? '') ?></p><div class="account-order-card__facts"><span><?= e(fa_datetime($order['created_at'])) ?></span><span><?= (string) $order['shipping_method'] === 'ahvaz_courier' ? 'پیک اهواز' : 'پست' ?></span><strong><?= e(toman((int) $order['total_toman'])) ?></strong></div>
                    <a class="account-button account-button--small account-button--light" href="<?= e(url('/account/orders/' . (int) $order['id'])) ?>">جزئیات و پیگیری</a>
                </article>
            <?php endforeach; ?>
        </div>
        <?php if ($orderPage['pages'] > 1): ?><nav class="account-pagination" aria-label="صفحه‌بندی سفارش‌ها"><?php if ($orderPage['page'] > 1): ?><a href="<?= e(url('/account/orders?page=' . ($orderPage['page'] - 1))) ?>">صفحه قبل</a><?php endif; ?><span>صفحه <?= fa_num($orderPage['page']) ?> از <?= fa_num($orderPage['pages']) ?></span><?php if ($orderPage['page'] < $orderPage['pages']): ?><a href="<?= e(url('/account/orders?page=' . ($orderPage['page'] + 1))) ?>">صفحه بعد</a><?php endif; ?></nav><?php endif; ?>
    <?php endif; ?>
</section>
