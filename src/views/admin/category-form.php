<header class="admin-head"><div><div class="admin-brand"><a href="<?= e(url('/admin')) ?>">گیسو · مدیریت</a></div><h1><?= (int)$row['id'] ? 'ویرایش دسته' : 'دسته جدید' ?></h1></div><a class="admin-button admin-button--quiet" href="<?= e(url('/admin/categories')) ?>">بازگشت</a></header>
<?php if (is_string($notice ?? null) && $notice !== ''): ?><div class="admin-notice" role="status"><?= e($notice) ?></div><?php endif; ?>
<?php if (is_string($error ?? null) && $error !== ''): ?><div class="admin-alert" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="admin-card admin-form-card">
    <p>غیرفعال‌کردن دسته، محصولات مستقیم آن را از ویترین پنهان می‌کند. برای جلوگیری از دستهٔ فعال زیر والد پنهان، ابتدا همهٔ زیردسته‌های فعال را غیرفعال کنید.</p>
    <form method="post" action="<?= e(url('/admin/categories/save')) ?>">
        <?= admin_csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
        <label class="admin-label" for="category-name">نام دسته</label>
        <input id="category-name" required maxlength="160" class="admin-input" name="name" value="<?= e($row['name'] ?? '') ?>">
        <label class="admin-label" for="category-parent">دستهٔ والد (اختیاری)</label>
        <select id="category-parent" class="admin-input" name="parent_id">
            <option value="">بدون والد</option>
            <?php foreach (($parents ?? []) as $parent): ?>
                <?php $parentId=(int)$parent['id']; $isSelf=$parentId===(int)$row['id']; $isInactive=!(int)$parent['is_active']; ?>
                <option value="<?= $parentId ?>" <?= (string)($row['parent_id'] ?? '')===(string)$parentId?'selected':'' ?> <?= ($isSelf||$isInactive)?'disabled':'' ?>>
                    <?= e($parent['name']) ?><?= $isInactive?' (غیرفعال)':($isSelf?' (خود دسته)':'') ?>
                </option>
            <?php endforeach; ?>
        </select>
        <label class="admin-label" for="category-description">توضیحات</label>
        <textarea id="category-description" class="admin-input" name="description" rows="4" maxlength="10000"><?= e($row['description'] ?? '') ?></textarea>
        <label class="admin-label"><input type="checkbox" name="is_active" value="1" <?= (int)($row['is_active'] ?? 0)?'checked':'' ?>> دسته فعال</label>
        <?php if (!empty($row['slug'])): ?><p class="admin-hint">Slug ثابت: <?= e($row['slug']) ?></p><?php endif; ?>
        <button class="admin-button" type="submit">ذخیره دسته</button>
    </form>
</section>
