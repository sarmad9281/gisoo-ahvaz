<?php $editing = (int) $row['id'] > 0; ?>
<header class="admin-head">
    <div><div class="admin-brand"><a href="<?= e(url('/admin')) ?>">گیسو · مدیریت</a></div><h1><?= $editing ? 'ویرایش محصول' : 'محصول جدید' ?></h1></div>
    <a class="admin-button admin-button--quiet" href="<?= e(url($returnList)) ?>">بازگشت</a>
</header>
<?php if (is_string($notice ?? null) && $notice !== ''): ?><div class="admin-alert" role="alert"><?= e($notice) ?></div><?php endif; ?>
<?php if (is_string($successNotice ?? null) && $successNotice !== ''): ?><div class="admin-notice" role="status"><?= e($successNotice) ?></div><?php endif; ?>
<section class="admin-card">
    <form method="post" enctype="multipart/form-data" action="<?= e(url('/admin/products/save')) ?>">
        <?= admin_csrf_field() ?>
        <?php foreach (['return_page', 'return_filter', 'return_q'] as $key): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e(is_string($returnContext[$key] ?? null) ? $returnContext[$key] : '') ?>"><?php endforeach; ?>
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
        <div class="admin-grid"><div><label class="admin-label">SKU یکتا</label>
        <input <?= $editing ? 'required' : 'placeholder="خودکار ساخته می‌شود"' ?> maxlength="80" class="admin-input admin-input--ltr" name="sku" value="<?= e($row['sku']) ?>">
        </div><div><label class="admin-label">برند</label>
        <input maxlength="160" class="admin-input" name="brand" value="<?= e($row['brand'] ?? '') ?>">
        </div></div><label class="admin-label">توضیح کوتاه</label>
        <textarea class="admin-input" name="short_description" rows="3" maxlength="500"><?= e($row['short_description'] ?? '') ?></textarea>
        <label class="admin-label">توضیحات</label>
        <textarea class="admin-input" name="description" rows="5" maxlength="20000"><?= e($row['description'] ?? '') ?></textarea>
        <?php if (!empty($hasVariants)): ?><p class="admin-hint">قیمت و موجودی این محصول به‌طور خودکار از تنوع‌های فعال محاسبه می‌شود.</p><?php endif; ?>
        <div class="admin-grid">
            <div><label class="admin-label">قیمت (تومان)</label><input required type="number" min="0" class="admin-input" name="price_toman" value="<?= e($row['price_toman']) ?>"></div>
            <div><label class="admin-label admin-label--sale">قیمت تخفیف‌خورده (اختیاری)</label><input type="number" min="0" class="admin-input" name="sale_price_toman" value="<?= e($row['sale_price_toman'] ?? '') ?>"></div>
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
                <button class="admin-button admin-button--danger" type="submit" name="image_action" value="delete" formnovalidate onclick="return confirm('فقط تصویر اصلی حذف شود؟ سایر تصاویر گالری حفظ می‌شوند.')">حذف تصویر اصلی</button>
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
        <div class="admin-gallery-grid">
            <?php foreach ($galleryImages as $img): ?>
                <div style="min-width:0"><img src="<?= e(asset((string)$img['path'])) ?>" alt="<?= e($row['name']) ?>" style="max-width:100%;max-height:160px;object-fit:contain">
                    <form method="post" action="<?= e(url('/admin/products/' . (int)$row['id'] . '/gallery/' . (int)$img['id'] . '/delete')) ?>" onsubmit="return confirm('تصویر از گالری حذف شود؟')"><?= admin_csrf_field() ?><button class="admin-button admin-button--danger">حذف تصویر</button></form>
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

<?php
$variantFields = static function (array $variant): void {
    $id = (int) ($variant['id'] ?? 0);
    $types = ['حجم', 'سایز', 'رنگ', 'رایحه', 'نوع پوست'];
    $type = (string)($variant['option_name'] ?? 'حجم');
    $value = (string)($variant['label'] ?? '');
    $unit = $type === 'حجم' ? 'میلی‌لیتر' : 'بدون واحد';
    $foundUnit = false;
    foreach (['میلی‌لیتر', 'لیتر', 'سانتی‌متر', 'عدد'] as $suffix) {
        if (($type === 'حجم' && in_array($suffix, ['میلی‌لیتر', 'لیتر'], true) || $type === 'سایز' && in_array($suffix, ['سانتی‌متر', 'عدد'], true)) && str_ends_with($value, ' ' . $suffix)) {
            $value = substr($value, 0, -strlen(' ' . $suffix)); $unit = $suffix; $foundUnit = true; break;
        }
    }
    if ($id && $type === 'حجم' && !$foundUnit) $unit = '__original';
    ?>
    <input type="hidden" name="variant_id" value="<?= $id ?>">
    <div data-variant-guide>
    <label class="admin-label">نوع تنوع<select class="admin-input" name="variant_option_name" data-variant-type>
        <?php foreach ($types as $item): ?><option value="<?= e($item) ?>" <?= $type === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?>
        <?php if (!in_array($type, $types, true)): ?><option value="<?= e($type) ?>" selected>سایر: <?= e($type) ?></option><?php endif; ?>
    </select></label>
    <label class="admin-label" data-variant-unit-row <?= in_array($type, ['حجم', 'سایز'], true) ? '' : 'hidden' ?>>واحد<select class="admin-input" name="variant_unit" data-variant-unit>
        <?php if ($unit === '__original'): ?><option value="__original" selected>مقدار قبلی بدون واحد</option><?php endif; ?>
        <?php foreach (['میلی‌لیتر', 'لیتر', 'بدون واحد', 'سانتی‌متر', 'عدد'] as $item): ?><option value="<?= e($item) ?>" <?= $unit === $item ? 'selected' : '' ?>><?= e($item) ?></option><?php endforeach; ?>
    </select></label>
    <label class="admin-label">مقدار یا عنوان گزینه<input class="admin-input" name="variant_label" maxlength="<?= $id && preg_match_all('/./us', $value) > 40 ? 120 : 40 ?>" required value="<?= e($value) ?>"></label>
    </div>
    <label class="admin-label">کد رنگ (اختیاری)<input class="admin-input admin-input--ltr" name="variant_color_hex" maxlength="7" pattern="#[0-9A-Fa-f]{6}" placeholder="#RRGGBB" value="<?= e($variant['color_hex'] ?? '') ?>"></label>
    <label class="admin-label"><input type="checkbox" name="use_color_picker" value="1"> استفاده از انتخابگر رنگ <input type="color" name="picker_color" value="<?= e(preg_match('/^#[0-9A-Fa-f]{6}$/D', (string)($variant['color_hex'] ?? '')) ? $variant['color_hex'] : '#000000') ?>"></label>
    <label class="admin-label">SKU (اختیاری)<input class="admin-input admin-input--ltr" name="variant_sku" maxlength="80" value="<?= e($variant['sku'] ?? '') ?>"></label>
    <div class="admin-grid">
        <label class="admin-label">قیمت (تومان)<input class="admin-input" type="number" name="variant_price_toman" min="0" required value="<?= e($variant['price_toman'] ?? '') ?>"></label>
        <label class="admin-label admin-label--sale">قیمت تخفیف‌خورده (اختیاری)<input class="admin-input" type="number" name="variant_sale_price_toman" min="0" value="<?= e($variant['sale_price_toman'] ?? '') ?>"></label>
        <label class="admin-label">موجودی<input class="admin-input" type="number" name="variant_stock" min="0" required value="<?= e($variant['stock'] ?? 0) ?>"></label>
        <label class="admin-label">ترتیب نمایش<input class="admin-input" type="number" name="variant_sort_order" value="<?= e($variant['sort_order'] ?? 0) ?>"></label>
    </div>
    <input type="hidden" name="variant_is_active" value="0"><label class="admin-label"><input type="checkbox" name="variant_is_active" value="1" <?= (int)($variant['is_active'] ?? 1) === 1 ? 'checked' : '' ?>> فعال</label>
    <input type="hidden" name="variant_is_default" value="0"><label class="admin-label"><input type="checkbox" name="variant_is_default" value="1" <?= (int)($variant['is_default'] ?? 0) === 1 ? 'checked' : '' ?>> پیش‌فرض روی کارت فروشگاه (افزودن به سبد)</label>
    <?php
};
?>
<section class="admin-card">
    <h2>تنوع‌های محصول (رنگ، سایز، حجم و...)</h2>
    <?php if (!$editing): ?><p>ابتدا محصول را ذخیره کنید.</p><?php else: ?>
        <?php foreach ($variants as $variant): ?>
            <div class="admin-variant-row">
                <p><?php if (preg_match('/^#[0-9A-Fa-f]{6}$/D', (string)($variant['color_hex'] ?? ''))): ?><span aria-hidden="true" style="display:inline-block;width:16px;height:16px;border:1px solid #888;border-radius:50%;background:<?= e($variant['color_hex']) ?>"></span> <?php endif; ?>
                    <strong><?= e($variant['option_name']) ?>: <?= e($variant['label']) ?></strong> · SKU: <?= e($variant['sku'] ?? '—') ?> · قیمت: <?= e(toman((int)$variant['price_toman'])) ?> · تخفیف‌خورده: <?= $variant['sale_price_toman'] === null ? '—' : e(toman((int)$variant['sale_price_toman'])) ?> · موجودی: <?= e(fa_num((int)$variant['stock'])) ?> · <?= (int)$variant['is_active'] ? 'فعال' : 'غیرفعال' ?><?= (int)($variant['is_default'] ?? 0) === 1 ? ' · پیش‌فرض کارت' : '' ?>
                </p>
                <details class="admin-accordion"><summary>ویرایش</summary><form method="post" action="<?= e(url('/admin/products/' . (int)$row['id'] . '/variants/save')) ?>"><?= admin_csrf_field() ?><?php $variantFields($variant); ?><button class="admin-button" type="submit">ذخیره تنوع</button></form></details>
                <div class="admin-actions">
                    <form method="post" action="<?= e(url('/admin/products/' . (int)$row['id'] . '/variants/' . (int)$variant['id'] . '/toggle')) ?>"><?= admin_csrf_field() ?><button class="admin-button admin-button--quiet"><?= (int)$variant['is_active'] ? 'غیرفعال' : 'فعال' ?></button></form>
                    <form method="post" action="<?= e(url('/admin/products/' . (int)$row['id'] . '/variants/' . (int)$variant['id'] . '/delete')) ?>" onsubmit="return confirm('این تنوع حذف شود؟')"><?= admin_csrf_field() ?><button class="admin-button admin-button--danger">حذف</button></form>
                </div>
            </div>
        <?php endforeach; ?>
        <details class="admin-accordion"><summary>افزودن تنوع جدید</summary><form method="post" action="<?= e(url('/admin/products/' . (int)$row['id'] . '/variants/save')) ?>"><?= admin_csrf_field() ?><?php $variantFields([]); ?><button class="admin-button" type="submit">افزودن این گزینه</button></form></details>
    <?php endif; ?>
</section>
<section class="admin-card">
    <h2>مشخصات محصول</h2>
    <?php if (!$editing): ?><p>ابتدا محصول را ذخیره کنید.</p><?php else: ?>
        <?php foreach ($attributes as $attribute): ?>
            <div class="admin-actions admin-attr-list"><span><?= e($attribute['name']) ?>: <?= e($attribute['value']) ?></span>
                <form method="post" action="<?= e(url('/admin/products/' . (int)$row['id'] . '/attributes/' . (int)$attribute['id'] . '/delete')) ?>" onsubmit="return confirm('این مشخصه حذف شود؟')"><?= admin_csrf_field() ?><button class="admin-button admin-button--danger">حذف</button></form>
            </div>
        <?php endforeach; ?>
        <form method="post" action="<?= e(url('/admin/products/' . (int)$row['id'] . '/attributes/add')) ?>">
            <?= admin_csrf_field() ?>
            <label class="admin-label">نام مشخصه<input class="admin-input" name="attribute_name" list="attr-name-suggestions" maxlength="120" required></label>
            <datalist id="attr-name-suggestions"><?php foreach ($attributeNameSuggestions as $name): ?><option value="<?= e($name) ?>"><?php endforeach; ?></datalist>
            <label class="admin-label">مقدار<input class="admin-input" name="attribute_value" maxlength="255" required></label>
            <label class="admin-label">ترتیب نمایش<input class="admin-input" type="number" name="attribute_sort_order" value="0"></label>
            <button class="admin-button">افزودن مشخصه</button>
        </form>
    <?php endif; ?>
</section>
