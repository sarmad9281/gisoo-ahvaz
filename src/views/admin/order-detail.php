<?php
$statuses = ['pending'=>'در انتظار بررسی','awaiting_payment'=>'در انتظار پرداخت','processing'=>'در حال آماده‌سازی','shipped'=>'ارسال‌شده','completed'=>'تکمیل‌شده','cancelled'=>'لغوشده','refunded'=>'مرجوع‌شده'];
$payments = ['unpaid'=>'در انتظار ارسال رسید','pending'=>'رسید ارسال‌شده · در انتظار بررسی','paid'=>'پرداخت‌شده','rejected'=>'رسید ردشده','refunded'=>'بازپرداخت‌شده'];
$stock = ['none'=>'ثبت نشده','deducted'=>'کم شده از انبار','restored'=>'برگردانده شده به انبار'];
$meta = json_decode((string)($order['payment_meta_json'] ?? ''),true); $meta = is_array($meta) ? $meta : [];
$id = (int)$order['id'];
?>
<header class="admin-head"><h1>جزئیات سفارش <?= e($order['order_no']) ?></h1><a href="<?= e(url('/admin/orders')) ?>">بازگشت به سفارش‌ها</a></header>
<?php if (is_string($notice) && $notice !== ''): ?><p class="admin-notice"><?= e($notice) ?></p><?php endif; ?>
<section class="admin-card" style="overflow-wrap:anywhere">
<p>تاریخ: <?= e($order['created_at']) ?> · وضعیت: <?= e($statuses[$order['status']] ?? $order['status']) ?> · پرداخت: <?= e($payments[$order['payment_status']] ?? $order['payment_status']) ?></p>
<p>موجودی: <?= e($stock[$order['stock_state']] ?? 'ثبت نشده') ?></p>
<h2>گیرنده و ارسال</h2><p><?= e($order['recipient_name']) ?> · <span dir="ltr"><?= e($order['recipient_mobile']) ?></span></p>
<p><?= e($order['province']) ?>، <?= e($order['city']) ?>، <?= e($order['address_line']) ?></p>
<p>کد پستی: <?= e($order['postal_code'] ?? '') ?> · روش ارسال: <?= e($order['shipping_method'] === 'ahvaz_courier' ? 'پیک اهواز' : 'پست') ?></p>
<p>یادداشت: <?= e($order['note'] ?? '') ?></p>
<h2>اقلام سفارش</h2><?php foreach ($order['items'] as $item): ?><p><?= e($item['product_name']) ?> · <?= e(fa_num((int)$item['quantity'])) ?> × <?= e(toman((int)$item['unit_price_toman'])) ?> = <?= e(toman((int)$item['line_total_toman'])) ?></p><?php endforeach; ?>
<p>جمع اقلام: <?= e(toman((int)$order['subtotal_toman'])) ?> · تخفیف: <?= e(toman((int)$order['discount_toman'])) ?> · ارسال: <?= e(toman((int)$order['shipping_toman'])) ?> · مبلغ کل: <?= e(toman((int)$order['total_toman'])) ?></p>
</section>
<section class="admin-card"><h2>پرداخت و رسید</h2>
<?php if (!empty($meta['card_number'])): ?><p>کارت سفارش: <span dir="ltr"><?= e($meta['card_number']) ?></span> · <?= e($meta['card_owner'] ?? '') ?></p><?php endif; ?>
<?php if (!empty($order['payment_ref_id'])): ?><p>شماره پیگیری: <?= e($order['payment_ref_id']) ?></p><?php endif; ?>
<?php if (!empty($meta['reject_reason'])): ?><p>دلیل رد: <?= e($meta['reject_reason']) ?></p><?php endif; ?>
<?php if (!empty($order['payment_receipt_image'])): ?><a href="<?= e(url('/admin/orders/' . $id . '/receipt')) ?>" target="_blank" rel="noopener"><img style="display:block;max-width:100%;max-height:360px" src="<?= e(url('/admin/orders/' . $id . '/receipt')) ?>" alt="رسید پرداخت">باز کردن تصویر کامل</a><?php endif; ?>
<?php if ($order['status'] === 'awaiting_payment' && $order['payment_status'] === 'pending'): ?>
<form method="post" action="<?= e(url('/admin/orders/' . $id . '/payment')) ?>" class="admin-actions"><?= admin_csrf_field() ?><input type="hidden" name="action" value="approve"><button class="admin-button">تأیید پرداخت</button></form>
<form method="post" action="<?= e(url('/admin/orders/' . $id . '/payment')) ?>" class="admin-actions"><?= admin_csrf_field() ?><input type="hidden" name="action" value="reject"><label>دلیل رد (اختیاری)<input class="admin-input" name="reject_reason" maxlength="300"></label><button class="admin-button admin-button--quiet">رد رسید</button></form>
<?php endif; ?></section>
<section class="admin-card"><h2>تغییر وضعیت سفارش</h2>
<?php $next = OrderManagement::TRANSITIONS[$order['status']] ?? []; if ($next === []): ?><p>این سفارش در وضعیت نهایی است و قابل تغییر نیست.</p>
<?php else: ?><p>در صورت کم‌شدن موجودی هنگام ثبت، موجودی کالاها به انبار برگردانده می‌شود.</p>
<form method="post" action="<?= e(url('/admin/orders/' . $id . '/status')) ?>"><?= admin_csrf_field() ?><select class="admin-input" name="status"><?php foreach ($next as $value): ?><option value="<?= e($value) ?>"><?= e($statuses[$value]) ?></option><?php endforeach; ?></select><div class="admin-actions"><button class="admin-button">ثبت وضعیت</button></div></form><?php endif; ?></section>
