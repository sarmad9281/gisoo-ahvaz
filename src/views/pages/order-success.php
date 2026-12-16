<?php
$order = is_array($order ?? null) ? $order : [];
$items = is_array($order['items'] ?? null) ? $order['items'] : [];
$cardTransfer = is_array($cardTransfer ?? null) ? $cardTransfer : ['ready' => false];
$paymentStatus = (string) ($order['payment_status'] ?? '');
$successHeadline = match ($paymentStatus) {
    'pending' => 'سفارش و رسیدت ثبت شد!',
    'paid' => 'سفارش تو تأیید شد!',
    default => 'سفارش تو ثبت شد',
};
$successStatusText = match ($paymentStatus) {
    'pending' => 'رسیدت با موفقیت رسید! فروشگاه بررسیش می‌کنه و خیلی زود آماده‌سازی شروع می‌شه.',
    'paid' => 'پرداخت تأیید شده است.',
    'rejected' => 'رسید قبلی رد شده؛ لطفاً رسید جدید ارسال کنید.',
    default => 'در انتظار واریز و ارسال رسید پرداخت.',
};
?>
<section class="checkout-page container order-success-page">
    <?php $progressStep = 3; require __DIR__ . '/../partials/checkout-progress.php'; ?>
    <div class="order-success glass-card">
        <span class="order-success__check" aria-hidden="true">✓</span>
        <span class="cart-page__eyebrow">تأیید سفارش</span>
        <h1><?= e($successHeadline) ?></h1>
        <p>کد سفارش</p>
        <div class="order-success__code-row">
            <strong class="order-success__number" dir="ltr"><?= e((string) ($order['order_no'] ?? '')) ?></strong>
            <button type="button" class="checkout-pill-btn" data-copy="<?= e((string) ($order['order_no'] ?? '')) ?>">کپی کد سفارش</button>
        </div>
        <p class="order-success__status"><?= e($successStatusText) ?></p>
    </div>

    <div class="checkout-columns order-success__columns">
        <section class="glass-card order-success__details">
            <h2>اطلاعات گیرنده و ارسال</h2>
            <dl>
                <div><dt>گیرنده</dt><dd><?= e((string) ($order['recipient_name'] ?? '')) ?></dd></div>
                <div><dt>موبایل</dt><dd dir="ltr"><?= e((string) ($order['recipient_mobile'] ?? '')) ?></dd></div>
                <div><dt>نشانی</dt><dd><?= e((string) ($order['province'] ?? '')) ?>، <?= e((string) ($order['city'] ?? '')) ?>، <?= e((string) ($order['address_line'] ?? '')) ?></dd></div>
                <?php if (!empty($order['postal_code'])): ?><div><dt>کد پستی</dt><dd dir="ltr"><?= e((string) $order['postal_code']) ?></dd></div><?php endif; ?>
                <div><dt>روش ارسال</dt><dd><?= ($order['shipping_method'] ?? '') === 'ahvaz_courier' ? 'پیک اهواز' : 'پست' ?></dd></div>
            </dl>
            <h2>اقلام سفارش</h2>
            <?php foreach ($items as $item): ?>
                <div class="order-success__item">
                    <span><?= e((string) ($item['product_name'] ?? '')) ?><?php if (!empty($item['variant_label'])): ?> <small class="variant-label-pill"><?= e($item['variant_label']) ?></small><?php endif; ?> × <?= e(fa_num((int) ($item['quantity'] ?? 0))) ?></span>
                    <strong><?= e(toman((int) ($item['line_total_toman'] ?? 0))) ?></strong>
                </div>
            <?php endforeach; ?>
            <div class="checkout-total-row"><span>جمع اقلام</span><strong><?= e(toman((int) ($order['subtotal_toman'] ?? 0))) ?></strong></div>
            <?php if ((int) ($order['discount_toman'] ?? 0) > 0): ?><div class="checkout-total-row checkout-total-row--discount"><span>تخفیف</span><strong>− <?= e(toman((int) $order['discount_toman'])) ?></strong></div><?php endif; ?>
            <div class="checkout-total-row"><span>هزینه‌ی ارسال</span><strong><?= e(toman((int) ($order['shipping_toman'] ?? 0))) ?></strong></div>
            <div class="checkout-total-row checkout-total-row--grand"><span>مبلغ کل</span><strong><?= e(toman((int) ($order['total_toman'] ?? 0))) ?></strong></div>
        </section>

        <?php $paymentBoxContext = 'success'; require __DIR__ . '/../partials/order-payment.php'; ?>
    </div>

    <div class="checkout-actions">
        <a class="btn btn--primary" href="<?= e(url('/account/orders/' . (int) ($order['id'] ?? 0))) ?>">مشاهده جزئیات سفارش و پیگیری</a>
        <a class="btn btn--outline" href="<?= e(url('/products')) ?>">ادامه‌ی خرید</a>
        <a class="btn btn--outline" href="<?= e(url('/')) ?>">صفحه‌ی اصلی</a>
    </div>
</section>
