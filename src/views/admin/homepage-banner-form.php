<header class="admin-head"><h1>بنر صفحه اصلی</h1><a class="admin-button admin-button--quiet" href="<?= e(url('/admin/homepage?tab=banners')) ?>">بازگشت</a></header>
<?php if (is_string($notice) && $notice!==''): ?><p class="admin-alert" role="alert"><?= e($notice) ?></p><?php endif; ?>
<section class="admin-card"><form method="post" enctype="multipart/form-data" action="<?= e(url('/admin/homepage/banners/save')) ?>"><?= admin_csrf_field() ?><input type="hidden" name="id" value="<?= e((string)$item['id']) ?>">
<label class="admin-label">عنوان</label><input class="admin-input" name="title" maxlength="220" required value="<?= e($item['title']) ?>">
<label class="admin-label">زیرعنوان</label><input class="admin-input" name="subtitle" maxlength="500" value="<?= e($item['subtitle']??'') ?>">
<label class="admin-label">جایگاه</label><select class="admin-input" name="position"><option value="hero" <?= $item['position']==='hero'?'selected':'' ?>>بنر اصلی بالای صفحه</option><option value="promo" <?= $item['position']==='promo'?'selected':'' ?>>بنر تبلیغاتی میانی</option></select>
<label class="admin-label">لینک داخلی اختیاری</label><input class="admin-input" dir="ltr" name="link" maxlength="255" value="<?= e($item['link']??'') ?>">
<?php if (!empty($item['image'])): ?><img src="<?= e(asset($item['image'])) ?>" alt="تصویر فعلی" style="max-width:100%;max-height:160px"><?php endif; ?>
<label class="admin-label">تصویر</label><input class="admin-input" type="file" name="image" accept="image/jpeg,image/png,image/webp" <?= empty($item['id'])?'required':'' ?>>
<label class="admin-label">ترتیب نمایش</label><input class="admin-input" name="sort_order" value="<?= e((string)$item['sort_order']) ?>">
<p>زمان فعلی سرور: <span dir="ltr"><?= e($serverNow) ?></span></p>
<?php foreach (['starts_at'=>'زمان شروع','ends_at'=>'زمان پایان'] as $key=>$label): ?><label class="admin-label"><?= e($label) ?></label><input class="admin-input" type="datetime-local" step="1" name="<?= e($key) ?>" value="<?= e(str_replace(' ','T',$item[$key]??'')) ?>"><?php endforeach; ?>
<label class="admin-label"><input type="checkbox" name="is_active" value="1" <?= (int)$item['is_active']?'checked':'' ?>> فعال</label><button class="admin-button">ذخیره</button></form></section>
