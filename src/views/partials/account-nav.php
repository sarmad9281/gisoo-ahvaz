<?php
$currentAccountSection = (string) ($currentAccountSection ?? 'home');
$accountLinks = [
    'home' => ['/account', 'داشبورد حساب'],
    'orders' => ['/account/orders', 'پیگیری سفارش'],
    'addresses' => ['/account/addresses', 'نشانی‌های من'],
    'profile' => ['/account/profile', 'پروفایل'],
];
?>
<nav class="account-nav" aria-label="بخش‌های حساب کاربری">
    <?php foreach ($accountLinks as $key => [$path, $label]): ?>
        <a class="account-nav__link <?= $currentAccountSection === $key ? 'is-active' : '' ?>" href="<?= e(url($path)) ?>" <?= $currentAccountSection === $key ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
