<?php
$filters = ['all' => 'همه', 'review' => 'منتظر بررسی رسید', 'awaiting_payment' => 'در انتظار ارسال رسید', 'processing' => 'در حال آماده‌سازی', 'shipped' => 'ارسال‌شده', 'completed' => 'تکمیل‌شده', 'cancelled' => 'لغو / مرجوع‌شده'];
$statuses = ['pending' => 'در انتظار بررسی', 'awaiting_payment' => 'در انتظار پرداخت', 'processing' => 'در حال آماده‌سازی', 'shipped' => 'ارسال‌شده', 'completed' => 'تکمیل‌شده', 'cancelled' => 'لغوشده', 'refunded' => 'مرجوع‌شده'];
$statusColors = ['pending'=>'warning','awaiting_payment'=>'info','processing'=>'plum','shipped'=>'info','completed'=>'success','cancelled'=>'danger','refunded'=>'danger'];
$paymentColors = ['unpaid'=>'neutral','pending'=>'warning','paid'=>'success','rejected'=>'danger','refunded'=>'neutral'];
$payments = ['unpaid' => 'در انتظار ارسال رسید', 'pending' => 'رسید ارسال‌شده · در انتظار بررسی', 'paid' => 'پرداخت‌شده', 'rejected' => 'رسید ردشده', 'refunded' => 'بازپرداخت‌شده'];
?>
<header class="admin-head">
    <div><div class="admin-brand"><a href="<?= e(url('/admin')) ?>">گیسو بیوتی · مدیریت فروشگاه</a></div><h1>مدیریت سفارش‌ها</h1></div>
    <a class="admin-button admin-button--quiet" href="<?= e(url('/admin')) ?>">پنل اصلی</a>
</header>
<section class="admin-card">
    <nav class="admin-tabs" aria-label="فیلتر وضعیت سفارش‌ها">
        <?php foreach ($filters as $key => $label): ?>
            <a class="<?= $filter === $key ? 'is-active' : '' ?>" href="<?= e(url('/admin/orders?filter=' . rawurlencode($key) . '&q=' . rawurlencode($query))) ?>"><?= e($label) ?> (<?= e(fa_num($filterCounts[$key] ?? 0)) ?>)</a>
        <?php endforeach; ?>
    </nav>
    <form method="get" action="<?= e(url('/admin/orders')) ?>" class="admin-search-row">
        <input type="hidden" name="filter" value="<?= e($filter) ?>">
        <input class="admin-input" name="q" value="<?= e($query) ?>" placeholder="جستجو با کد سفارش، موبایل یا نام گیرنده">
        <button class="admin-button" type="submit">جستجو</button>
    </form>
</section>
<?php if ($orderPage['items'] === []): ?>
    <section class="admin-card">
        <p>سفارشی با این فیلتر یا جستجو پیدا نشد.</p>
    </section>
<?php else: ?>
    <?php foreach ($orderPage['items'] as $order): ?>
        <article class="admin-card" style="overflow-wrap:anywhere">
            <h2 dir="ltr" style="text-align:right"><?= e($order['order_no']) ?></h2>
            <p><?= e($order['recipient_name']) ?> · <span dir="ltr"><?= e($order['recipient_mobile']) ?></span></p>
            <p><strong><?= e(toman((int) $order['total_toman'])) ?></strong> · <span class="admin-badge admin-badge--<?= e($order['status'] === 'awaiting_payment' && $order['payment_status'] === 'pending' ? 'warning' : ($statusColors[$order['status']] ?? 'neutral')) ?>"><?= e($statuses[$order['status']] ?? $order['status']) ?></span> <span class="admin-badge admin-badge--<?= e($paymentColors[$order['payment_status']] ?? 'neutral') ?>"><?= e($payments[$order['payment_status']] ?? $order['payment_status']) ?></span></p>
            <p class="admin-hint"><?= e(fa_datetime($order['created_at'])) ?> <?php if (!empty($order['payment_receipt_image'])): ?><span class="admin-badge admin-badge--info">دارای رسید</span><?php endif; ?></p>
            <a class="admin-button" href="<?= e(url('/admin/orders/' . (int) $order['id'])) ?>">مشاهده جزئیات</a>
        </article>
    <?php endforeach; ?>
<?php endif; ?>
<?php if ($orderPage['pages'] > 1): ?>
    <nav class="admin-nav" aria-label="صفحه‌بندی سفارش‌ها" style="margin-top:16px">
        <?php for ($p = 1; $p <= $orderPage['pages']; $p++): ?>
            <a class="admin-button<?= (int) $orderPage['page'] === $p ? '' : ' admin-button--quiet' ?>" href="<?= e(url('/admin/orders?filter=' . rawurlencode($filter) . '&q=' . rawurlencode($query) . '&page=' . $p)) ?>"><?= e(fa_num($p)) ?></a>
        <?php endfor; ?>
    </nav>
<?php endif; ?>
