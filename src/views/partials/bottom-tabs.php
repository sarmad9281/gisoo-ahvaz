<?php
$tabPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');
$basePath = rtrim('/' . trim((string) (parse_url((string) config('app.base_url', ''), PHP_URL_PATH) ?? ''), '/'), '/');
if ($basePath !== '' && ($tabPath === $basePath || str_starts_with($tabPath, $basePath . '/'))) {
    $tabPath = substr($tabPath, strlen($basePath)) ?: '/';
}
$tabPath = '/' . trim($tabPath, '/');
$tabPath = $tabPath === '/' ? '/' : rtrim($tabPath, '/');
$cartCount = Cart::countForCurrentKey();
$isHomeTab = $tabPath === '/';
$isCategoryTab = $tabPath === '/categories' || $tabPath === '/products' || str_starts_with($tabPath, '/category/');
$isCartTab = $tabPath === '/cart';
$isAccountTab = in_array($tabPath, ['/auth', '/account'], true) || str_starts_with($tabPath, '/account/');
$accountTabHref = !empty($_SESSION['user_id']) ? '/account' : '/auth?return_to=%2Faccount';
?>
<nav class="bottom-nav bottom-nav--glassy" aria-label="ناوبری اصلی">
    <a class="bottom-nav__item <?= $isHomeTab ? 'is-active' : '' ?>" href="<?= e(url('/')) ?>" <?= $isHomeTab ? 'aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg>
        <span>خانه</span>
    </a>
    <a class="bottom-nav__item <?= $isCategoryTab ? 'is-active' : '' ?>" href="<?= e(url('/categories')) ?>" <?= $isCategoryTab ? 'aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/></svg>
        <span>دسته‌بندی‌ها</span>
    </a>
    <a class="bottom-nav__item <?= $isCartTab ? 'is-active' : '' ?>" href="<?= e(url('/cart')) ?>" <?= $isCartTab ? 'aria-current="page"' : '' ?>>
        <span class="bottom-nav__icon-wrap" data-cart-badge-wrap>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 4h2l2.2 10.2a2 2 0 0 0 2 1.6h8.2a2 2 0 0 0 1.9-1.4L21 8H6"/><circle cx="10" cy="20" r="1"/><circle cx="18" cy="20" r="1"/></svg>
            <?php if ($cartCount > 0): ?><span class="bottom-nav__badge" data-cart-badge><?= fa_num($cartCount) ?></span><?php endif; ?>
        </span>
        <span>سبد خرید</span>
    </a>
    <a class="bottom-nav__item <?= $isAccountTab ? 'is-active' : '' ?>" href="<?= e(url($accountTabHref)) ?>" <?= $isAccountTab ? 'aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
        <span>حساب من</span>
    </a>
</nav>
