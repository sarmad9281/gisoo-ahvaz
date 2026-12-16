<?php
/** @var array $categories @var array $highlights @var array $deals @var array $newest */
$storyDataForClient = [];
foreach ($highlights as $highlight) {
    $slides = [];
    foreach (($highlight['stories'] ?? []) as $story) {
        $slides[] = [
            'image' => asset((string) ($story['image'] ?? $highlight['cover_image'] ?? 'img/stories/skincare.jpg')),
            'alt' => (string) ($story['alt'] ?? $highlight['title'] ?? 'گیسو بیوتی'),
        ];
    }
    if ($slides !== []) {
        $storyDataForClient[] = ['title' => (string) ($highlight['title'] ?? ''), 'stories' => $slides];
    }
}
?>
<div class="homepage">
    <?php if ($highlights !== []): ?>
        <section class="story-highlights container" aria-label="هایلایت‌های گیسو بیوتی">
            <div class="story-highlights__scroller" id="storyHighlights">
                <?php foreach ($highlights as $index => $highlight): ?>
                    <?php $cover = (string) ($highlight['cover_image'] ?? ($highlight['stories'][0]['image'] ?? 'img/stories/skincare.jpg')); ?>
                    <button class="story-highlight" type="button" data-story-index="<?= (int) $index ?>" aria-label="مشاهده استوری‌های <?= e($highlight['title']) ?>">
                        <span class="story-highlight__ring"><img src="<?= e(asset($cover)) ?>" alt="" loading="lazy"></span>
                        <span class="story-highlight__title"><?= e($highlight['title']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($searchQuery !== ''): ?>
        <section class="home-search-results container" aria-labelledby="homeSearchTitle">
            <div class="home-section-heading">
                <div>
                    <span class="eyebrow">جستجو در گیسو</span>
                    <h1 id="homeSearchTitle">نتایج برای «<?= e($searchQuery) ?>»</h1>
                </div>
                <span class="result-count"><?= fa_num(count($searchResults)) ?> محصول</span>
            </div>
            <?php if ($searchResults !== []): ?>
                <div class="home-search-results__grid">
                    <?php foreach ($searchResults as $searchProduct): ?>
                        <?php (static function (array $product, bool $isAuthenticated, bool $isDeal = false): void {
                            require __DIR__ . '/../partials/home-product-card.php';
                        })($searchProduct, $isAuthenticated); ?>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="home-empty-state">
                    <img src="<?= e(asset('icons/3d/sparkle.svg')) ?>" alt="" aria-hidden="true">
                    <h2>محصولی با این عبارت پیدا نشد</h2>
                    <p>نام محصول یا برند دیگری را جستجو کنید.</p>
                    <a class="home-cta home-cta--soft" href="<?= e(url('/')) ?>">بازگشت به فروشگاه</a>
                </div>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <?php $banner = $heroBanner ?? null; require __DIR__ . '/../partials/home-banner.php'; ?>
        <?php if ($categories !== []): ?>
            <section class="home-section container" aria-labelledby="homeCategoriesTitle">
                <div class="home-section-heading">
                    <div>
                        <span class="eyebrow">انتخاب کن، بدرخش</span>
                        <h1 id="homeCategoriesTitle">دسته‌بندی‌های گیسو</h1>
                    </div>
                    <span class="section-hint">برای دیدن همه، افقی بکشید</span>
                </div>
                <div class="horizontal-rail category-rail" id="categoryRail" tabindex="0" aria-label="دسته‌بندی‌های محصولات">
                    <?php foreach ($categories as $category): ?>
                        <a class="home-category-card" href="<?= e(url('/category/' . $category['slug'])) ?>" data-depth-card>
                            <span class="home-category-card__art"><img src="<?= e(asset((string) ($category['image'] ?? 'icons/3d/perfume.svg'))) ?>" alt="" loading="lazy"></span>
                            <span class="home-category-card__name"><?= e($category['name']) ?></span>
                            <span class="home-category-card__arrow" aria-hidden="true">←</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($deals !== []): ?>
            <section class="deals-section" aria-labelledby="dealsTitle">
                <div class="container">
                    <div class="home-section-heading home-section-heading--deals">
                        <div>
                            <span class="eyebrow eyebrow--light">فقط برای مدت محدود</span>
                            <h2 id="dealsTitle">تخفیف‌های ویژه</h2>
                        </div>
                        <span class="deals-mark" aria-hidden="true">٪</span>
                    </div>
                    <div class="horizontal-rail deal-rail" aria-label="محصولات دارای تخفیف ویژه">
                        <?php foreach ($deals as $dealProduct): ?>
                            <?php (static function (array $product, bool $isAuthenticated, bool $isDeal = true): void {
                                require __DIR__ . '/../partials/home-product-card.php';
                            })($dealProduct, $isAuthenticated); ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <?php $banner = $promoBanner ?? null; require __DIR__ . '/../partials/home-banner.php'; ?>
        <?php if ($newest !== []): ?>
            <section class="home-section container" aria-labelledby="newestTitle">
                <div class="home-section-heading">
                    <div>
                        <span class="eyebrow">تازه از راه رسیده</span>
                        <h2 id="newestTitle">جدیدترین‌های گیسو</h2>
                    </div>
                    <a class="text-link" href="<?= e(url('/products')) ?>">دیدن محصولات <span aria-hidden="true">←</span></a>
                </div>
                <div class="horizontal-rail newest-rail" aria-label="جدیدترین محصولات">
                    <?php foreach ($newest as $newProduct): ?>
                        <?php (static function (array $product, bool $isAuthenticated, bool $isDeal = false): void {
                            require __DIR__ . '/../partials/home-product-card.php';
                        })($newProduct, $isAuthenticated); ?>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    <?php endif; ?>

    <section class="assurance-section container" aria-label="مزایای خرید از گیسو">
        <div class="assurance-card">
            <span class="assurance-card__icon"><img src="<?= e(asset('icons/3d/shield.svg')) ?>" alt="" loading="lazy"></span>
            <span><strong>ضمانت اصالت کالا</strong><small>با خیال راحت انتخاب کن</small></span>
        </div>
        <div class="assurance-card">
            <span class="assurance-card__icon"><img src="<?= e(asset('icons/3d/truck.svg')) ?>" alt="" loading="lazy"></span>
            <span><strong>ارسال به سراسر کشور</strong><small>اهواز و همه‌ی شهرها</small></span>
        </div>
        <div class="assurance-card">
            <span class="assurance-card__icon"><img src="<?= e(asset('icons/3d/sparkle.svg')) ?>" alt="" loading="lazy"></span>
            <span><strong>امکان بازگشت کالا</strong><small>طبق شرایط فروشگاه</small></span>
        </div>
        <div class="assurance-card">
            <span class="assurance-card__icon"><img src="<?= e(asset('icons/3d/support.svg')) ?>" alt="" loading="lazy"></span>
            <span><strong>مشاوره‌ی صمیمی</strong><small>برای انتخاب بهتر</small></span>
        </div>
    </section>

    <?php if ($highlights !== []): ?>
        <script type="application/json" id="storyData"><?= json_encode($storyDataForClient, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
        <div class="story-viewer" id="storyViewer" hidden aria-hidden="true">
            <div class="story-viewer__scrim" data-close-story></div>
            <section class="story-viewer__dialog" role="dialog" aria-modal="true" aria-label="نمایش استوری">
                <div class="story-viewer__progress" id="storyProgress" aria-hidden="true"></div>
                <button class="story-viewer__close" type="button" data-close-story aria-label="بستن استوری">×</button>
                <button class="story-viewer__nav story-viewer__nav--prev" type="button" data-story-prev aria-label="استوری قبلی"><span aria-hidden="true">‹</span></button>
                <img class="story-viewer__image" id="storyViewerImage" src="" alt="">
                <button class="story-viewer__nav story-viewer__nav--next" type="button" data-story-next aria-label="استوری بعدی"><span aria-hidden="true">›</span></button>
            </section>
        </div>
    <?php endif; ?>
</div>
