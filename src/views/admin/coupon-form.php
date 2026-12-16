<?php $editing=(int)$coupon['id'] > 0; ?>
<header class="admin-head"><h1><?= $editing ? 'ویرایش کد تخفیف' : 'کد تخفیف جدید' ?></h1><a class="admin-button admin-button--quiet" href="<?= e(url('/admin/coupons')) ?>">بازگشت</a></header>
<?php if (is_string($notice) && $notice !== ''): ?><p class="admin-alert" role="alert"><?= e($notice) ?></p><?php endif; ?>
<section class="admin-card"><form method="post" action="<?= e(url('/admin/coupons/save')) ?>">
    <?= admin_csrf_field() ?><input type="hidden" name="id" value="<?= e((string)$coupon['id']) ?>">
    <label class="admin-label">کد تخفیف</label><input class="admin-input admin-input--ltr" name="code" dir="ltr" maxlength="40" value="<?= e($coupon['code']) ?>" required>
    <p class="admin-hint">حروف انگلیسی، عدد، - و _، از ۳ تا ۴۰ کاراکتر.</p>
    <label class="admin-label">نوع تخفیف</label><select class="admin-input" name="type"><option value="percent" <?= $coupon['type'] === 'percent' ? 'selected' : '' ?>>درصدی</option><option value="fixed" <?= $coupon['type'] === 'fixed' ? 'selected' : '' ?>>مبلغ ثابت به تومان</option></select>
    <div class="admin-grid"><div><label class="admin-label">مقدار تخفیف</label><input class="admin-input" name="value" inputmode="numeric" value="<?= e((string)$coupon['value']) ?>" required></div>
    <div><label class="admin-label">حداقل خرید (تومان)</label><input class="admin-input" name="min_order_toman" inputmode="numeric" value="<?= e((string)$coupon['min_order_toman']) ?>"></div>
    <div><label class="admin-label">سقف استفاده (خالی = نامحدود)</label><input class="admin-input" name="max_uses" inputmode="numeric" value="<?= e((string)($coupon['max_uses'] ?? '')) ?>"></div></div>
    <p class="admin-hint">زمان فعلی سرور: <span dir="ltr"><?= e($serverNow) ?></span></p>
    <div class="admin-grid"><div><label class="admin-label">زمان شروع</label><input class="admin-input" type="datetime-local" name="starts_at" step="1" value="<?= e($coupon['starts_at'] ? str_replace(' ','T',$coupon['starts_at']) : '') ?>"></div>
    <div><label class="admin-label">زمان پایان</label><input class="admin-input" type="datetime-local" name="ends_at" step="1" value="<?= e($coupon['ends_at'] ? str_replace(' ','T',$coupon['ends_at']) : '') ?>"></div></div>
    <?php if ($editing): ?><p>تعداد استفاده فعلی: <?= e(fa_num((int)$coupon['used_count'])) ?></p><?php endif; ?>
    <label class="admin-label"><input type="checkbox" name="is_active" value="1" <?= (int)$coupon['is_active'] ? 'checked' : '' ?>> کد فعال است</label>
    <div class="admin-actions"><button class="admin-button">ذخیره کد تخفیف</button></div>
</form></section>
