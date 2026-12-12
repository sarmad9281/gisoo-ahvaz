<?php
/** صفحه ۴۰۴ — گیسو بیوتی */
?>
<div class="placeholder-page">
    <div class="container">
        <div class="placeholder-card reveal">
            <span class="placeholder-card__icon">
                <img src="<?= e(asset('icons/3d/perfume.svg')) ?>" alt="" aria-hidden="true">
            </span>
            <span class="not-found-code" dir="ltr">404</span>
            <h1 class="placeholder-card__title">این صفحه پیدا نشد!</h1>
            <p class="placeholder-card__desc">آدرسی که وارد کردید وجود ندارد یا جابه‌جا شده است. می‌توانید از جستجو استفاده کنید یا به خانه برگردید.</p>
            <div class="placeholder-card__actions">
                <a class="btn btn--primary" href="<?= e(url('/')) ?>">بازگشت به خانه</a>
                <a class="btn btn--outline" href="<?= e(url('/#categories')) ?>">مشاهده دسته‌ها</a>
            </div>
        </div>
    </div>
</div>
