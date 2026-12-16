<?php
$summaryDiscount = (int) ($quote['discount_toman'] ?? 0);
$summaryShipping = isset($quote['shipping_toman']) ? (int) $quote['shipping_toman'] : null;
$summaryTotal = max(0, $subtotal - $summaryDiscount + ($summaryShipping ?? 0));
?>
<aside class="checkout-summary glass-card" aria-label="خلاصه سفارش">
    <details class="checkout-summary-details">
        <summary>
            <span>خلاصه سفارش <small>(<?= e(fa_num(count($items))) ?> قلم)</small></span>
            <span class="checkout-summary-details__meta">
                <strong data-live-total><?= e(toman($summaryTotal)) ?></strong>
                <svg class="checkout-summary-details__chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
            </span>
        </summary>
        <div class="checkout-summary__body">
            <div class="checkout-summary__items">
                <?php foreach ($items as $item): ?>
                    <article class="checkout-line checkout-line--compact">
                        <div class="checkout-line__detail">
                            <strong><?= e($item['name'] ?? 'محصول') ?></strong>
                            <?php if (!empty($item['variant_label'])): ?><small class="checkout-line__variant"><?= e($item['variant_label']) ?></small><?php endif; ?>
                            <span><?= e(fa_num((int) ($item['quantity'] ?? 0))) ?> عدد</span>
                        </div>
                        <b><?= e(toman((int) ($item['line_total'] ?? 0))) ?></b>
                    </article>
                <?php endforeach; ?>
            </div>
            <div class="checkout-total-row">
                <span>جمع اقلام</span>
                <strong><?= e(toman($subtotal)) ?></strong>
            </div>
            <div class="checkout-total-row">
                <span>هزینه ارسال</span>
                <strong data-live-shipping><?= $summaryShipping !== null ? e(toman($summaryShipping)) : 'پس از تأیید نشانی' ?></strong>
            </div>
            <div class="checkout-total-row checkout-total-row--discount" data-live-discount-row<?= $summaryDiscount > 0 ? '' : ' hidden' ?>>
                <span>تخفیف</span>
                <strong data-live-discount>− <?= e(toman($summaryDiscount)) ?></strong>
            </div>
            <div class="checkout-total-row checkout-total-row--grand">
                <span>مبلغ قابل پرداخت</span>
                <strong data-live-total-inner><?= e(toman($summaryTotal)) ?></strong>
            </div>
            <p class="checkout-summary__note">مبلغ نهایی پیش از پرداخت مجدداً توسط سرور تأیید می‌شود.</p>
        </div>
    </details>
</aside>
