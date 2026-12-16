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
        <form class="catalog-search" action="<?= e(url('/')) ?>" method="get" role="search">
            <label class="visually-hidden" for="catalogSearchInput">جستجو در محصولات</label>
            <input id="catalogSearchInput" type="search" name="q" placeholder="جستجو در نام محصول یا برند…">
            <button type="submit" aria-label="اجرای جستجو"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7.5"/><path d="m16.5 16.5 4 4"/></svg></button>
        </form>
        <header class="catalog-head">
            <nav class="breadcrumb" aria-label="مسیر صفحه">
                <a href="<?= e(url('/')) ?>">خانه</a><span aria-hidden="true">‹</span>
                <a href="<?= e(url('/categories')) ?>">دسته‌بندی‌ها</a><span aria-hidden="true">‹</span>
                <span aria-current="page"><?= e($category['name']) ?></span>
            </nav>
            <div class="catalog-head__title"><h1><?= e($category['name']) ?></h1><span>(<?= e(fa_num(count($products))) ?> محصول)</span></div>
            <?php if (!empty($category['description'])): ?><p><?= e($category['description']) ?></p><?php endif; ?>
        </header>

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
