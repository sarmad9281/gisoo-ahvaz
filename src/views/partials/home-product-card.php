<?php
/** Homepage product card. Input: $product, $isAuthenticated, optional $isDeal. */
$stock = (int) ($product['stock'] ?? 0);
$isDeal = !empty($isDeal);
$basePrice = final_price($product);
$dealPercent = $isDeal ? max(0, min(90, (int) ($product['deal_discount_percent'] ?? 0))) : 0;
$salePrice = $isDeal && $dealPercent > 0
    ? (int) round($basePrice * (100 - $dealPercent) / 100)
    : $basePrice;
$image = (string) ($product['image'] ?? 'icons/3d/perfume.svg');
$wishlistUserId = (int) ($_SESSION['user_id'] ?? 0);
$wishlistAuthenticated = $wishlistUserId > 0;
$wishlistSaved = $wishlistAuthenticated && Wishlist::contains($wishlistUserId, (int) $product['id']);
$wishlistReturnTo = (string) ($_SERVER['REQUEST_URI'] ?? '/');
?>
<article class="home-product-card <?= $isDeal ? 'home-product-card--deal' : '' ?>">
    <a class="home-product-card__image" href="<?= e(url('/product/' . $product['slug'])) ?>" aria-label="<?= e($product['name']) ?>">
        <img src="<?= e(asset($image)) ?>" alt="<?= e($product['name']) ?>" loading="lazy">
        <?php if ($isDeal && $dealPercent > 0): ?>
            <span class="home-product-card__discount">٪<?= fa_num($dealPercent) ?> تخفیف</span>
        <?php endif; ?>
    </a>
    <?php
    $wishlistProductId = (int) $product['id'];
    $wishlistProductName = (string) $product['name'];
    require __DIR__ . '/wishlist-button.php';
    ?>
    <div class="home-product-card__body">
        <span class="home-product-card__brand"><?= e($product['brand'] ?? '') ?></span>
        <a class="home-product-card__name" href="<?= e(url('/product/' . $product['slug'])) ?>"><?= e($product['name']) ?></a>
        <div class="home-product-card__prices">
            <?php if ($salePrice < $basePrice): ?>
                <del><?= toman($basePrice) ?></del>
            <?php endif; ?>
            <strong><?= toman($salePrice) ?></strong>
        </div>
        <?php if ($isDeal && !empty($product['deal_ends_at_ts'])): ?>
            <div class="deal-countdown" data-countdown data-ends="<?= (int) $product['deal_ends_at_ts'] ?>" aria-label="زمان باقی‌مانده تخفیف">
                <span class="deal-countdown__label">پایان تخفیف تا</span>
                <span class="deal-countdown__time" data-countdown-output>--:--:--</span>
            </div>
        <?php endif; ?>
        <?php if ($stock > 0): ?>
            <?php if ($isAuthenticated): ?>
                <form method="post" action="<?= e(url('/cart/add')) ?>" class="home-product-card__action">
                    <?= csrf_field() ?>
                    <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                    <button class="home-add-button" type="submit">افزودن به سبد</button>
                </form>
            <?php else: ?>
                <button class="home-add-button" type="button" data-login-required data-product-name="<?= e($product['name']) ?>">افزودن به سبد</button>
            <?php endif; ?>
        <?php else: ?>
            <button class="home-add-button" type="button" disabled>ناموجود</button>
        <?php endif; ?>
    </div>
</article>
