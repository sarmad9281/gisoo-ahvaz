<?php
$oldMobile = is_string($oldMobile ?? null) ? $oldMobile : '';
?>
<section class="auth-page auth-page--forgot container">
    <div class="auth-card">
        <div class="auth-card__glow" aria-hidden="true"></div>
        <header class="auth-heading">
            <span class="auth-heading__icon" aria-hidden="true"><img src="<?= e(asset('icons/3d/shield.svg')) ?>" alt=""></span>
            <span class="eyebrow">بازیابی امن حساب</span>
            <h1>ساخت رمز تازه</h1>
            <p>شماره موبایل و کد بازیابی‌ای را که هنگام ثبت‌نام انتخاب کردی وارد کن.</p>
        </header>
        <p class="auth-note auth-note--panel">بازیابی داخل سایت انجام می‌شود؛ پیامک، ایمیل یا پیام‌رسانی ارسال نخواهد شد.</p>
        <?php if (!empty($resetError)): ?>
            <div class="auth-alert" role="alert"><?= e($resetError) ?></div>
        <?php endif; ?>
        <form action="<?= e(url('/auth/forgot')) ?>" method="post" class="auth-form">
            <?= csrf_field() ?>
            <label class="auth-field">
                <span>شماره موبایل</span>
                <input type="tel" name="mobile" value="<?= e($oldMobile) ?>" inputmode="numeric" autocomplete="tel" dir="ltr" pattern="[0-9۰-۹٠-٩+\(\)\s\-]{10,20}" maxlength="20" placeholder="۰۹۱۲۳۴۵۶۷۸۹" required>
            </label>
            <label class="auth-field">
                <span>کد بازیابی</span>
                <input type="password" name="recovery_pin" inputmode="numeric" pattern="[0-9۰-۹٠-٩]*" minlength="4" maxlength="6" autocomplete="off" dir="ltr" required>
            </label>
            <label class="auth-field">
                <span>رمز عبور جدید <small>(حداقل ۴ نویسه)</small></span>
                <input type="password" name="new_password" minlength="4" maxlength="72" autocomplete="new-password" required>
            </label>
            <label class="auth-field">
                <span>تکرار رمز جدید</span>
                <input type="password" name="new_password_confirmation" minlength="4" maxlength="72" autocomplete="new-password" required>
            </label>
            <button class="auth-button" type="submit">تغییر رمز عبور</button>
            <a class="auth-forgot-link" href="<?= e(url('/auth')) ?>">بازگشت به ورود</a>
        </form>
    </div>
</section>
