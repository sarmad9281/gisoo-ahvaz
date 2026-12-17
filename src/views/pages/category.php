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
            <div class="catalog-head__title"><h1><?= e($category['name']) ?></h1><span>(<?= e(fa_num(count($products))) ?><?= $filterState['has_active'] ? ' از ' . e(fa_num($baseTotal)) : '' ?> محصول)</span></div>
            <?php if (!empty($category['description'])): ?><p><?= e($category['description']) ?></p><?php endif; ?>
        </header>

        <?php $showFilters = $baseTotal > 0 || !empty($filterState['has_active']); ?>
        <div class="catalog-layout<?= $showFilters ? '' : ' catalog-layout--full' ?>">
            <?php if ($showFilters) require __DIR__ . '/../partials/catalog-filters.php'; ?>
            <div class="catalog-main">
                <?php $sortId = 'sort'; require __DIR__ . '/../partials/catalog-toolbar.php'; ?>

        <?php if ($products !== []): ?>
            <div class="product-grid">
                <?php foreach ($products as $categoryProduct): ?>
                    <?php (static function (array $product): void {
                        require __DIR__ . '/../partials/product-card.php';
                    })($categoryProduct); ?>
                <?php endforeach; ?>
            </div>
        <?php elseif ($filterState['has_active']): ?>
            <div class="empty-state"><h2>محصولی با این فیلترها پیدا نشد</h2><p>فیلترها را تغییر دهید و دوباره تلاش کنید.</p><a class="btn btn--primary" href="<?= e(url($clearFilterUrl)) ?>">پاک کردن همه فیلترها</a></div>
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
    </div>
</div>
