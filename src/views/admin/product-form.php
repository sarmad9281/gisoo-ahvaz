<?php $editing = (int) $row['id'] > 0; ?>
<header class="admin-head">
    <div><div class="admin-brand"><a href="<?= e(url('/admin')) ?>">گیسو · مدیریت</a></div><h1><?= $editing ? 'ویرایش محصول' : 'محصول جدید' ?></h1></div>
    <a class="admin-button admin-button--quiet" href="<?= e(url('/admin/products')) ?>">بازگشت</a>
</header>
<?php if (is_string($notice ?? null) && $notice !== ''): ?><div class="admin-alert" role="alert"><?= e($notice) ?></div><?php endif; ?>
<section class="admin-card">
    <form method="post" enctype="multipart/form-data" action="<?= e(url('/admin/products/save')) ?>">
        <?= admin_csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
        <input type="hidden" name="inventory_version" value="<?= (int) $row['inventory_version'] ?>">
        <label class="admin-label">نام محصول</label>
        <input required maxlength="220" class="admin-input" name="name" value="<?= e($row['name']) ?>">
        <label class="admin-label">دسته</label>
        <select class="admin-input" required name="category_id">
            <option value="">انتخاب کنید</option>
            <?php foreach ($categories as $category): ?>
                <option value="<?= (int) $category['id'] ?>" <?= (int) $category['id'] === (int) ($row['category_id'] ?? 0) ? 'selected' : '' ?>>
                    <?= e($category['name']) ?><?= !(int) $category['is_active'] ? ' (غیرفعال)' : '' ?>
                </option>
            <?php endforeach; ?>
        </select>
        <label class="admin-label">SKU یکتا</label>
        <input required maxlength="80" class="admin-input admin-input--ltr" name="sku" value="<?= e($row['sku']) ?>">
        <label class="admin-label">برند</label>
        <input maxlength="160" class="admin-input" name="brand" value="<?= e($row['brand'] ?? '') ?>">
        <label class="admin-label">توضیح کوتاه</label>
        <textarea class="admin-input" name="short_description" rows="3" maxlength="500"><?= e($row['short_description'] ?? '') ?></textarea>
        <label class="admin-label">توضیحات</label>
        <textarea class="admin-input" name="description" rows="5" maxlength="20000"><?= e($row['description'] ?? '') ?></textarea>
        <div class="admin-grid">
            <div><label class="admin-label">قیمت (تومان)</label><input required type="number" min="0" class="admin-input" name="price_toman" value="<?= e($row['price_toman']) ?>"></div>
            <div><label class="admin-label">قیمت فروش (اختیاری)</label><input type="number" min="0" class="admin-input" name="sale_price_toman" value="<?= e($row['sale_price_toman'] ?? '') ?>"></div>
            <div><label class="admin-label">موجودی</label><input required type="number" min="0" class="admin-input" name="stock" value="<?= (int) $row['stock'] ?>"></div>
        </div>
        <label class="admin-label"><input type="checkbox" name="is_active" value="1" <?= (int) $row['is_active'] ? 'checked' : '' ?>> محصول فعال</label>
        <label class="admin-label"><input type="checkbox" name="is_featured" value="1" <?= (int) ($row['is_featured'] ?? 0) ? 'checked' : '' ?>> نمایش به‌عنوان محصول ویژه</label>
        <div class="admin-card" style="margin-top:18px">
            <h2>تصویر اصلی</h2>
            <?php if (is_string($row['main_image'] ?? null) && $row['main_image'] !== ''): ?>
                <p>تصویر فعلی</p><img src="<?= e(asset((string) $row['main_image'])) ?>" alt="<?= e($row['name']) ?>" style="display:block;max-width:180px;max-height:180px;object-fit:contain;border-radius:12px">
            <?php else: ?><p>تصویر اصلی ثبت نشده است.</p><?php endif; ?>
            <label class="admin-label" for="main_image">افزودن یا جایگزینی (JPEG، PNG، WebP؛ حداکثر ۵ MiB)</label>
            <input id="main_image" class="admin-input" type="file" name="main_image" accept="image/jpeg,image/png,image/webp">
            <p class="admin-hint">فایل با بررسی MIME واقعی و decode/بازکدگذاری GD به JPEG پاک‌سازی می‌شود. اگر GD، حافظه، تنظیمات PHP یا ذخیره‌سازی در دسترس نباشد، ذخیره fail-closed می‌شود و تصویر قبلی باقی می‌ماند. فایل‌های گالری دیگر تغییر نمی‌کنند.</p>
            <?php if ($editing && is_string($row['main_image'] ?? null) && $row['main_image'] !== ''): ?>
                <button class="admin-button admin-button--quiet" type="submit" name="image_action" value="delete" formnovalidate onclick="return confirm('فقط تصویر اصلی حذف شود؟ سایر تصاویر گالری حفظ می‌شوند.')">حذف تصویر اصلی</button>
            <?php endif; ?>
        </div>
        <p class="admin-hint">Slug به‌طور خودکار از SKU ساخته می‌شود و سمت سرور در ویرایش تغییر نمی‌کند. ذخیرهٔ موجودی با نسخهٔ ردیف انجام می‌شود.</p>
        <button class="admin-button" type="submit" name="image_action" value="keep">ذخیره محصول</button>
    </form>
</section>

<section class="admin-card">
    <h2>گالری تصاویر اضافی</h2>
    <?php if (!$editing): ?>
        <p>برای افزودن عکس‌های بیشتر به گالری، ابتدا محصول را ذخیره کنید.</p>
    <?php else: ?>
        <div class="admin-grid">
            <?php foreach ($galleryImages as $img): ?>
                <div style="min-width:0"><img src="<?= e(asset((string)$img['path'])) ?>" alt="<?= e($row['name']) ?>" style="max-width:100%;max-height:160px;object-fit:contain">
                    <form method="post" action="<?= e(url('/admin/products/' . (int)$row['id'] . '/gallery/' . (int)$img['id'] . '/delete')) ?>" onsubmit="return confirm('تصویر از گالری حذف شود؟')"><?= admin_csrf_field() ?><button class="admin-button admin-button--quiet">حذف تصویر</button></form>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if (count($galleryImages) < 8): ?>
            <form method="post" enctype="multipart/form-data" action="<?= e(url('/admin/products/' . (int)$row['id'] . '/gallery/add')) ?>">
                <?= admin_csrf_field() ?><label class="admin-label">افزودن تصویر گالری</label>
                <input class="admin-input" type="file" name="gallery_image" accept="image/jpeg,image/png,image/webp" required>
                <div class="admin-actions"><button class="admin-button">افزودن تصویر</button></div>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</section>
