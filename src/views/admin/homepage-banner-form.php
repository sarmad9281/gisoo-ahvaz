<header class="admin-head"><div><div class="admin-brand">گیسو · مدیریت فروشگاه</div><h1>بنر صفحه اصلی</h1></div><a class="admin-button admin-button--quiet" href="<?= e(url('/admin/homepage?tab=banners')) ?>">بازگشت</a></header>
<?php if (is_string($notice) && $notice!==''): ?><p class="admin-alert" role="alert"><?= e($notice) ?></p><?php endif; ?>
<section class="admin-card"><form method="post" enctype="multipart/form-data" action="<?= e(url('/admin/homepage/banners/save')) ?>"><?= admin_csrf_field() ?><input type="hidden" name="id" value="<?= e((string)$item['id']) ?>">
<label class="admin-label">عنوان</label><input class="admin-input" name="title" maxlength="220" required value="<?= e($item['title']) ?>">
<label class="admin-label">زیرعنوان</label><input class="admin-input" name="subtitle" maxlength="500" value="<?= e($item['subtitle']??'') ?>">
<label class="admin-label">جایگاه</label><select class="admin-input" name="position"><option value="hero" <?= $item['position']==='hero'?'selected':'' ?>>بنر اصلی بالای صفحه</option><option value="promo" <?= $item['position']==='promo'?'selected':'' ?>>بنر تبلیغاتی میانی</option></select>
<label class="admin-label">لینک داخلی اختیاری</label><input class="admin-input" dir="ltr" name="link" maxlength="255" value="<?= e($item['link']??'') ?>">
<?php if (!empty($item['image'])): ?><img src="<?= e(asset($item['image'])) ?>" alt="تصویر فعلی" style="display:block;width:100%;max-width:480px;height:auto;max-height:240px;object-fit:contain;border-radius:12px;background:#fbf9fc;border:1px solid #e6dcf0;margin:8px 0"><?php endif; ?>
<label class="admin-label">تصویر</label><input class="admin-input" type="file" name="image" accept="image/jpeg,image/png,image/webp" <?= empty($item['id'])?'required':'' ?>>
<p class="admin-hint">تصویر بنر به صورت کامل و بدون برش نمایش داده می‌شود. برای زیباترین نمایش روی دسکتاپ و موبایل، تصویر افقی (مثلاً نسبت ۳ به ۱ یا ۱۶ به ۶) پیشنهاد می‌شود.</p>
<label class="admin-label">ترتیب نمایش</label><input class="admin-input" name="sort_order" value="<?= e((string)$item['sort_order']) ?>">
<p class="admin-hint">زمان فعلی (به وقت تهران): <?= e($serverNow) ?></p>
<?php foreach (['starts_at'=>'زمان شروع','ends_at'=>'زمان پایان'] as $pickerName=>$pickerLabel):
    $pickerValue=$item[$pickerName] ?? null; $pickerRequired=false; $pickerPairWith=$pickerName==='ends_at' ? 'starts_at' : null;
    require __DIR__ . '/../partials/jalali-picker-field.php';
endforeach; ?>
<label class="admin-label"><input type="checkbox" name="is_active" value="1" <?= (int)$item['is_active']?'checked':'' ?>> فعال</label><button class="admin-button">ذخیره</button></form></section>
