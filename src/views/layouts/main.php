<?php
/** @var string $file فایل ویوی صفحه (از view() می‌آید) */
/** @var string $title عنوان صفحه */
$flash = flash_get();
$supportFabVisible = Support::visible();
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title ?? 'گیسو بیوتی') ?></title>
    <meta name="description" content="<?= e($metaDescription ?? 'گیسو بیوتی — فروشگاه آرایشی، بهداشتی، عطر و اکسسوری در اهواز. محصولات اورجینال با ضمانت اصالت کالا و ارسال سریع.') ?>">
    <?php if (!empty($canonicalUrl)): ?><link rel="canonical" href="<?= e($canonicalUrl) ?>"><?php endif; ?>
    <link rel="icon" type="image/svg+xml" href="<?= e(asset('img/favicon.svg')) ?>">
    <link rel="preload" href="<?= e(asset('fonts/Vazirmatn[wght].woff2')) ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/homepage.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/wishlist-tabs.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/categories.css')) ?>">
    <?php if (str_ends_with((string) $file, '/pages/auth.php') || str_ends_with((string) $file, '/pages/auth-forgot.php')): ?>
        <link rel="stylesheet" href="<?= e(asset('css/auth.css')) ?>">
    <?php endif; ?>
    <?php if (str_ends_with((string) $file, '/pages/cart.php') || str_ends_with((string) $file, '/pages/placeholder.php') && ($title ?? '') === 'تسویه‌حساب | گیسو بیوتی'): ?>
        <link rel="stylesheet" href="<?= e(asset('css/cart.css')) ?>">
    <?php endif; ?>
    <?php if ($supportFabVisible): ?>
        <link rel="stylesheet" href="<?= e(asset('css/support-fab.css')) ?>">
    <?php endif; ?>
</head>
<body<?= $supportFabVisible ? ' class="has-support-fab"' : '' ?>>
    <?php require __DIR__ . '/../partials/header.php'; ?>

    <main class="main">
        <div class="container">
            <?php if ($flash !== null): ?>
                <div class="flash flash--<?= e($flash['type']) ?>" role="status">
                    <svg class="flash__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    <span><?= e($flash['message']) ?></span>
                </div>
            <?php endif; ?>
        </div>

        <?php require $file; ?>
    </main>

    <?php require __DIR__ . '/../partials/footer.php'; ?>
    <?php require __DIR__ . '/../partials/bottom-tabs.php'; ?>
    <?php if ($supportFabVisible): ?>
        <?php require __DIR__ . '/../partials/support-fab.php'; ?>
    <?php endif; ?>
    <?php require __DIR__ . '/../partials/login-required-modal.php'; ?>

    <script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
