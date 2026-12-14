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
        <nav class="breadcrumb" aria-label="مسیر صفحه">
            <a href="<?= e(url('/')) ?>">خانه</a>
            <span aria-hidden="true">‹</span>
            <span aria-current="page">همه محصولات</span>
        </nav>

        <header class="page-head products-head">
            <span class="page-eyebrow">انتخاب کن، بدرخش</span>
            <h1 class="page-title">همه‌ی محصولات گیسو</h1>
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
