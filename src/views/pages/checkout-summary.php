<aside class="checkout-summary glass-card" aria-label="خلاصه سفارش">
    <h2>خلاصه‌ی سفارش</h2>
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
    <div class="checkout-total-row"><span>هزینه‌ی ارسال<?= $hasPlace ? ' (' . e($checkoutShipping['label']) . ')' : '' ?></span><strong><?= $hasPlace ? e(toman($shippingCost)) : (!$ready ? 'در مرحله‌ی ثبت سفارش محاسبه می‌شود' : 'بعد از انتخاب شهر محاسبه می‌شود') ?></strong></div>
    <div class="checkout-total-row checkout-total-row--grand"><span>مبلغ نهایی<?= $hasPlace ? '' : ' + هزینه ارسال' ?></span><strong><?= $hasPlace ? e(toman($grandTotal)) : e(toman($subtotal)) ?></strong></div>
</aside>
