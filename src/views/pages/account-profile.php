<?php
/** @var array<string,mixed> $accountUser */
$currentAccountSection = 'profile';
?>
<section class="account-page container">
    <header class="account-heading"><span class="eyebrow">اطلاعات شخصی</span><h1>پروفایل من</h1><p>نام نمایشی خود را به‌روزرسانی کن؛ شماره حساب برای امنیت قابل تغییر نیست.</p></header>
    <?php require __DIR__ . '/../partials/account-nav.php'; ?>
    <section class="account-card account-form-card">
        <form class="account-form" action="<?= e(url('/account/profile')) ?>" method="post">
            <?= csrf_field() ?>
            <?php if (is_string($profileError ?? null)): ?><p class="account-error" role="alert"><?= e($profileError) ?></p><?php endif; ?>
            <label class="account-field" for="profile-name"><span>نام نمایشی</span><input id="profile-name" name="name" type="text" minlength="2" maxlength="160" autocomplete="name" value="<?= e($profileName ?? '') ?>" required aria-describedby="profile-name-help"><small id="profile-name-help">نام باید بین ۲ تا ۱۶۰ نویسه باشد.</small></label>
            <label class="account-field" for="profile-mobile"><span>شماره موبایل حساب</span><input id="profile-mobile" type="tel" value="<?= e($accountUser['mobile'] ?? '') ?>" dir="ltr" readonly aria-describedby="profile-mobile-help"><small id="profile-mobile-help">شماره موبایل حساب در این بخش فقط خواندنی است.</small></label>
            <button class="account-button" type="submit">ذخیره تغییرات</button>
        </form>
    </section>
</section>
