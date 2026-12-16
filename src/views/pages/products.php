<?php
/** @var array<int, array<string, mixed>> $products @var string $sort */
$sortOptions = [
    'newest' => 'جدیدترین',
    'popular' => 'پرفروش‌ترین',
    'cheapest' => 'ارزان‌ترین',
    'expensive' => 'گران‌ترین',
];
?>
<section class="page-shell products-page">
    <div class="container">
        <form class="catalog-search" action="<?= e(url('/')) ?>" method="get" role="search">
            <label class="visually-hidden" for="catalogSearchInput">جستجو در محصولات</label>
            <input id="catalogSearchInput" type="search" name="q" placeholder="جستجو در نام محصول یا برند…">
            <button type="submit" aria-label="اجرای جستجو"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7.5"/><path d="m16.5 16.5 4 4"/></svg></button>
        </form>
        <header class="catalog-head">
            <nav class="breadcrumb" aria-label="مسیر صفحه">
                <a href="<?= e(url('/')) ?>">خانه</a><span aria-hidden="true">‹</span>
                <span aria-current="page">همه محصولات</span>
            </nav>
            <div class="catalog-head__title"><h1>همه‌ی محصولات گیسو</h1><span>(<?= e(fa_num(count($products))) ?> محصول)</span></div>
        </header>

        <div class="toolbar">
            <span class="toolbar__count"><?= e(fa_num(count($products))) ?> محصول</span>
            <form class="toolbar__sort" method="get" action="<?= e(url('/products')) ?>">
                <label for="products-sort">مرتب‌سازی:</label>
                <select name="sort" id="products-sort" onchange="this.form.submit()">
                    <?php foreach ($sortOptions as $value => $label): ?>
                        <option value="<?= e($value) ?>" <?= $sort === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>

        <?php if ($products !== []): ?>
            <div class="product-grid">
                <?php foreach ($products as $listingProduct): ?>
                    <?php (static function (array $product): void {
                        require __DIR__ . '/../partials/product-card.php';
                    })($listingProduct); ?>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state products-empty">
                <span class="page-eyebrow">گیسو بیوتی</span>
                <h2>هنوز محصولی برای نمایش نداریم</h2>
                <p>به‌زودی محصولات تازه‌ی گیسو را اینجا ببینید.</p>
                <a class="btn btn--primary" href="<?= e(url('/')) ?>">بازگشت به خانه</a>
            </div>
        <?php endif; ?>
    </div>
</section>
