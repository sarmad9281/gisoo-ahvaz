<?php
$filters = ['all'=>'همه','review'=>'منتظر بررسی رسید','awaiting_payment'=>'در انتظار ارسال رسید','processing'=>'در حال آماده‌سازی','shipped'=>'ارسال‌شده','completed'=>'تکمیل‌شده','cancelled'=>'لغو / مرجوع‌شده'];
$statuses = ['pending'=>'در انتظار بررسی','awaiting_payment'=>'در انتظار پرداخت','processing'=>'در حال آماده‌سازی','shipped'=>'ارسال‌شده','completed'=>'تکمیل‌شده','cancelled'=>'لغوشده','refunded'=>'مرجوع‌شده'];
$payments = ['unpaid'=>'در انتظار ارسال رسید','pending'=>'رسید ارسال‌شده · در انتظار بررسی','paid'=>'پرداخت‌شده','rejected'=>'رسید ردشده','refunded'=>'بازپرداخت‌شده'];
?>
<header class="admin-head"><h1>مدیریت سفارش‌ها</h1><a href="<?= e(url('/admin')) ?>">پنل اصلی</a></header>
<section class="admin-card">
<nav class="admin-nav"><?php foreach ($filters as $key=>$label): ?><a href="<?= e(url('/admin/orders?filter=' . rawurlencode($key) . '&q=' . rawurlencode($query))) ?>"><?= e($label) ?></a><?php endforeach; ?></nav>
<form method="get" action="<?= e(url('/admin/orders')) ?>" class="admin-actions"><input type="hidden" name="filter" value="<?= e($filter) ?>"><input class="admin-input" name="q" value="<?= e($query) ?>" placeholder="کد سفارش، موبایل یا نام"><button class="admin-button">جستجو</button></form>
</section>
<?php foreach ($orderPage['items'] as $order): ?>
<article class="admin-card" style="overflow-wrap:anywhere">
<h2><?= e($order['order_no']) ?></h2><p><?= e($order['recipient_name']) ?> · <span dir="ltr"><?= e($order['recipient_mobile']) ?></span></p>
<p><?= e(toman((int)$order['total_toman'])) ?> · <?= e($statuses[$order['status']] ?? $order['status']) ?> · <?= e($payments[$order['payment_status']] ?? $order['payment_status']) ?></p>
<p><?= e($order['created_at']) ?><?= !empty($order['payment_receipt_image']) ? ' · دارای رسید' : '' ?></p>
<a class="admin-button" href="<?= e(url('/admin/orders/' . (int)$order['id'])) ?>">مشاهده جزئیات</a>
</article>
<?php endforeach; ?>
<nav class="admin-nav"><?php for ($p=1;$p<=$orderPage['pages'];$p++): ?><a href="<?= e(url('/admin/orders?filter=' . rawurlencode($filter) . '&q=' . rawurlencode($query) . '&page=' . $p)) ?>"><?= e(fa_num($p)) ?></a><?php endfor; ?></nav>
