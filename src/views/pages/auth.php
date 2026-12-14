<?php
/** @var array<string, mixed>|null $accountUser */
$accountUser = isset($accountUser) && is_array($accountUser) ? $accountUser : null;
$authMode = ($authMode ?? 'login') === 'register' ? 'register' : 'login';
$returnTo = is_string($returnTo ?? null) ? $returnTo : '/';
?>
<section class="auth-page container">
    <div class="auth-card">
        <div class="auth-card__glow" aria-hidden="true"></div>
        <header class="auth-heading">
            <span class="auth-heading__icon" aria-hidden="true"><img src="<?= e(asset('icons/3d/lock.svg')) ?>" alt=""></span>
            <span class="eyebrow">حساب گیسو بیوتی</span>
            <?php if ($accountUser !== null): ?>
                <h1>سلام<?= trim((string) ($accountUser['name'] ?? '')) !== '' ? '، ' . e($accountUser['name']) : '' ?> ✨</h1>
                <p>خوشحالیم که همراه گیسو هستی.</p>
            <?php else: ?>
                <h1>ورود یا ساخت حساب</h1>
                <p>با شماره موبایل و رمز عبورت، راحت و امن خرید کن.</p>
            <?php endif; ?>
        </header>

        <?php if ($accountUser !== null): ?>
            <div class="auth-account">
                <div class="auth-account__detail">
                    <span>شماره موبایل</span>
                    <strong dir="ltr"><?= e($accountUser['mobile'] ?? '') ?></strong>
                </div>
                <p class="auth-note">مدیریت نشانی‌ها و پیگیری سفارش‌ها از داشبورد حساب در دسترس است.</p>
                <a class="auth-secondary-link" href="<?= e(url('/account')) ?>">رفتن به داشبورد حساب</a>
                <a class="auth-secondary-link" href="<?= e(url('/wishlist')) ?>">رفتن به علاقه‌مندی‌ها</a>
                <form action="<?= e(url('/auth/logout')) ?>" method="post" class="auth-form">
                    <?= csrf_field() ?>
                    <button class="auth-button auth-button--secondary" type="submit">خروج از حساب</button>
                </form>
            </div>
        <?php else: ?>
            <?php if (!empty($authError)): ?>
                <div class="auth-alert" role="alert"><?= e($authError) ?></div>
            <?php endif; ?>

            <fieldset class="auth-mode-toggle">
                <legend class="visually-hidden">انتخاب ورود یا ثبت‌نام</legend>
                <input class="auth-mode-toggle__input" type="radio" name="auth-mode" id="auth-mode-login" <?= $authMode === 'login' ? 'checked' : '' ?>>
                <label for="auth-mode-login">ورود</label>
                <input class="auth-mode-toggle__input" type="radio" name="auth-mode" id="auth-mode-register" <?= $authMode === 'register' ? 'checked' : '' ?>>
                <label for="auth-mode-register">ثبت‌نام</label>

                <section class="auth-panel auth-panel--login" aria-label="ورود به حساب">
                    <form action="<?= e(url('/auth/login')) ?>" method="post" class="auth-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                        <label class="auth-field">
                            <span>شماره موبایل</span>
                            <input type="tel" name="mobile" value="<?= e($oldMobile ?? '') ?>" inputmode="numeric" autocomplete="tel" dir="ltr" pattern="[0-9۰-۹٠-٩+\(\)\s\-]{10,20}" maxlength="20" placeholder="۰۹۱۲۳۴۵۶۷۸۹" required>
                        </label>
                        <label class="auth-field">
                            <span>رمز عبور</span>
                            <input type="password" name="password" minlength="4" maxlength="72" autocomplete="current-password" required>
                        </label>
                        <button class="auth-button" type="submit">ورود به حساب</button>
                        <a class="auth-forgot-link" href="<?= e(url('/auth/forgot')) ?>">رمز عبور را فراموش کرده‌ام</a>
                    </form>
                </section>

                <section class="auth-panel auth-panel--register" aria-label="ساخت حساب کاربری">
                    <form action="<?= e(url('/auth/register')) ?>" method="post" class="auth-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
                        <label class="auth-field">
                            <span>نام <small>(اختیاری)</small></span>
                            <input type="text" name="name" value="<?= e($oldName ?? '') ?>" autocomplete="name" maxlength="160" placeholder="نام شما">
                        </label>
                        <label class="auth-field">
                            <span>شماره موبایل</span>
                            <input type="tel" name="mobile" value="<?= e($oldMobile ?? '') ?>" inputmode="numeric" autocomplete="tel" dir="ltr" pattern="[0-9۰-۹٠-٩+\(\)\s\-]{10,20}" maxlength="20" placeholder="۰۹۱۲۳۴۵۶۷۸۹" required>
                        </label>
                        <label class="auth-field">
                            <span>رمز عبور <small>(حداقل ۴ نویسه)</small></span>
                            <input type="password" name="password" minlength="4" maxlength="72" autocomplete="new-password" required>
                        </label>
                        <label class="auth-field">
                            <span>تکرار رمز عبور</span>
                            <input type="password" name="password_confirmation" minlength="4" maxlength="72" autocomplete="new-password" required>
                        </label>
                        <label class="auth-field">
                            <span>کد بازیابی <small>(۴ تا ۶ رقم)</small></span>
                            <input type="password" name="recovery_pin" inputmode="numeric" pattern="[0-9۰-۹٠-٩]*" minlength="4" maxlength="6" autocomplete="off" dir="ltr" required>
                        </label>
                        <p class="auth-note">این کد را برای بازیابی رمز در همین سایت نگه دار؛ کد پیامکی ارسال نمی‌شود.</p>
                        <button class="auth-button" type="submit">ساخت حساب کاربری</button>
                    </form>
                </section>
            </fieldset>
        <?php endif; ?>
    </div>
</section>
