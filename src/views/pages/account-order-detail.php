<?php
/** @var array<string,mixed> $order */
$currentAccountSection = 'orders';
$statusLabels = ['pending'=>'در انتظار بررسی','awaiting_payment'=>'در انتظار پرداخت','processing'=>'در حال آماده‌سازی','shipped'=>'ارسال‌شده','completed'=>'تکمیل‌شده','cancelled'=>'لغوشده','refunded'=>'مرجوع‌شده'];
$paymentLabels = ['unpaid'=>'در انتظار ارسال رسید','pending'=>'رسید ارسال‌شده · در انتظار بررسی','paid'=>'پرداخت‌شده','rejected'=>'رسید ردشده','refunded'=>'بازپرداخت‌شده'];
?>
<section class="account-page container">
    <header class="account-heading"><span class="eyebrow">پیگیری سفارش</span><h1>جزئیات سفارش</h1><p>کد سفارش <strong><?= e($order['order_no']) ?></strong></p></header>
    <?php require __DIR__ . '/../partials/account-nav.php'; ?>
    <div class="account-order-detail">
        <section class="account-card account-detail-status"><div><span class="account-muted">وضعیت سفارش</span><strong><?= e($statusLabels[$order['status']] ?? 'در حال بررسی') ?></strong></div><div><span class="account-muted">وضعیت پرداخت</span><strong><?= e($paymentLabels[$order['payment_status']] ?? 'وضعیت در دست بررسی') ?></strong></div><div><span class="account-muted">تاریخ ثبت</span><strong><?= e(fa_datetime($order['created_at'])) ?></strong></div></section>
        <section class="account-card account-detail-section"><h2>نشانی ثبت‌شده برای این سفارش</h2><p><strong><?= e($order['recipient_name']) ?></strong> <span dir="ltr"><?= e($order['recipient_mobile']) ?></span></p><p><?= e($order['province']) ?>، <?= e($order['city']) ?></p><p><?= e($order['address_line']) ?></p><?php if (!empty($order['postal_code'])): ?><p>کد پستی: <?= e(fa_num($order['postal_code'])) ?></p><?php endif; ?></section>
        <section class="account-card account-detail-section"><h2>اقلام سفارش</h2><div class="account-detail-items"><?php foreach ($order['items'] as $item): ?><div class="account-detail-item"><span><strong><?= e($item['product_name']) ?></strong><?php if (!empty($item['variant_label'])): ?><small class="variant-label-pill"><?= e($item['variant_label']) ?></small><?php endif; ?><small>تعداد: <?= fa_num((int) $item['quantity']) ?> × <?= e(toman((int) $item['unit_price_toman'])) ?></small></span><strong><?= e(toman((int) $item['line_total_toman'])) ?></strong></div><?php endforeach; ?></div><dl class="account-totals"><div><dt>جمع اقلام</dt><dd><?= e(toman((int) $order['subtotal_toman'])) ?></dd></div><?php if ((int) $order['discount_toman'] > 0): ?><div><dt>تخفیف</dt><dd><?= e(toman((int) $order['discount_toman'])) ?></dd></div><?php endif; ?><div><dt>هزینه ارسال</dt><dd><?= e(toman((int) $order['shipping_toman'])) ?></dd></div><div class="account-totals__grand"><dt>مبلغ کل</dt><dd><?= e(toman((int) $order['total_toman'])) ?></dd></div></dl></section>
        <?php require __DIR__ . '/../partials/order-payment.php'; ?>
        <section class="account-card account-detail-section"><h2>روش ارسال</h2><p><?= (string) $order['shipping_method'] === 'ahvaz_courier' ? 'پیک اهواز' : 'پست' ?></p></section>
    </div>
    <a class="account-cancel-link" href="<?= e(url('/account/orders')) ?>">بازگشت به سفارش‌ها</a>
</section>
