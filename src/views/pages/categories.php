<?php
/** @var array<int, array<string, mixed>> $categories */
?>
<section class="categories-directory container" aria-labelledby="categoriesTitle">
    <header class="categories-directory__heading">
        <nav class="breadcrumb" aria-label="مسیر صفحه"><a href="<?= e(url('/')) ?>">خانه</a><span aria-hidden="true">‹</span><span aria-current="page">دسته‌بندی‌ها</span></nav>
        <h1 id="categoriesTitle">دسته‌بندی محصولات</h1>
        <p>دسته‌بندی مورد نظر خود را برای مشاهدهٔ محصولات انتخاب کنید.</p>
    </header>

    <?php if ($categories === []): ?>
        <div class="categories-directory__empty" role="status">
            <span class="categories-directory__empty-mark" aria-hidden="true">✦</span>
            <h2>هنوز دسته‌بندی فعالی نداریم</h2>
            <p>به‌زودی دسته‌بندی‌های محصولات به این صفحه اضافه می‌شوند.</p>
            <a class="home-cta home-cta--soft" href="<?= e(url('/')) ?>">بازگشت به فروشگاه</a>
        </div>
    <?php else: ?>
        <div class="categories-directory__grid">
            <?php foreach ($categories as $category): ?>
                <?php
                $categoryImage = catalog_category_image(isset($category['image']) ? (string)$category['image'] : null, (string)($category['slug'] ?? ''));
                if ($categoryImage === '' || str_contains($categoryImage, '..') || str_contains($categoryImage, '\\') || public_asset_path($categoryImage) === null) {
                    $categoryImage = 'icons/3d/sparkle.svg';
                }
                ?>
                <a class="categories-directory__card" href="<?= e(url('/category/' . rawurlencode((string) $category['slug']))) ?>">
                    <span class="categories-directory__art<?= strtolower(pathinfo($categoryImage, PATHINFO_EXTENSION)) === 'svg' ? '' : ' categories-directory__art--photo' ?>">
                        <img src="<?= e(asset($categoryImage)) ?>" alt="" aria-hidden="true" loading="lazy">
                    </span>
                    <span class="categories-directory__name"><?= e($category['name']) ?></span>
                    <span class="categories-directory__arrow" aria-hidden="true">←</span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
