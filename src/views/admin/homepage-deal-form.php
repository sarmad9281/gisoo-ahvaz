<header class="admin-head"><div><div class="admin-brand">گیسو · مدیریت فروشگاه</div><h1>تخفیف ویژه</h1></div><a class="admin-button admin-button--quiet" href="<?= e(url('/admin/homepage?tab=deals')) ?>">بازگشت</a></header>
<?php if (is_string($notice) && $notice!==''): ?><p class="admin-alert" role="alert"><?= e($notice) ?></p><?php endif; ?>
<section class="admin-card"><form method="post" action="<?= e(url('/admin/homepage/deals/save')) ?>"><?= admin_csrf_field() ?><input type="hidden" name="id" value="<?= e((string)$item['id']) ?>">
<label class="admin-label">محصول</label><select class="admin-input" name="product_id" required><option value="">انتخاب محصول</option><?php foreach ($products as $product): $valid=(int)$product['sale_price_toman']>0 && (int)$product['sale_price_toman']<(int)$product['price_toman']; ?><option value="<?= e((string)$product['id']) ?>" <?= (int)$item['product_id']===(int)$product['id']?'selected':'' ?>><?= e($product['name'].' — '.($valid ? toman((int)$product['sale_price_toman']).' ('.fa_num(discount_percent($product)).'٪)' : 'بدون قیمت تخفیف')) ?></option><?php endforeach; ?></select>
<p class="admin-hint">زمان فعلی (به وقت تهران): <?= e($serverNow) ?></p>
<?php foreach (['starts_at'=>'زمان شروع','ends_at'=>'زمان پایان'] as $pickerName=>$pickerLabel):
    $pickerValue=$item[$pickerName] ?? null; $pickerRequired=true; $pickerPairWith=$pickerName==='ends_at' ? 'starts_at' : null;
    require __DIR__ . '/../partials/jalali-picker-field.php';
endforeach; ?>
<label class="admin-label">ترتیب نمایش</label><input class="admin-input" name="sort_order" value="<?= e((string)$item['sort_order']) ?>"><label class="admin-label"><input type="checkbox" name="is_active" value="1" <?= (int)$item['is_active']?'checked':'' ?>> فعال</label><button class="admin-button">ذخیره</button></form></section>
