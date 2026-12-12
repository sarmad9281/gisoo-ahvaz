<?php
/** هدر فروشگاه — گیسو بیوتی */
$navCategories = Category::allActive();
$currentPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
?>
<header class="site-header" id="siteHeader">
    <!-- نوار اطلاع‌رسانی بالا -->
    <div class="topbar">
        <div class="container topbar__inner">
            <span class="topbar__msg">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="15" height="13" rx="1"/><path d="M16 8h4l3 3v5h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                ارسال سریع داخل اهواز — تحویل همان روز یا تا ۲۴ ساعت
            </span>
            <a class="topbar__phone" href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) setting('shop_mobile', ''))) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                <span><?= e(setting('shop_mobile', '۰۹۱۲۳۴۵۶۷۸۹')) ?></span>
            </a>
        </div>
    </div>

    <!-- هدر اصلی -->
    <div class="header-main">
        <div class="container header-main__inner">
            <button class="icon-btn header__menu-btn" id="menuBtn" aria-label="باز کردن منو" aria-expanded="false">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            </button>

            <a class="logo" href="<?= e(url('/')) ?>" aria-label="گیسو بیوتی — صفحه اصلی">
                <span class="logo__mark" aria-hidden="true">
                    <svg viewBox="0 0 48 48" fill="none"><defs><linearGradient id="logoGrad" x1="0" y1="0" x2="48" y2="48"><stop offset="0" stop-color="#F7A8C4"/><stop offset=".55" stop-color="#E84C88"/><stop offset="1" stop-color="#C94F9E"/></linearGradient></defs><rect x="2" y="2" width="44" height="44" rx="14" fill="url(#logoGrad)"/><path d="M24 10l2.2 8.6L35 21l-8.8 2.4L24 32l-2.2-8.6L13 21l8.8-2.4L24 10z" fill="#fff" opacity=".95"/><circle cx="34" cy="33" r="2.4" fill="#FFE3EE"/><circle cx="14" cy="33" r="1.8" fill="#FFE3EE"/></svg>
                </span>
                <span class="logo__text">
                    <span class="logo__name">گیسو بیوتی</span>
                    <span class="logo__tag">Gisoo Beauty</span>
                </span>
            </a>

            <form class="search" action="<?= e(url('/')) ?>" method="get" role="search">
                <input type="search" name="q" value="<?= e(is_string($_GET['q'] ?? null) ? $_GET['q'] : '') ?>" placeholder="جستجو در محصولات…" aria-label="جستجو">
                <button type="submit" aria-label="جستجو">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                </button>
            </form>

            <div class="header__actions">
                <a class="icon-btn header__account" href="<?= e(url('/auth')) ?>" aria-label="ورود / حساب کاربری">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    <span class="header__action-label">ورود</span>
                </a>
                <a class="icon-btn header__cart" href="<?= e(url('/cart')) ?>" aria-label="سبد خرید">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                    <span class="cart-badge" id="cartBadge" hidden>۰</span>
                    <span class="header__action-label">سبد</span>
                </a>
            </div>
        </div>
    </div>

    <!-- ناوبری دسته‌ها -->
    <nav class="main-nav" aria-label="دسته‌بندی‌ها">
        <div class="container main-nav__inner">
            <a class="main-nav__link <?= $currentPath === '/' ? 'is-active' : '' ?>" href="<?= e(url('/')) ?>">خانه</a>
            <?php foreach ($navCategories as $cat): ?>
                <a class="main-nav__link <?= str_contains($currentPath, '/category/' . $cat['slug']) ? 'is-active' : '' ?>" href="<?= e(url('/category/' . $cat['slug'])) ?>"><?= e($cat['name']) ?></a>
            <?php endforeach; ?>
            <a class="main-nav__link main-nav__link--accent" href="<?= e(url('/order/track')) ?>">پیگیری سفارش</a>
        </div>
    </nav>

    <!-- منوی موبایل (کشویی) -->
    <div class="mobile-menu" id="mobileMenu" hidden>
        <div class="mobile-menu__head">
            <span class="logo__name">گیسو بیوتی</span>
            <button class="icon-btn" id="menuCloseBtn" aria-label="بستن منو">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <nav class="mobile-menu__nav" aria-label="منوی موبایل">
            <a href="<?= e(url('/')) ?>">خانه</a>
            <?php foreach ($navCategories as $cat): ?>
                <a href="<?= e(url('/category/' . $cat['slug'])) ?>"><?= e($cat['name']) ?></a>
            <?php endforeach; ?>
            <a href="<?= e(url('/cart')) ?>">سبد خرید</a>
            <a href="<?= e(url('/auth')) ?>">ورود / ثبت‌نام</a>
            <a href="<?= e(url('/order/track')) ?>">پیگیری سفارش</a>
            <a href="<?= e(url('/about')) ?>">درباره ما</a>
            <a href="<?= e(url('/contact')) ?>">تماس با ما</a>
        </nav>
    </div>
    <div class="menu-overlay" id="menuOverlay" hidden></div>

    <!-- ناوبری پایین موبایل -->
    <nav class="bottom-nav" aria-label="ناوبری سریع">
        <a class="bottom-nav__item <?= $currentPath === '/' ? 'is-active' : '' ?>" href="<?= e(url('/')) ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
            <span>خانه</span>
        </a>
        <a class="bottom-nav__item" href="<?= e(url('/#categories')) ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/></svg>
            <span>دسته‌ها</span>
        </a>
        <a class="bottom-nav__item" href="<?= e(url('/cart')) ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
            <span>سبد</span>
        </a>
        <a class="bottom-nav__item" href="<?= e(url('/auth')) ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            <span>حساب</span>
        </a>
    </nav>
</header>
