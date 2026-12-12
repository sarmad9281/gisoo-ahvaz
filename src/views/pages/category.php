<?php
/**
 * صفحه دسته‌بندی — گیسو بیوتی
 * متغیرها: $category, $products, $sort
 */
$sortOptions = [
    'newest'    => 'جدیدترین',
    'popular'   => 'پرفروش‌ترین',
    'cheapest'  => 'ارزان‌ترین',
    'expensive' => 'گران‌ترین',
];
$catImage = (string) ($category['image'] ?? 'icons/3d/perfume.svg');
?>
<div class="category-page">
    <div class="container">
        <!-- هدر دسته -->
        <div class="category-hero reveal">
            <span class="category-hero__icon">
                <img src="<?= e(asset($catImage)) ?>" alt="<?= e($category['name']) ?>">
            </span>
            <div class="category-hero__text">
                <nav class="breadcrumb" aria-label="مسیر صفحه">
                    <a href="<?= e(url('/')) ?>">خانه</a>
                    <span aria-hidden="true">‹</span>
                    <span aria-current="page"><?= e($category['name']) ?></span>
                </nav>
                <h1 class="category-hero__title"><?= e($category['name']) ?></h1>
                <p class="category-hero__desc"><?= e($category['description'] ?? '') ?></p>
            </div>
        </div>

        <!-- نوار مرتب‌سازی -->
        <div class="toolbar reveal">
            <span class="toolbar__count"><?= fa_num(count($products)) ?> محصول</span>
            <form class="toolbar__sort" method="get" action="<?= e(url('/category/' . $category['slug'])) ?>">
                <label for="sort">مرتب‌سازی:</label>
                <select name="sort" id="sort" onchange="this.form.submit()">
                    <?php foreach ($sortOptions as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $sort === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>

        <!-- گرید محصولات -->
        <?php if ($products !== []): ?>
            <div class="product-grid">
                <?php foreach ($products as $categoryProduct): ?>
                    <?php (static function (array $product): void {
                        require __DIR__ . '/../partials/product-card.php';
                    })($categoryProduct); ?>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state reveal">
                <img src="<?= e(asset($catImage)) ?>" alt="" aria-hidden="true">
                <h2>هنوز محصولی در این دسته نیست</h2>
                <p>به‌زودی محصولات این دسته اضافه می‌شوند. در این فاصله دسته‌های دیگر را ببینید:</p>
                <a class="btn btn--primary" href="<?= e(url('/')) ?>">بازگشت به خانه</a>
            </div>
        <?php endif; ?>
    </div>
</div>
