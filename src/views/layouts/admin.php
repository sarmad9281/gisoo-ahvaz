<?php /** @var string $file */ ?>
<!doctype html><html lang="fa" dir="rtl"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= e($title ?? 'پنل مدیریت | گیسو بیوتی') ?></title>
<link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>"><link rel="stylesheet" href="<?= e(asset('css/admin-panel.css')) ?>"><link rel="stylesheet" href="<?= e(asset('css/jalali-wheel-picker.css')) ?>">
<script defer src="<?= e(asset('js/jalali-wheel-picker.js')) ?>"></script><script defer src="<?= e(asset('js/admin-panel.js')) ?>"></script>
</head><body class="admin-body<?= $useShell ? '' : ' admin-body--auth' ?>">
<?php if (!$useShell): ?><main class="panel-auth"><?php require $file; ?></main>
<?php else: ?><div class="panel-shell">
<header class="panel-topbar">
<button class="panel-menu-btn" type="button" data-panel-menu-open aria-controls="panelSidebar" aria-expanded="false" aria-label="باز کردن منو"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button>
<span class="topbar-brand">Gisoo <small>BEAUTY · مدیریت</small></span>
<span class="admin-badge <?= $shellSalesEnabled ? 'admin-badge--success' : 'admin-badge--danger' ?>"><?= $shellSalesEnabled ? 'فروش فعال' : 'فروش بسته' ?></span>
<span class="topbar-date"><?= e($currentJalaliDate) ?></span><span class="topbar-spacer"></span>
<a class="topbar-site" href="<?= e(url('/')) ?>" target="_blank" rel="noopener">مشاهده سایت</a>
<form method="post" action="<?= e(url('/admin/logout')) ?>"><?= admin_csrf_field() ?><button class="admin-button admin-button--quiet topbar-logout" type="submit">خروج امن</button></form>
</header>
<div class="panel-overlay" id="panelOverlay" hidden></div>
<aside class="panel-sidebar" id="panelSidebar" aria-label="ناوبری پنل مدیریت">
<div class="sidebar-brand"><span><b>Gisoo</b><small>BEAUTY · مدیریت فروشگاه</small></span><button type="button" data-panel-menu-close aria-label="بستن منو">×</button></div>
<?php
$groups = [
 'نمای کلی'=>[['/admin','داشبورد','dashboard',null]],
 'فروش و مشتریان'=>[['/admin/orders','سفارش‌ها','orders','review'],['/admin/users','مشتریان','users',null],['/admin/reviews','دیدگاه‌ها','reviews','reviews']],
 'کاتالوگ و فروشگاه'=>[['/admin/products','محصولات و انبار','products','low_stock'],['/admin/categories','دسته‌بندی‌ها','categories',null],['/admin/coupons','کدهای تخفیف','coupons',null],['/admin/deals','تخفیف ویژه','deals',null],['/admin/homepage','صفحه اصلی','homepage',null]],
 'پیکربندی'=>[['/admin/settings','تنظیمات پرداخت و ارسال','settings',null]],
];
$icons = [
 'dashboard'=>'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z',
 'orders'=>'M5 8h14l1 12H4L5 8zM9 8V6a3 3 0 0 1 6 0v2',
 'users'=>'M16 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2M10.5 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM17 5a3 3 0 0 1 0 6M18 15a4 4 0 0 1 2 3.5V21',
 'reviews'=>'M4 5h16v11H9l-5 4V5zM8 9h8M8 12h5',
 'products'=>'M12 3 3.5 7.5v9L12 21l8.5-4.5v-9L12 3zM3.5 7.5 12 12l8.5-4.5M12 12v9',
 'categories'=>'M3 6h7l2 2h9v11H3zM3 8h18',
 'coupons'=>'M3 12V4h8l10 10-7 7L3 12zM7.5 7.5h.01',
 'deals'=>'M3 12V4h8l10 10-7 7L3 12zM7.5 7.5h.01',
 'homepage'=>'M3 4h18v16H3zM3 8h18M8 8v12M11 11h7M11 15h7',
 'settings'=>'M4 7h10M18 7h2M4 17h2M10 17h10M14 5v4M6 15v4',
];
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/admin', PHP_URL_PATH) ?: '/admin';
?>
<nav class="sidebar-nav"><?php foreach ($groups as $group=>$links): ?><div class="sidebar-group"><div class="sidebar-heading"><?= e($group) ?></div><?php foreach ($links as [$path,$label,$key,$badge]): $active = $path === '/admin' ? $currentPath === $path : ($currentPath === $path || str_starts_with($currentPath, $path . '/')); ?><a class="sidebar-link<?= $active ? ' is-active' : '' ?>" href="<?= e(url($path)) ?>"<?= $active ? ' aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true"><path d="<?= e($icons[$key]) ?>"/></svg><span><?= e($label) ?></span><?php if ($badge && !empty($navBadges[$badge])): ?><b class="sidebar-count"><?= e(fa_num($navBadges[$badge])) ?></b><?php endif; ?></a><?php endforeach; ?></div><?php endforeach; ?></nav>
<div class="sidebar-footer"><a href="<?= e(url('/')) ?>" target="_blank" rel="noopener">مشاهده فروشگاه ↗</a><small>نشست امن و مستقل</small></div></aside>
<main class="admin-wrap"><?php require $file; ?></main></div><?php endif; ?>
</body></html>
