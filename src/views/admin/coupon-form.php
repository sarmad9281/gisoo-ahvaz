<?php $editing=(int)$coupon['id'] > 0; ?>
<header class="admin-head"><div><div class="admin-brand">گیسو · مدیریت فروشگاه</div><h1><?= $editing ? 'ویرایش کد تخفیف' : 'کد تخفیف جدید' ?></h1></div><a class="admin-button admin-button--quiet" href="<?= e(url('/admin/coupons')) ?>">بازگشت</a></header>
<?php if (is_string($notice) && $notice !== ''): ?><p class="admin-alert" role="alert"><?= e($notice) ?></p><?php endif; ?>
<section class="admin-card"><form method="post" action="<?= e(url('/admin/coupons/save')) ?>">
    <?= admin_csrf_field() ?><input type="hidden" name="id" value="<?= e((string)$coupon['id']) ?>">
    <label class="admin-label">کد تخفیف</label><input class="admin-input admin-input--ltr" name="code" dir="ltr" maxlength="40" value="<?= e($coupon['code']) ?>" required>
    <p class="admin-hint">حروف انگلیسی، عدد، - و _، از ۳ تا ۴۰ کاراکتر.</p>
    <label class="admin-label">نوع تخفیف</label><select class="admin-input" name="type"><option value="percent" <?= $coupon['type'] === 'percent' ? 'selected' : '' ?>>درصدی</option><option value="fixed" <?= $coupon['type'] === 'fixed' ? 'selected' : '' ?>>مبلغ ثابت به تومان</option></select>
    <div class="admin-grid"><div><label class="admin-label">مقدار تخفیف</label><input class="admin-input" name="value" inputmode="numeric" value="<?= e((string)$coupon['value']) ?>" required></div>
    <div><label class="admin-label">حداقل خرید (تومان)</label><input class="admin-input" name="min_order_toman" inputmode="numeric" value="<?= e((string)$coupon['min_order_toman']) ?>"></div>
    <div><label class="admin-label">سقف استفاده (خالی = نامحدود)</label><input class="admin-input" name="max_uses" inputmode="numeric" value="<?= e((string)($coupon['max_uses'] ?? '')) ?>"></div></div>
<p class="admin-hint">زمان فعلی (به وقت تهران): <?= e($serverNow) ?></p>
<?php foreach (['starts_at'=>'زمان شروع','ends_at'=>'زمان پایان'] as $pickerName=>$pickerLabel):
    $pickerValue=$coupon[$pickerName] ?? null; $pickerRequired=false; $pickerPairWith=$pickerName==='ends_at' ? 'starts_at' : null;
    require __DIR__ . '/../partials/jalali-picker-field.php';
endforeach; ?>
    <?php if ($editing): ?><p>تعداد استفاده فعلی: <?= e(fa_num((int)$coupon['used_count'])) ?></p><?php endif; ?>
    <label class="admin-label"><input type="checkbox" name="is_active" value="1" <?= (int)$coupon['is_active'] ? 'checked' : '' ?>> کد فعال است</label>
    <div class="admin-actions"><button type="submit" class="admin-button">ذخیره کد تخفیف</button></div>
</form></section>
