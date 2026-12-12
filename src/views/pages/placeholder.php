<?php
/**
 * صفحه placeholder برای مسیرهایی که در فازهای بعد ساخته می‌شوند.
 * متغیرها: $pageTitle, $description, $phase
 */
?>
<div class="placeholder-page">
    <div class="container">
        <div class="placeholder-card reveal">
            <span class="placeholder-card__icon">
                <img src="<?= e(asset('icons/3d/sparkle.svg')) ?>" alt="" aria-hidden="true">
            </span>
            <span class="placeholder-card__phase"><?= e($phase ?? 'فاز بعد') ?></span>
            <h1 class="placeholder-card__title"><?= e($pageTitle ?? 'صفحه') ?></h1>
            <p class="placeholder-card__desc"><?= e($description ?? '') ?></p>
            <div class="placeholder-card__actions">
                <a class="btn btn--primary" href="<?= e(url('/')) ?>">بازگشت به خانه</a>
                <a class="btn btn--outline" href="<?= e(url('/contact')) ?>">تماس با پشتیبانی</a>
            </div>
        </div>
    </div>
</div>
