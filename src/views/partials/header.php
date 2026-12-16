<?php
/** Shared sticky header for the Gisoo Beauty homepage redesign. */
$navCategories = Category::allActive();
$isAuthenticated = !empty($_SESSION['user_id']);
$headerPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');
$headerBase = rtrim('/' . trim((string) (parse_url((string) config('app.base_url', ''), PHP_URL_PATH) ?? ''), '/'), '/');
if ($headerBase !== '' && ($headerPath === $headerBase || str_starts_with($headerPath, $headerBase . '/'))) $headerPath = substr($headerPath, strlen($headerBase)) ?: '/';
$headerPath = '/' . trim($headerPath, '/');
$cartCount = Cart::countForCurrentKey();
?>
<?php require __DIR__ . '/announcement-bar.php'; ?>
<header class="site-header" id="siteHeader">
    <div class="header-main container">
        <button class="icon-btn header__menu-btn" id="menuBtn" type="button" aria-label="باز کردن دسته‌بندی‌ها" aria-expanded="false" aria-controls="mobileMenu">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>

        <a class="brand-wordmark" href="<?= e(url('/')) ?>" aria-label="Gisoo — صفحه اصلی">
            <span>Gisoo</span>
            <small>BEAUTY</small>
        </a>

        <nav class="desktop-nav" aria-label="ناوبری اصلی دسکتاپ">
            <a href="<?= e(url('/')) ?>" class="<?= $headerPath === '/' ? 'is-active' : '' ?>" <?= $headerPath === '/' ? 'aria-current="page"' : '' ?>>خانه</a>
            <?php $categoriesActive = $headerPath === '/categories' || str_starts_with($headerPath, '/category/'); ?>
            <a href="<?= e(url('/categories')) ?>" class="<?= $categoriesActive ? 'is-active' : '' ?>" <?= $categoriesActive ? 'aria-current="page"' : '' ?>>دسته‌بندی‌ها</a>
            <?php $productsActive = $headerPath === '/products' || str_starts_with($headerPath, '/product/'); ?>
            <a href="<?= e(url('/products')) ?>" class="<?= $productsActive ? 'is-active' : '' ?>" <?= $productsActive ? 'aria-current="page"' : '' ?>>همه محصولات</a>
        </nav>
        <form class="header-search header-search--desktop" action="<?= e(url('/')) ?>" method="get" role="search">
            <label class="visually-hidden" for="desktopSearchInput">جستجو در محصولات</label>
            <input id="desktopSearchInput" type="search" name="q" value="<?= e(is_string($_GET['q'] ?? null) ? $_GET['q'] : '') ?>" placeholder="جستجو در محصولات و برندها…" autocomplete="off">
            <button type="submit" aria-label="اجرای جستجو"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7.5"/><path d="m16.5 16.5 4 4"/></svg></button>
        </form>
        <div class="header__actions">
            <button class="icon-btn header__search-toggle" id="searchToggle" type="button" aria-label="جستجو" aria-expanded="false" aria-controls="headerSearch">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7.5"/><path d="m16.5 16.5 4 4"/></svg>
            </button>
            <form class="header-search" id="headerSearch" action="<?= e(url('/')) ?>" method="get" role="search" hidden>
                <label class="visually-hidden" for="headerSearchInput">جستجو در محصولات</label>
                <input id="headerSearchInput" type="search" name="q" value="<?= e(is_string($_GET['q'] ?? null) ? $_GET['q'] : '') ?>" placeholder="نام محصول یا برند…" autocomplete="off">
                <button type="submit" aria-label="اجرای جستجو">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7.5"/><path d="m16.5 16.5 4 4"/></svg>
                </button>
            </form>

            <a class="header-action header-action--cart header-action--desktop-cart <?= $headerPath === '/cart' ? 'is-active' : '' ?>" <?= $headerPath === '/cart' ? 'aria-current="page"' : '' ?> href="<?= e(url('/cart')) ?>" aria-label="سبد خرید" title="سبد خرید">
                <span class="header-cart__icon-wrap" data-cart-badge-wrap data-badge-class="header-cart__badge"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 4h2l2.2 10.2a2 2 0 0 0 2 1.6h8.2a2 2 0 0 0 1.9-1.4L21 8H6"/><circle cx="10" cy="20" r="1"/><circle cx="18" cy="20" r="1"/></svg><?php if ($cartCount > 0): ?><span class="header-cart__badge" data-cart-badge><?= e(fa_num($cartCount)) ?></span><?php endif; ?></span>
                <span class="header-action__label">سبد خرید</span>
            </a>
            <?php if ($isAuthenticated): ?>
                <a class="header-action header-action--wishlist" href="<?= e(url('/wishlist')) ?>" aria-label="علاقه‌مندی‌های من" title="علاقه‌مندی‌ها">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.8 8.8c0 5.2-8.8 10.2-8.8 10.2S3.2 14 3.2 8.8A4.6 4.6 0 0 1 12 6.3a4.6 4.6 0 0 1 8.8 2.5Z"/></svg>
                </a>
                <details class="account-menu">
                    <summary class="header-action" aria-label="منوی حساب کاربری">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                        <span class="header-action__label">حساب</span>
                    </summary>
                    <div class="account-menu__panel">
                        <a href="<?= e(url('/account')) ?>">حساب کاربری</a>
                        <a href="<?= e(url('/account/orders')) ?>">سفارش‌های من</a>
                        <a href="<?= e(url('/account/addresses')) ?>">نشانی‌های من</a>
                        <form action="<?= e(url('/auth/logout')) ?>" method="post">
                            <?= csrf_field() ?>
                            <button class="account-menu__logout" type="submit">خروج از حساب</button>
                        </form>
                    </div>
                </details>
            <?php else: ?>
                <a class="login-link" href="<?= e(url('/auth')) ?>">ورود / ثبت‌نام</a>
            <?php endif; ?>
        </div>
    </div>

</header>

<div class="menu-overlay" id="menuOverlay" hidden></div>
<aside class="mobile-menu" id="mobileMenu" aria-label="فهرست دسته‌بندی‌ها" hidden>
        <div class="mobile-menu__head">
            <span class="mobile-menu__title">دسته‌بندی‌ها</span>
            <button class="icon-btn" id="menuCloseBtn" type="button" aria-label="بستن منو">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m18 6-12 12M6 6l12 12"/></svg>
            </button>
        </div>
        <nav class="mobile-menu__nav">
            <a href="<?= e(url('/')) ?>">خانه</a>
            <a href="<?= e(url('/products')) ?>">همه محصولات</a>
            <?php foreach ($navCategories as $category): ?>
                <a href="<?= e(url('/category/' . $category['slug'])) ?>">
                    <img src="<?= e(asset((string) $category['image'])) ?>" alt="" aria-hidden="true">
                    <?= e($category['name']) ?>
                </a>
            <?php endforeach; ?>
            <a href="<?= e(url('/order/track')) ?>">پیگیری سفارش</a>
            <a href="<?= e(url('/about')) ?>">درباره گیسو</a>
            <a href="<?= e(url('/contact')) ?>">تماس با ما</a>
        </nav>
</aside>
