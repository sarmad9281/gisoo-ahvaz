<header class="admin-head"><div><div class="admin-brand">گیسو · مدیریت فروشگاه</div><h1>مدیریت مشتریان</h1></div><a class="admin-button admin-button--quiet" href="<?= e(url('/admin')) ?>">داشبورد</a></header>
<?php if (is_string($notice) && $notice !== ''): ?><p class="admin-notice"><?= e($notice) ?></p><?php endif; ?>
<section class="admin-card"><form class="admin-search-row" method="get" action="<?= e(url('/admin/users')) ?>"><label class="admin-label">جست‌وجوی نام یا موبایل</label><input class="admin-input" name="q" value="<?= e($result['q']) ?>"><div class="admin-actions"><button class="admin-button">جست‌وجو</button></div></form></section>
<?php if ($result['items'] === []): ?><section class="admin-card"><p>مشتری‌ای پیدا نشد.</p></section><?php endif; ?>
<?php foreach ($result['items'] as $user): ?><section class="admin-card" style="overflow-wrap:anywhere">
    <h2><?= e(trim((string)($user['name'] ?? '')) !== '' ? $user['name'] : 'بدون نام') ?></h2>
    <p>موبایل: <span dir="ltr"><?= e($user['mobile']) ?></span> · تعداد سفارش: <?= e(fa_num((int)$user['order_count'])) ?></p>
    <p>عضویت: <?= e(fa_datetime($user['created_at'])) ?> · وضعیت: <span class="admin-badge admin-badge--<?= (int)$user['is_active'] === 1 ? 'success' : 'neutral' ?>"><?= (int)$user['is_active'] === 1 ? 'فعال' : 'غیرفعال' ?></span></p>
    <div class="admin-actions"><a class="admin-button admin-button--quiet" href="<?= e(url('/admin/orders?q=' . rawurlencode($user['mobile']))) ?>">مشاهده سفارش‌ها</a>
    <form method="post" action="<?= e(url('/admin/users/' . (int)$user['id'] . '/toggle')) ?>" <?= (int)$user['is_active'] === 1 ? 'onsubmit="return confirm(&quot;کاربر غیرفعال شود؟&quot;)"' : '' ?>><?= admin_csrf_field() ?><button class="admin-button <?= (int)$user['is_active'] === 1 ? 'admin-button--danger' : '' ?>"><?= (int)$user['is_active'] === 1 ? 'غیرفعال‌کردن' : 'فعال‌کردن' ?></button></form></div>
</section><?php endforeach; ?>
<?php if ($result['pages'] > 1): ?><nav class="admin-nav"><span>صفحه <?= e(fa_num($result['page'])) ?> از <?= e(fa_num($result['pages'])) ?></span>
<?php if ($result['page'] > 1): ?><a href="<?= e(url('/admin/users?q=' . rawurlencode($result['q']) . '&page=' . ($result['page']-1))) ?>">قبلی</a><?php endif; ?>
<?php if ($result['page'] < $result['pages']): ?><a href="<?= e(url('/admin/users?q=' . rawurlencode($result['q']) . '&page=' . ($result['page']+1))) ?>">بعدی</a><?php endif; ?></nav><?php endif; ?>
