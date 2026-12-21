<header class="admin-head"><div><div class="admin-brand">گیسو · مدیریت فروشگاه</div><h1>تخفیف ویژه</h1></div><a class="admin-button admin-button--quiet" href="<?= e(url('/admin/deals')) ?>">بازگشت</a></header>
<?php if (is_string($notice) && $notice!==''): ?><p class="admin-alert" role="alert"><?= e($notice) ?></p><?php endif; ?>
<section class="admin-card"><form method="post" action="<?= e(url('/admin/deals/save')) ?>"><?= admin_csrf_field() ?><input type="hidden" name="id" value="<?= e((string)$item['id']) ?>">
<label class="admin-label" for="deal-product">محصول</label><select id="deal-product" class="admin-input" name="product_id" data-deal-product required><option value="">انتخاب محصول</option><?php foreach ($products as $product): $path=(string)($product['image']??''); $image=$path!=='' ? asset(catalog_demo_image($path,$product)) : ''; ?><option value="<?= e((string)$product['id']) ?>" data-price="<?= (int)$product['price_toman'] ?>" data-sale="<?= e((string)($product['sale_price_toman'] ?? '')) ?>" data-image="<?= e($image) ?>" <?= (int)$item['product_id']===(int)$product['id']?'selected':'' ?>><?= e($product['name']) ?></option><?php endforeach; ?></select>
<img data-deal-image alt="" hidden width="72" height="72" style="object-fit:contain;background:#fff;border-radius:8px">
<label class="admin-label" for="deal-price">قیمت اصلی (تومان)</label><input id="deal-price" class="admin-input" data-deal-price readonly>
<label class="admin-label" for="deal-sale">قیمت تخفیف‌خورده (اختیاری)</label><input id="deal-sale" class="admin-input" name="sale_price_toman" data-deal-sale type="number" min="0" step="1">
<label class="admin-label" for="deal-percent">درصد تخفیف</label><input id="deal-percent" class="admin-input" data-deal-percent type="number" min="0" max="99" step="1">
<p class="admin-hint">تغییر قیمت تخفیف فقط برای کالای ساده مجاز است؛ قیمت کالای دارای تنوع را از بخش تنوع‌ها ویرایش کنید. قیمت صفر یا خالی یعنی بدون تخفیف، نه رایگان.</p>
<p class="admin-hint">زمان فعلی (به وقت تهران): <?= e($serverNow) ?></p>
<?php foreach (['starts_at'=>'زمان شروع','ends_at'=>'زمان پایان'] as $pickerName=>$pickerLabel):
    $pickerValue=$item[$pickerName] ?? null; $pickerRequired=true; $pickerPairWith=$pickerName==='ends_at' ? 'starts_at' : null;
    require __DIR__ . '/../partials/jalali-picker-field.php';
endforeach; ?>
<label class="admin-label">ترتیب نمایش</label><input class="admin-input" name="sort_order" value="<?= e((string)$item['sort_order']) ?>"><label class="admin-label"><input type="checkbox" name="is_active" value="1" <?= (int)$item['is_active']?'checked':'' ?>> فعال</label><button class="admin-button">ذخیره</button></form></section>
