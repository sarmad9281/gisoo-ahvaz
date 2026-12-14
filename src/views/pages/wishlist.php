<?php
/** @var bool $isAuthenticated */
/** @var array<int, array<string, mixed>> $wishlistItems */
?>
<section class="wishlist-page container">
    <header class="wishlist-page__heading">
        <span class="eyebrow">انتخاب‌های محبوب تو</span>
        <h1>علاقه‌مندی‌های من</h1>
        <p>محصولاتی که دوست داری را اینجا نگه دار تا راحت‌تر پیدایشان کنی.</p>
    </header>

    <?php if (!$isAuthenticated): ?>
        <div class="home-empty-state wishlist-empty">
            <span class="wishlist-empty__heart" aria-hidden="true">♡</span>
            <h2>برای دیدن علاقه‌مندی‌ها وارد شو</h2>
            <p>با ورود به حساب کاربری می‌توانی محصولات دلخواهت را ذخیره کنی و هر زمان به آن‌ها برگردی.</p>
            <a class="home-cta" href="<?= e(url('/auth?return_to=' . rawurlencode('/wishlist'))) ?>">ورود / ثبت‌نام</a>
        </div>
    <?php elseif ($wishlistItems === []): ?>
        <div class="home-empty-state wishlist-empty">
            <span class="wishlist-empty__heart" aria-hidden="true">♡</span>
            <h2>هنوز محصولی ذخیره نکرده‌ای</h2>
            <p>قلب کنار محصولات را بزن تا انتخاب‌هایت در این صفحه جمع شوند.</p>
            <a class="home-cta" href="<?= e(url('/')) ?>">گشت‌وگذار در فروشگاه</a>
        </div>
    <?php else: ?>
        <div class="wishlist-page__count"><?= fa_num(count($wishlistItems)) ?> محصول ذخیره‌شده</div>
        <div class="product-grid wishlist-grid">
            <?php foreach ($wishlistItems as $wishlistProduct): ?>
                <?php (static function (array $product): void {
                    require __DIR__ . '/../partials/product-card.php';
                })($wishlistProduct); ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
