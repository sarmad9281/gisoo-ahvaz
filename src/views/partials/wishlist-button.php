<?php
/** Inputs: $wishlistProductId, $wishlistProductName, $wishlistAuthenticated, $wishlistSaved, $wishlistReturnTo. */
?>
<?php if (!empty($wishlistAuthenticated)): ?>
    <form class="wishlist-toggle-form" method="post" action="<?= e(url('/wishlist/toggle')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="product_id" value="<?= (int) $wishlistProductId ?>">
        <input type="hidden" name="return_to" value="<?= e($wishlistReturnTo ?? '/wishlist') ?>">
        <button class="wishlist-toggle <?= !empty($wishlistSaved) ? 'is-saved' : '' ?>" type="submit" aria-label="<?= !empty($wishlistSaved) ? 'حذف از علاقه‌مندی‌ها' : 'افزودن به علاقه‌مندی‌ها' ?>" aria-pressed="<?= !empty($wishlistSaved) ? 'true' : 'false' ?>" title="<?= !empty($wishlistSaved) ? 'حذف از علاقه‌مندی‌ها' : 'افزودن به علاقه‌مندی‌ها' ?>">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.8 8.8c0 5.2-8.8 10.2-8.8 10.2S3.2 14 3.2 8.8A4.6 4.6 0 0 1 12 6.3a4.6 4.6 0 0 1 8.8 2.5Z"/></svg>
        </button>
    </form>
<?php else: ?>
    <button class="wishlist-toggle" type="button" data-login-required data-login-title="برای ذخیره در علاقه‌مندی‌ها وارد شو" data-login-message="برای نگه‌داشتن این محصول در فهرست علاقه‌مندی‌ها، وارد حساب کاربری شو." data-product-name="<?= e($wishlistProductName) ?>" aria-label="افزودن به علاقه‌مندی‌ها" title="افزودن به علاقه‌مندی‌ها">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.8 8.8c0 5.2-8.8 10.2-8.8 10.2S3.2 14 3.2 8.8A4.6 4.6 0 0 1 12 6.3a4.6 4.6 0 0 1 8.8 2.5Z"/></svg>
    </button>
<?php endif; ?>
