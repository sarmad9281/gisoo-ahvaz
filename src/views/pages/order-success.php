<?php
$order = is_array($order ?? null) ? $order : [];
$items = is_array($order['items'] ?? null) ? $order['items'] : [];
$cardTransfer = is_array($cardTransfer ?? null) ? $cardTransfer : ['ready' => false];
?>
<section class="checkout-page container order-success-page">
    <div class="order-success glass-card">
        <span class="order-success__check" aria-hidden="true">✓</span>
        <span class="cart-page__eyebrow">تأیید سفارش</span>
        <h1>سفارش تو ثبت شد</h1>
        <p>کد سفارش</p>
        <strong class="order-success__number" dir="ltr"><?= e($order['order_no'] ?? '') ?></strong>
        <p class="order-success__status">وضعیت: در انتظار پرداخت و تأیید رسید</p>
    </div>

    <div class="checkout-columns order-success__columns">
        <section class="glass-card order-success__details">
            <h2>اطلاعات گیرنده و ارسال</h2>
            <dl>
                <div><dt>گیرنده</dt><dd><?= e($order['recipient_name'] ?? '') ?></dd></div>
                <div><dt>موبایل</dt><dd dir="ltr"><?= e($order['recipient_mobile'] ?? '') ?></dd></div>
                <div><dt>نشانی</dt><dd><?= e($order['province'] ?? '') ?>، <?= e($order['city'] ?? '') ?>، <?= e($order['address_line'] ?? '') ?></dd></div>
                <?php if (!empty($order['postal_code'])): ?><div><dt>کد پستی</dt><dd dir="ltr"><?= e($order['postal_code']) ?></dd></div><?php endif; ?>
                <div><dt>روش ارسال</dt><dd><?= ($order['shipping_method'] ?? '') === 'ahvaz_courier' ? 'پیک اهواز' : 'پست' ?></dd></div>
            </dl>
            <h2>اقلام سفارش</h2>
            <?php foreach ($items as $item): ?>
                <div class="order-success__item"><span><?= e($item['product_name'] ?? '') ?> × <?= e(fa_num((int) ($item['quantity'] ?? 0))) ?></span><strong><?= e(toman((int) ($item['line_total_toman'] ?? 0))) ?></strong></div>
            <?php endforeach; ?>
            <div class="checkout-total-row"><span>جمع اقلام</span><strong><?= e(toman((int) ($order['subtotal_toman'] ?? 0))) ?></strong></div>
            <div class="checkout-total-row"><span>هزینه‌ی ارسال</span><strong><?= e(toman((int) ($order['shipping_toman'] ?? 0))) ?></strong></div>
            <div class="checkout-total-row checkout-total-row--grand"><span>مبلغ کل</span><strong><?= e(toman((int) ($order['total_toman'] ?? 0))) ?></strong></div>
        </section>

        <?php if (!empty($cardTransfer['ready'])): ?>
            <section class="glass-card checkout-payment order-success__payment">
                <span class="cart-page__eyebrow">پرداخت کارت‌به‌کارت</span>
                <h2>مبلغ قابل واریز</h2>
                <strong class="order-success__amount"><?= e(toman((int) ($order['total_toman'] ?? 0))) ?></strong>
                <p>شماره کارت: <strong dir="ltr"><?= e($cardTransfer['card_number']) ?></strong></p>
                <p>صاحب کارت: <strong><?= e($cardTransfer['card_owner']) ?></strong></p>
                <small>مبلغ را واریز کن و رسید را نزد خود نگه دار. ثبت و بررسی رسید در مرحله‌ی بعد انجام می‌شود.</small>
            </section>
        <?php endif; ?>
    </div>
    <div class="checkout-actions"><a class="btn btn--primary" href="<?= e(url('/products')) ?>">ادامه‌ی خرید</a><a class="btn btn--outline" href="<?= e(url('/')) ?>">صفحه‌ی اصلی</a></div>
</section>
