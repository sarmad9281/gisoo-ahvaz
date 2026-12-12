<?php
/**
 * صفحه خانه — گیسو بیوتی
 * متغیرها: $categories, $featured, $newest, $heroBanner, $promoBanner, $searchQuery, $searchResults
 */
$heroImage = $heroBanner ? asset((string) $heroBanner['image']) : asset('img/hero.jpg');
$heroTitle = $heroBanner ? (string) $heroBanner['title'] : 'زیبایی تو، امضای تو';
$heroSubtitle = $heroBanner ? (string) $heroBanner['subtitle'] : 'جدیدترین عطرها و لوازم آرایشی اورجینال با ضمانت اصالت کالا';
$heroLink = $heroBanner ? (string) $heroBanner['link'] : '/category/perfume';
?>
<div class="home">

    <!-- ===== هیرو ===== -->
    <section class="hero">
        <div class="container">
            <div class="hero__card reveal">
                <div class="hero__content">
                    <span class="hero__eyebrow">
                        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l1.8 6.2L20 10l-6.2 1.8L12 18l-1.8-6.2L4 10l6.2-1.8L12 2z"/></svg>
                        فروشگاه تخصصی زیبایی در اهواز
                    </span>
                    <h1 class="hero__title"><?= e($heroTitle) ?></h1>
                    <p class="hero__subtitle"><?= e($heroSubtitle) ?></p>
                    <div class="hero__actions">
                        <a class="btn btn--primary btn--lg" href="<?= e(url($heroLink)) ?>">
                            خرید کنید
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
                        </a>
                        <a class="btn btn--glass btn--lg" href="<?= $searchQuery !== '' ? '#searchResultsTitle' : '#categories' ?>"><?= $searchQuery !== '' ? 'مشاهده نتایج' : 'مشاهده دسته‌ها' ?></a>
                    </div>
                    <ul class="hero__points">
                        <li>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                            ضمانت اصالت کالا
                        </li>
                        <li>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="15" height="13" rx="1"/><path d="M16 8h4l3 3v5h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                            ارسال سریع اهواز
                        </li>
                        <li>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                            پرداخت امن
                        </li>
                    </ul>
                </div>
                <div class="hero__media">
                    <img src="<?= e($heroImage) ?>" alt="<?= e($heroTitle) ?>">
                    <span class="hero__float hero__float--1">
                        <img src="<?= e(asset('icons/3d/perfume.svg')) ?>" alt="" aria-hidden="true">
                        عطر اورجینال
                    </span>
                    <span class="hero__float hero__float--2">
                        <img src="<?= e(asset('icons/3d/makeup.svg')) ?>" alt="" aria-hidden="true">
                        تا ۳۰٪ تخفیف
                    </span>
                </div>
            </div>
        </div>
    </section>

    <?php if ($searchQuery !== ''): ?>
        <section class="section" aria-labelledby="searchResultsTitle">
            <div class="container">
                <div class="section__head">
                    <div>
                        <span class="section__eyebrow">نتایج جستجو</span>
                        <h2 class="section__title" id="searchResultsTitle">نتایج برای «<?= e($searchQuery) ?>»</h2>
                    </div>
                    <span class="toolbar__count"><?= fa_num(count($searchResults)) ?> محصول</span>
                </div>
                <?php if ($searchResults !== []): ?>
                    <div class="product-grid">
                        <?php foreach ($searchResults as $searchProduct): ?>
                            <?php (static function (array $product): void {
                                require __DIR__ . '/../partials/product-card.php';
                            })($searchProduct); ?>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <img src="<?= e(asset('icons/3d/sparkle.svg')) ?>" alt="" aria-hidden="true">
                        <h2>محصولی پیدا نشد</h2>
                        <p>عبارت دیگری را امتحان کنید یا همه‌ی محصولات را ببینید.</p>
                        <a class="btn btn--outline" href="<?= e(url('/')) ?>">پاک‌کردن جستجو</a>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    <?php else: ?>

    <!-- ===== دسته‌بندی‌ها ===== -->
    <section class="section" id="categories">
        <div class="container">
            <div class="section__head reveal">
                <div>
                    <span class="section__eyebrow">خرید بر اساس دسته</span>
                    <h2 class="section__title">دسته‌بندی‌های گیسو</h2>
                </div>
                <p class="section__desc">از عطر و مراقبت پوست تا آرایش و اکسسوری — همه‌چیز برای زیبایی تو</p>
            </div>
            <div class="category-grid">
                <?php foreach ($categories as $category): ?>
                    <?php require __DIR__ . '/../partials/category-card.php'; ?>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- ===== پرفروش‌ها ===== -->
    <section class="section section--tint">
        <div class="container">
            <div class="section__head reveal">
                <div>
                    <span class="section__eyebrow">محبوب‌ترین‌ها</span>
                    <h2 class="section__title">پرفروش‌های گیسو بیوتی</h2>
                </div>
                <a class="btn btn--outline" href="<?= e(url('/category/perfume')) ?>">مشاهده همه</a>
            </div>
            <div class="product-grid">
                <?php foreach ($featured as $featuredProduct): ?>
                    <?php (static function (array $product): void {
                        require __DIR__ . '/../partials/product-card.php';
                    })($featuredProduct); ?>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- ===== بنر تبلیغاتی ===== -->
    <?php if ($promoBanner): ?>
        <section class="section">
            <div class="container">
                <a class="promo reveal" href="<?= e(url((string) $promoBanner['link'])) ?>">
                    <span class="promo__content">
                        <span class="promo__eyebrow">پیشنهاد ویژه</span>
                        <span class="promo__title"><?= e($promoBanner['title']) ?></span>
                        <span class="promo__subtitle"><?= e($promoBanner['subtitle']) ?></span>
                        <span class="btn btn--light">خرید با تخفیف</span>
                    </span>
                    <span class="promo__media">
                        <img src="<?= e(asset((string) $promoBanner['image'])) ?>" alt="<?= e($promoBanner['title']) ?>" loading="lazy">
                    </span>
                </a>
            </div>
        </section>
    <?php endif; ?>

    <!-- ===== جدیدترین‌ها ===== -->
    <section class="section">
        <div class="container">
            <div class="section__head reveal">
                <div>
                    <span class="section__eyebrow">تازه رسیده</span>
                    <h2 class="section__title">جدیدترین محصولات</h2>
                </div>
                <a class="btn btn--outline" href="<?= e(url('/category/skincare')) ?>">مشاهده همه</a>
            </div>
            <div class="product-grid">
                <?php foreach ($newest as $newestProduct): ?>
                    <?php (static function (array $product): void {
                        require __DIR__ . '/../partials/product-card.php';
                    })($newestProduct); ?>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <?php endif; ?>

    <!-- ===== مزایا ===== -->
    <section class="section section--tint">
        <div class="container">
            <div class="section__head reveal">
                <div>
                    <span class="section__eyebrow">چرا گیسو؟</span>
                    <h2 class="section__title">خرید مطمئن و لذت‌بخش</h2>
                </div>
            </div>
            <div class="benefits-grid">
                <div class="benefit reveal">
                    <span class="benefit__icon"><img src="<?= e(asset('icons/3d/shield.svg')) ?>" alt="" aria-hidden="true"></span>
                    <h3>کالای اورجینال</h3>
                    <p>همه محصولات با ضمانت اصالت کالا و امکان بازگشت در صورت عدم تطابق.</p>
                </div>
                <div class="benefit reveal">
                    <span class="benefit__icon"><img src="<?= e(asset('icons/3d/truck.svg')) ?>" alt="" aria-hidden="true"></span>
                    <h3>ارسال سریع اهواز</h3>
                    <p>داخل اهواز با اسنپ/پیک همان روز یا تا ۲۴ ساعت؛ سایر شهرها با پست.</p>
                </div>
                <div class="benefit reveal">
                    <span class="benefit__icon"><img src="<?= e(asset('icons/3d/lock.svg')) ?>" alt="" aria-hidden="true"></span>
                    <h3>پرداخت امن</h3>
                    <p>درگاه پرداخت آنلاین و کارت‌به‌کارت با تایید رسید توسط پشتیبانی.</p>
                </div>
                <div class="benefit reveal">
                    <span class="benefit__icon"><img src="<?= e(asset('icons/3d/support.svg')) ?>" alt="" aria-hidden="true"></span>
                    <h3>پشتیبانی صمیمی</h3>
                    <p>مشاوره انتخاب محصول و پاسخگویی سریع در ساعات کاری فروشگاه.</p>
                </div>
            </div>
        </div>
    </section>
</div>
