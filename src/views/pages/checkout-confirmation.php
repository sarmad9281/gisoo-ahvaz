<?php
$summary = is_array($checkoutSummary ?? null) ? $checkoutSummary : ['items' => [], 'subtotal' => 0];
$items = is_array($summary['items'] ?? null) ? $summary['items'] : [];
$address = is_array($checkoutAddress ?? null) ? $checkoutAddress : [];
$shipping = is_array($checkoutShipping ?? null) ? $checkoutShipping : ['method' => 'post', 'label' => 'پست', 'cost' => 0];
$subtotal = (int) ($summary['subtotal'] ?? 0);
$total = (int) ($checkoutTotal ?? ($subtotal + (int) $shipping['cost']));
?>
<section class="checkout-page container checkout-confirmation">
    <header class="checkout-heading">
        <span class="cart-page__eyebrow">بازبینی پیش از ثبت</span>
        <h1>مبلغ نهایی سفارش</h1>
        <p>این مبلغ بر اساس نشانی زیر محاسبه شده است. برای تغییر شهر یا استان، به مرحله‌ی ویرایش برگرد.</p>
    </header>

    <div class="checkout-columns checkout-confirmation__columns">
        <section class="glass-card checkout-confirmation__details">
            <h2>نشانی ثبت‌شده برای این پیش‌نمایش</h2>
            <dl class="checkout-confirmation__address">
                <div><dt>گیرنده</dt><dd><?= e($address['recipient_name'] ?? '') ?></dd></div>
                <div><dt>موبایل</dt><dd dir="ltr"><?= e($address['recipient_mobile'] ?? '') ?></dd></div>
                <div><dt>استان و شهر</dt><dd><?= e($address['province'] ?? '') ?>، <?= e($address['city'] ?? '') ?></dd></div>
                <div><dt>آدرس</dt><dd><?= e($address['address_line'] ?? '') ?></dd></div>
                <?php if (!empty($address['postal_code'])): ?><div><dt>کد پستی</dt><dd dir="ltr"><?= e($address['postal_code']) ?></dd></div><?php endif; ?>
                <?php if (!empty($address['note'])): ?><div><dt>یادداشت</dt><dd><?= e($address['note']) ?></dd></div><?php endif; ?>
                <div><dt>روش ارسال</dt><dd><?= e($shipping['label']) ?></dd></div>
            </dl>

            <h2>اقلام سفارش</h2>
            <div class="checkout-summary__items">
                <?php foreach ($items as $item): ?>
                    <article class="checkout-line">
                        <div class="checkout-line__image"><img src="<?= e(asset((string) ($item['image'] ?? 'icons/3d/perfume.svg'))) ?>" alt=""></div>
                        <div class="checkout-line__detail">
                            <strong><?= e($item['name'] ?? 'محصول') ?></strong>
                            <span><?= e(fa_num((int) $item['quantity'])) ?> عدد × <?= e(toman((int) $item['current_price'])) ?></span>
                        </div>
                        <b><?= e(toman((int) $item['line_total'])) ?></b>
                    </article>
                <?php endforeach; ?>
            </div>
            <div class="checkout-total-row"><span>جمع اقلام</span><strong><?= e(toman($subtotal)) ?></strong></div>
            <?php if ((int)($checkoutDiscount ?? 0) > 0): ?><div class="checkout-total-row"><span>تخفیف (کد: <span dir="ltr"><?= e($checkoutCouponCode ?? '') ?></span>)</span><strong>− <?= e(toman((int)$checkoutDiscount)) ?></strong></div><?php endif; ?>
            <div class="checkout-total-row"><span>هزینه‌ی ارسال (<?= e($shipping['label']) ?>)</span><strong><?= e(toman((int) $shipping['cost'])) ?></strong></div>
            <div class="checkout-total-row checkout-total-row--grand"><span>مبلغ نهایی</span><strong><?= e(toman($total)) ?></strong></div>
        </section>

        <section class="glass-card checkout-confirmation__payment">
            <span class="cart-page__eyebrow">پرداخت کارت‌به‌کارت</span>
            <h2>مبلغ قابل واریز</h2>
            <strong class="order-success__amount"><?= e(toman($total)) ?></strong>
            <p>شماره کارت: <strong dir="ltr"><?= e($cardTransfer['card_number'] ?? '') ?></strong></p>
            <p>صاحب کارت: <strong><?= e($cardTransfer['card_owner'] ?? '') ?></strong></p>
            <small>مبلغ و هزینه‌ی ارسال در سمت سرور محاسبه شده‌اند. سفارش پس از تأیید نهایی ثبت می‌شود.</small>
            <form method="post" action="<?= e(url('/checkout')) ?>" class="checkout-confirmation__actions">
                <?= csrf_field() ?>
                <input type="hidden" name="preview_token" value="<?= e($checkoutPreviewToken ?? '') ?>">
                <button class="btn btn--primary checkout-submit" type="submit">تأیید و ثبت سفارش</button>
            </form>
            <a class="btn btn--outline checkout-confirmation__edit" href="<?= e(url('/checkout')) ?>">ویرایش نشانی و محاسبه‌ی دوباره</a>
        </section>
    </div>
</section>
