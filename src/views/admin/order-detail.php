<?php
$statuses = ['pending' => 'در انتظار بررسی', 'awaiting_payment' => 'در انتظار پرداخت', 'processing' => 'در حال آماده‌سازی', 'shipped' => 'ارسال‌شده', 'completed' => 'تکمیل‌شده', 'cancelled' => 'لغوشده', 'refunded' => 'مرجوع‌شده'];
$statusColors = ['pending'=>'warning','awaiting_payment'=>'info','processing'=>'plum','shipped'=>'info','completed'=>'success','cancelled'=>'danger','refunded'=>'danger'];
$paymentColors = ['unpaid'=>'neutral','pending'=>'warning','paid'=>'success','rejected'=>'danger','refunded'=>'neutral'];
$stockColors = ['none'=>'neutral','deducted'=>'warning','restored'=>'success'];
$payments = ['unpaid' => 'در انتظار ارسال رسید', 'pending' => 'رسید ارسال‌شده · در انتظار بررسی', 'paid' => 'پرداخت‌شده', 'rejected' => 'رسید ردشده', 'refunded' => 'بازپرداخت‌شده'];
$stock = ['none' => 'ثبت نشده', 'deducted' => 'کم شده از انبار', 'restored' => 'برگردانده شده به انبار'];
$meta = json_decode((string) ($order['payment_meta_json'] ?? ''), true);
$meta = is_array($meta) ? $meta : [];
$id = (int) $order['id'];
?>
<header class="admin-head">
    <div><div class="admin-brand"><a href="<?= e(url('/admin/orders')) ?>">گیسو بیوتی · مدیریت سفارش‌ها</a></div><h1>جزئیات سفارش <span dir="ltr"><?= e($order['order_no']) ?></span></h1></div>
    <nav class="admin-nav admin-no-print"><button class="admin-button" type="button" data-print-page>چاپ فاکتور</button><a class="admin-button admin-button--quiet" href="<?= e(url('/admin/orders')) ?>">بازگشت به سفارش‌ها</a></nav>
</header>
<?php if (is_string($notice) && $notice !== ''): ?><div class="admin-notice" role="status"><?= e($notice) ?></div><?php endif; ?>
<div class="admin-detail-grid"><div><section class="admin-card" style="overflow-wrap:anywhere">
    <div class="admin-meta-grid">
        <div class="admin-meta-item"><strong>تاریخ</strong><br><?= e(fa_datetime($order['created_at'], true, true)) ?></div>
        <div class="admin-meta-item"><strong>وضعیت سفارش</strong><br><span class="admin-badge admin-badge--<?= e($order['status'] === 'awaiting_payment' && $order['payment_status'] === 'pending' ? 'warning' : ($statusColors[$order['status']] ?? 'neutral')) ?>"><?= e($statuses[$order['status']] ?? $order['status']) ?></span></div>
        <div class="admin-meta-item"><strong>وضعیت پرداخت</strong><br><span class="admin-badge admin-badge--<?= e($paymentColors[$order['payment_status']] ?? 'neutral') ?>"><?= e($payments[$order['payment_status']] ?? $order['payment_status']) ?></span></div>
        <div class="admin-meta-item"><strong>وضعیت موجودی</strong><br><span class="admin-badge admin-badge--<?= e($stockColors[$order['stock_state']] ?? 'neutral') ?>"><?= e($stock[$order['stock_state']] ?? 'ثبت نشده') ?></span></div>
    </div>
    <h2 style="margin-top:18px">گیرنده و ارسال</h2>
    <p><strong><?= e($order['recipient_name']) ?></strong> · <span dir="ltr"><?= e($order['recipient_mobile']) ?></span></p>
    <p><?= e($order['province']) ?>، <?= e($order['city']) ?>، <?= e($order['address_line']) ?> <button type="button" class="admin-button admin-button--quiet admin-button--sm admin-no-print" data-copy-text="<?= e($order['province'].'، '.$order['city'].'، '.$order['address_line']) ?>">کپی آدرس</button></p>
    <p>کد پستی: <span dir="ltr"><?= e($order['postal_code'] ?? '—') ?></span> <?php if (!empty($order['postal_code'])): ?><button type="button" class="admin-button admin-button--quiet admin-button--sm admin-no-print" data-copy-text="<?= e($order['postal_code']) ?>">کپی کد پستی</button><?php endif; ?> · روش ارسال: <?= e($order['shipping_method'] === 'ahvaz_courier' ? 'پیک اهواز' : 'پست') ?></p>
    <?php if (!empty($order['note'])): ?><p><strong>یادداشت مشتری:</strong> <?= e($order['note']) ?></p><?php endif; ?>
    <h2 style="margin-top:18px">اقلام سفارش</h2>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>محصول</th><th>تعداد</th><th>قیمت واحد</th><th>جمع</th></tr></thead><tbody>
    <?php foreach ($order['items'] as $item): ?><tr><td><?= e($item['product_name']) ?><?php if (!empty($item['variant_label'])): ?> <small class="variant-label-pill"><?= e($item['variant_label']) ?></small><?php endif; ?></td><td><?= e(fa_num((int)$item['quantity'])) ?></td><td><?= e(toman((int)$item['unit_price_toman'])) ?></td><td><?= e(toman((int)$item['line_total_toman'])) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <div class="admin-totals">جمع اقلام: <?= e(toman((int) $order['subtotal_toman'])) ?>
        <?php if ((int) $order['discount_toman'] > 0): ?> · تخفیف: <?= e(toman((int) $order['discount_toman'])) ?><?php if (!empty($meta['coupon_code'])): ?> (کد: <span dir="ltr"><?= e($meta['coupon_code']) ?></span>)<?php endif; ?><?php endif; ?>
        · ارسال: <?= e(toman((int) $order['shipping_toman'])) ?>
        · <strong>مبلغ کل: <?= e(toman((int) $order['total_toman'])) ?></strong>
    </div>
</section></div><div>
<section class="admin-card" style="overflow-wrap:anywhere">
    <h2>پرداخت و رسید</h2>
    <?php if (!empty($meta['card_number'])): ?>
        <p>کارت ثبت‌شده برای این سفارش: <strong dir="ltr"><?= e($meta['card_number']) ?></strong> · <?= e($meta['card_owner'] ?? '') ?></p>
    <?php endif; ?>
    <?php if (!empty($order['payment_ref_id'])): ?>
        <p>شماره پیگیری: <strong dir="ltr"><?= e($order['payment_ref_id']) ?></strong></p>
    <?php endif; ?>
    <?php if (!empty($meta['reject_reason'])): ?>
        <div class="admin-alert">دلیل رد قبلی: <?= e($meta['reject_reason']) ?></div>
    <?php endif; ?>
    <?php if (!empty($order['payment_receipt_image'])): ?>
        <p style="margin-top:12px">
            <a href="<?= e(url('/admin/orders/' . $id . '/receipt')) ?>" target="_blank" rel="noopener">
                <img style="display:block;max-width:100%;max-height:360px;border-radius:12px;border:1px solid #ddd0ea;margin-bottom:8px" src="<?= e(url('/admin/orders/' . $id . '/receipt')) ?>" alt="رسید پرداخت">
                باز کردن تصویر کامل
            </a>
        </p>
    <?php else: ?>
        <p class="admin-hint">هنوز تصویری برای رسید ارسال نشده است.</p>
    <?php endif; ?>
    <?php if ($order['status'] === 'awaiting_payment' && $order['payment_status'] === 'pending'): ?>
        <form method="post" action="<?= e(url('/admin/orders/' . $id . '/payment')) ?>" class="admin-actions">
            <?= admin_csrf_field() ?>
            <input type="hidden" name="action" value="approve">
            <button class="admin-button" type="submit">تأیید پرداخت</button>
        </form>
        <form method="post" action="<?= e(url('/admin/orders/' . $id . '/payment')) ?>" style="margin-top:16px">
            <?= admin_csrf_field() ?>
            <input type="hidden" name="action" value="reject">
            <label class="admin-label" for="reject-reason">دلیل رد (اختیاری — برای مشتری نمایش داده می‌شود)</label>
            <input class="admin-input" id="reject-reason" name="reject_reason" maxlength="300" placeholder="مثلاً مبلغ واریزی با فاکتور مطابقت ندارد">
            <div class="admin-actions"><button class="admin-button admin-button--danger" type="submit">رد رسید</button></div>
        </form>
    <?php endif; ?>
</section>
<section class="admin-card">
    <h2>تغییر وضعیت سفارش</h2>
    <?php $next = OrderManagement::TRANSITIONS[$order['status']] ?? []; ?>
    <?php if ($next === []): ?>
        <p>این سفارش در وضعیت نهایی است و قابل تغییر نیست.</p>
    <?php else: ?>
        <p class="admin-hint">در صورت تغییر وضعیت به «لغوشده» یا «مرجوع‌شده»، موجودی کالاهایی که هنگام ثبت سفارش کم شده‌اند به‌صورت خودکار به انبار برگردانده می‌شود.</p>
        <form method="post" action="<?= e(url('/admin/orders/' . $id . '/status')) ?>">
            <?= admin_csrf_field() ?>
            <select class="admin-input" name="status" aria-label="وضعیت جدید سفارش">
                <?php foreach ($next as $value): ?>
                    <option value="<?= e($value) ?>"><?= e($statuses[$value]) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="admin-actions"><button class="admin-button" type="submit">ثبت وضعیت</button></div>
        </form>
    <?php endif; ?>
</section>

</div></div>
