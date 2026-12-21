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
        <?php require __DIR__ . '/../partials/home-banner.php'; ?>
        <?php if ($categories !== []): ?>
            <section class="home-section container" aria-labelledby="homeCategoriesTitle">
                <div class="home-section-heading">
                    <div>

                        <h1 id="homeCategoriesTitle">دسته‌بندی‌ها</h1>
                    </div>
                    <a class="text-link" href="<?= e(url('/categories')) ?>">مشاهده همه ←</a>
                </div>
                <div class="horizontal-rail category-rail" id="categoryRail" tabindex="0" aria-label="دسته‌بندی‌های محصولات">
                    <?php foreach ($categories as $category): $categoryImage = catalog_category_image(isset($category['image']) ? (string)$category['image'] : null, (string)($category['slug'] ?? '')); ?>
                        <a class="home-category-card" href="<?= e(url('/category/' . $category['slug'])) ?>" data-depth-card>
                            <span class="home-category-card__art<?= strtolower(pathinfo($categoryImage, PATHINFO_EXTENSION)) === 'svg' ? '' : ' home-category-card__art--photo' ?>"><img src="<?= e(asset($categoryImage)) ?>" alt="" loading="lazy"></span>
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

                            <h2 id="dealsTitle">پیشنهادهای ویژه</h2>
                        </div>
                        <span class="deal-limited">مدت محدود</span>
                    </div>
                    <div class="horizontal-rail deal-rail<?= count($deals) === 1 ? ' deal-rail--single' : '' ?>" aria-label="محصولات دارای تخفیف ویژه">
                        <?php foreach ($deals as $dealProduct): ?>
                            <?php (static function (array $product, bool $isAuthenticated, bool $isDeal = true): void {
                                require __DIR__ . '/../partials/home-product-card.php';
                            })($dealProduct, $isAuthenticated); ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!empty($homeBrands)): ?>
            <section class="container home-brands" aria-labelledby="homeBrandsTitle">
                <h2 id="homeBrandsTitle">برندها</h2>
                <div class="home-brands__rail" tabindex="0">
                    <?php foreach ($homeBrands as $brand):
                        try { $brandLink=HomepageAdmin::normalizeBrandLink($brand['link'] ?? null); } catch (DomainException) { continue; }
                        $logo=(string)($brand['image'] ?? '');
                        if ($logo !== '' && preg_match('/-3d\.jpg$/iD', $logo)) $logo='';
                        $initial=function_exists('mb_substr') ? mb_substr((string)$brand['title'],0,1,'UTF-8') : (preg_match('/^./u',(string)$brand['title'],$m) ? $m[0] : '');
                    ?>
                    <a class="home-brands__item" href="<?= e(url($brandLink)) ?>">
                        <?php if ($logo !== ''): ?><img src="<?= e(asset($logo)) ?>" alt="" loading="lazy" width="44" height="44"><?php else: ?><span class="home-brands__initial" aria-hidden="true"><?= e($initial) ?></span><?php endif; ?>
                        <span><?= e($brand['title']) ?></span>
                    </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($newest !== []): ?>
            <section class="home-section container" aria-labelledby="newestTitle">
                <div class="home-section-heading">
                    <div>

                        <h2 id="newestTitle">جدیدترین محصولات</h2>
                    </div>
                    <a class="text-link" href="<?= e(url('/products')) ?>">مشاهده همه <span aria-hidden="true">←</span></a>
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
            <span class="assurance-card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="#4E2278" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2 20 5v6c0 5-3 8-8 11-5-3-8-6-8-11V5z"/><path d="m8 12 3 3 5-6" stroke="#C99352"/></svg></span>
            <span><strong>ضمانت اصالت کالا</strong><small>کالاهای اصل و منتخب</small></span>
        </div>
        <div class="assurance-card">
            <span class="assurance-card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="#4E2278" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 6h12v10H2zM14 10h4l4 4v2h-8M6 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM18 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4z"/><path d="M5 9h6" stroke="#C99352"/></svg></span>
            <span><strong>ارسال به سراسر کشور</strong><small>پیک اهواز و پست</small></span>
        </div>
        <div class="assurance-card">
            <span class="assurance-card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="#4E2278" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 10a7 7 0 1 1 1 7M5 5v5h5M9 11h7v7H9z"/><path d="M10 13h5" stroke="#C99352"/></svg></span>
            <span><strong>امکان بازگشت کالا</strong><small>مطابق قوانین فروشگاه</small></span>
        </div>
        <div class="assurance-card">
            <span class="assurance-card__icon"><svg viewBox="0 0 24 24" fill="none" stroke="#4E2278" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 11a8 8 0 0 1 16 0v5h-3v-5h3M4 11v5h3v-5H4M17 19h-5"/><path d="M11 19h2" stroke="#C99352"/></svg></span>
            <span><strong>مشاورهٔ تخصصی</strong><small>راهنمایی پیش از خرید</small></span>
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
