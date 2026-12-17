<header class="admin-head"><h1>کدهای تخفیف</h1><nav class="admin-nav"><a class="admin-button admin-button--quiet" href="<?= e(url('/admin')) ?>">داشبورد</a><a class="admin-button" href="<?= e(url('/admin/coupons/new')) ?>">کد تخفیف جدید</a></nav></header>
<?php if (is_string($notice) && $notice !== ''): ?><p class="admin-notice"><?= e($notice) ?></p><?php endif; ?>
<section class="admin-card"><p>تعداد دفعات استفاده از کد تخفیف هنگام ثبت سفارش شمارش می‌شود و تخفیف فقط روی مبلغ اقلام (بدون هزینه ارسال) اعمال می‌گردد.</p></section>
<?php if ($coupons === []): ?><section class="admin-card"><p>هنوز کد تخفیفی ثبت نشده است.</p></section><?php endif; ?>
<?php foreach ($coupons as $coupon):
$status = (int)$coupon['is_active'] !== 1 ? 'غیرفعال' : ((int)$coupon['not_started'] ? 'شروع نشده' : ((int)$coupon['is_expired'] ? 'منقضی شده' : ($coupon['max_uses'] !== null && (int)$coupon['used_count'] >= (int)$coupon['max_uses'] ? 'تکمیل ظرفیت' : 'فعال')));
$id=(int)$coupon['id']; ?>
<section class="admin-card">
    <div class="admin-head"><h2 dir="ltr"><?= e($coupon['code']) ?></h2><span class="admin-badge admin-badge--<?= e(['فعال'=>'success','شروع نشده'=>'info','منقضی شده'=>'warning','تکمیل ظرفیت'=>'warning','غیرفعال'=>'neutral'][$status]) ?>"><?= e($status) ?></span></div>
    <div class="admin-meta-grid">
        <div class="admin-meta-item"><strong>تخفیف</strong><br><?= e($coupon['type'] === 'percent' ? fa_num((int)$coupon['value']) . '٪' : toman((int)$coupon['value'])) ?></div>
        <div class="admin-meta-item"><strong>حداقل خرید</strong><br><?= e((int)$coupon['min_order_toman'] > 0 ? toman((int)$coupon['min_order_toman']) : 'ندارد') ?></div>
        <div class="admin-meta-item"><strong>مصرف</strong><br><?= e(fa_num((int)$coupon['used_count'])) ?> از <?= e($coupon['max_uses'] === null ? 'نامحدود' : fa_num((int)$coupon['max_uses'])) ?></div>
        <div class="admin-meta-item"><strong>بازه زمانی</strong><br>شروع: <?= e($coupon['starts_at'] ? fa_datetime($coupon['starts_at']) : 'بدون محدودیت') ?><br>پایان: <?= e($coupon['ends_at'] ? fa_datetime($coupon['ends_at']) : 'بدون محدودیت') ?></div>
    </div>
    <div class="admin-actions"><a class="admin-button admin-button--quiet" href="<?= e(url('/admin/coupons/' . $id)) ?>">ویرایش</a>
        <form method="post" action="<?= e(url('/admin/coupons/' . $id . '/toggle')) ?>"><?= admin_csrf_field() ?><button class="admin-button"><?= (int)$coupon['is_active'] ? 'غیرفعال‌کردن' : 'فعال‌کردن' ?></button></form>
        <?php if ((int)$coupon['used_count'] === 0): ?><form method="post" action="<?= e(url('/admin/coupons/' . $id . '/delete')) ?>" onsubmit="return confirm('کد تخفیف حذف شود؟')"><?= admin_csrf_field() ?><button class="admin-button admin-button--danger">حذف</button></form><?php endif; ?>
    </div>
</section><?php endforeach; ?>
