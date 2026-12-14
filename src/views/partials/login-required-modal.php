<?php
$authReturnPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$authReturnPath = is_string($authReturnPath) && str_starts_with($authReturnPath, '/') && !str_starts_with($authReturnPath, '//')
    && preg_match('/[\x00-\x1F\x7F]/', $authReturnPath) !== 1 && !str_contains($authReturnPath, '\\')
    ? $authReturnPath
    : '/';
if ($authReturnPath === '/auth' || str_starts_with($authReturnPath, '/auth/')) {
    $authReturnPath = '/';
}
?>
<?php if (empty($_SESSION['user_id'])): ?>
    <div class="modal-backdrop" id="loginRequiredModal" hidden>
        <section class="login-modal" role="dialog" aria-modal="true" aria-labelledby="loginModalTitle" tabindex="-1">
            <button class="login-modal__close" type="button" data-close-login aria-label="بستن پیام">×</button>
            <span class="login-modal__sparkle" aria-hidden="true"><img src="<?= e(asset('icons/3d/sparkle.svg')) ?>" alt=""></span>
            <span class="eyebrow">یک قدم تا خرید</span>
            <h2 id="loginModalTitle" data-login-modal-title>برای افزودن به سبد وارد شو</h2>
            <p><span data-login-product-name>محصول انتخابی</span> <span data-login-modal-message>منتظرته؛ با ورود یا ثبت‌نام خریدت رو ادامه بده.</span></p>
            <a class="home-cta" href="<?= e(url('/auth?return_to=' . rawurlencode($authReturnPath))) ?>">ورود / ثبت‌نام</a>
            <button class="login-modal__continue" type="button" data-close-login>ادامه‌ی گشت‌وگذار</button>
        </section>
    </div>
<?php endif; ?>
