<?php
/** @var string $file فایل ویوی صفحه (از view() می‌آید) */
/** @var string $title عنوان صفحه */
$flash = flash_get();
$supportFabVisible = Support::visible();
$defaultDescription = 'گیسو بیوتی — فروشگاه آرایشی، بهداشتی، عطر و اکسسوری در اهواز. محصولات اورجینال با ضمانت اصالت کالا و ارسال سریع.';
$pageDescription = is_string($metaDescription ?? null) && trim($metaDescription) !== '' ? trim($metaDescription) : $defaultDescription;
$ogTitle = $ogTitle ?? $title ?? 'گیسو بیوتی';
$ogType = in_array(($ogType ?? 'website'), ['website', 'product', 'article'], true) ? ($ogType ?? 'website') : 'website';
$requestedImage = is_string($ogImage ?? null) ? ltrim($ogImage, '/') : '';
$ogImagePath = $requestedImage !== '' && public_asset_path($requestedImage) !== null ? $requestedImage : 'img/hero.jpg';
$ogImageUrl = absolute_url(asset($ogImagePath));
$requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$requestedOgUrl = $ogUrl ?? null;
if ($requestedOgUrl === false) {
    $ogUrl = false;
} elseif (is_string($requestedOgUrl) && trim($requestedOgUrl) !== '') {
    $ogUrl = absolute_url($requestedOgUrl);
} elseif (is_string($canonicalUrl ?? null) && trim($canonicalUrl) !== '') {
    $ogUrl = absolute_url($canonicalUrl);
} else {
    $ogUrl = absolute_url(is_string($requestPath) ? $requestPath : '/');
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title ?? 'گیسو بیوتی') ?></title>
    <meta name="description" content="<?= e($pageDescription) ?>">
    <?php if (is_string($metaRobots ?? null) && $metaRobots !== ''): ?><meta name="robots" content="<?= e($metaRobots) ?>"><?php endif; ?>
    <?php if (!empty($canonicalUrl)): ?><link rel="canonical" href="<?= e($canonicalUrl) ?>"><?php endif; ?>
    <meta property="og:site_name" content="گیسو بیوتی">
    <meta property="og:locale" content="fa_IR">
    <meta property="og:type" content="<?= e($ogType) ?>">
    <meta property="og:title" content="<?= e($ogTitle) ?>">
    <meta property="og:description" content="<?= e($pageDescription) ?>">
    <?php if ($ogUrl !== false): ?><meta property="og:url" content="<?= e($ogUrl) ?>"><?php endif; ?>
    <meta property="og:image" content="<?= e($ogImageUrl) ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= e($ogTitle) ?>">
    <meta name="twitter:description" content="<?= e($pageDescription) ?>">
    <meta name="twitter:image" content="<?= e($ogImageUrl) ?>">
    <link rel="icon" type="image/svg+xml" href="<?= e(asset('img/favicon.svg')) ?>">
    <link rel="preload" href="<?= e(asset('fonts/Vazirmatn[wght].woff2')) ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/homepage.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/wishlist-tabs.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/categories.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/pages.css')) ?>">
    <?php if (str_contains((string) $file, '/pages/account-')): ?>
        <link rel="stylesheet" href="<?= e(asset('css/account.css')) ?>">
    <?php endif; ?>
    <?php if (str_ends_with((string) $file, '/pages/auth.php') || str_ends_with((string) $file, '/pages/auth-forgot.php')): ?>
        <link rel="stylesheet" href="<?= e(asset('css/auth.css')) ?>">
    <?php endif; ?>
    <?php if (str_ends_with((string) $file, '/pages/cart.php')): ?>
        <link rel="stylesheet" href="<?= e(asset('css/cart.css')) ?>">
    <?php endif; ?>
    <?php if (str_ends_with((string) $file, '/pages/checkout.php') || str_ends_with((string) $file, '/pages/checkout-confirmation.php') || str_ends_with((string) $file, '/pages/order-success.php')): ?>
        <link rel="stylesheet" href="<?= e(asset('css/cart.css')) ?>">
        <link rel="stylesheet" href="<?= e(asset('css/checkout.css')) ?>">
    <?php endif; ?>
    <?php if ($supportFabVisible): ?>
        <link rel="stylesheet" href="<?= e(asset('css/support-fab.css')) ?>">
    <?php endif; ?>
</head>
<body class="storefront<?= $supportFabVisible ? ' has-support-fab' : '' ?>">
    <?php require __DIR__ . '/../partials/header.php'; ?>

    <div class="toast-region" data-toast-region aria-live="polite" aria-atomic="true">
        <?php if ($flash !== null && !(str_ends_with((string)$file, '/pages/checkout.php') && ($checkoutStep ?? 1) === 2)): ?>
            <?php $flashType = ($flash['type'] ?? '') === 'error' ? 'error' : 'success'; ?>
            <div class="flash flash--<?= $flashType ?>" role="<?= $flashType === 'error' ? 'alert' : 'status' ?>" data-flash-toast>
                <?php if ($flashType === 'error'): ?>
                    <svg class="flash__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                <?php else: ?>
                    <svg class="flash__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                <?php endif; ?>
                <span class="flash__text"><?= e((string) ($flash['message'] ?? '')) ?></span>
                <button type="button" class="flash__close" data-flash-close aria-label="بستن پیام">×</button>
            </div>
        <?php endif; ?>
    </div>

    <main class="main<?= str_ends_with((string)$file, '/pages/home.php') ? ' main--home' : '' ?>">
        <?php require $file; ?>
    </main>

    <?php require __DIR__ . '/../partials/footer.php'; ?>
    <?php require __DIR__ . '/../partials/bottom-tabs.php'; ?>
    <?php if ($supportFabVisible): ?>
        <?php require __DIR__ . '/../partials/support-fab.php'; ?>
    <?php endif; ?>
    <?php require __DIR__ . '/../partials/login-required-modal.php'; ?>

    <script src="<?= e(asset('js/app.js')) ?>" defer></script>
    <?php if (str_ends_with((string)$file, '/pages/checkout.php') || str_ends_with((string)$file, '/pages/order-success.php')): ?><script src="<?= e(asset('js/checkout.js')) ?>" defer></script><?php endif; ?>
</body>
</html>
