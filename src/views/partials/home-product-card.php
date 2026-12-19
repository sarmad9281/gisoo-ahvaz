<?php
/** Homepage product card. Input: $product, $isAuthenticated, optional $isDeal. */
$stock = (int) ($product['stock'] ?? 0);
$variantSummary = class_exists(ProductVariant::class, false) ? ProductVariant::cardSummary((int)$product['id']) : ['has_variants' => false];
$isDeal = !empty($isDeal);
$origPrice = (int) ($product['price_toman'] ?? 0);
$salePrice = final_price($product);
$realDiscountPercent = $salePrice < $origPrice ? discount_percent($product) : 0;
$image = catalog_demo_image(isset($product['image']) ? (string)$product['image'] : null, $product);
$wishlistUserId = (int) ($_SESSION['user_id'] ?? 0);
$wishlistAuthenticated = $wishlistUserId > 0;
$wishlistSaved = $wishlistAuthenticated && Wishlist::contains($wishlistUserId, (int) $product['id']);
$wishlistReturnTo = (string) ($_SERVER['REQUEST_URI'] ?? '/');
?>
<article class="home-product-card <?= $isDeal ? 'home-product-card--deal' : '' ?>">
    <a class="home-product-card__image<?= str_ends_with(strtolower($image), '.svg') ? ' home-product-card__image--svg' : '' ?>" href="<?= e(url('/product/' . $product['slug'])) ?>" aria-label="<?= e($product['name']) ?>">
        <img src="<?= e(asset($image)) ?>" alt="<?= e($product['name']) ?>" loading="lazy">
        <?php if ($realDiscountPercent > 0): ?>
            <span class="home-product-card__discount"><?= e(fa_num($realDiscountPercent)) ?>٪ تخفیف</span>
        <?php endif; ?>
        <?php if ($stock === 0): ?><span class="home-product-card__out">ناموجود</span><?php endif; ?>
    </a>
    <?php
    $wishlistProductId = (int) $product['id'];
    $wishlistProductName = (string) $product['name'];
    require __DIR__ . '/wishlist-button.php';
    ?>
    <div class="home-product-card__body">
        <span class="home-product-card__brand"><?= e($product['brand'] ?? '') ?></span>
        <a class="home-product-card__name" href="<?= e(url('/product/' . $product['slug'])) ?>"><?= e($product['name']) ?></a>
        <?php require __DIR__ . '/review-mini.php'; ?>
        <?php if (!empty($variantSummary['has_variants']) && !empty($variantSummary['swatches'])): ?>
            <div class="variant-swatches-mini" aria-label="رنگ‌های موجود"><?php foreach ($variantSummary['swatches'] as $swatch): ?><?php if (preg_match('/^#[0-9A-Fa-f]{6}$/D', (string)$swatch['hex'])): ?><span title="<?= e($swatch['label']) ?>" aria-label="<?= e($swatch['label']) ?>" style="display:inline-block;width:12px;height:12px;border-radius:50%;border:1px solid rgba(31,24,38,.18);background:<?= e($swatch['hex']) ?>"></span><?php endif; ?><?php endforeach; ?><?php if (($variantSummary['swatch_total'] ?? 0) > 4): ?><small>+<?= e(fa_num($variantSummary['swatch_total'] - 4)) ?></small><?php endif; ?></div>
        <?php endif; ?>
        <div class="home-product-card__prices">
            <?php if ($realDiscountPercent > 0): ?>
                <del><?= e(toman($origPrice)) ?></del>
            <?php endif; ?>
            <strong><?php if (!empty($variantSummary['has_variants']) && $variantSummary['min_price'] < $variantSummary['max_price']): ?>از <?php endif; ?><?= e(toman($salePrice)) ?></strong>
            <?php if ($stock > 0 && $stock <= 5): ?><span class="product-card__lowstock">فقط <?= e(fa_num($stock)) ?> عدد</span><?php endif; ?>
        </div>
        <?php if ($isDeal && !empty($product['deal_ends_at_ts'])): ?>
            <div class="deal-countdown" data-countdown data-ends="<?= (int) $product['deal_ends_at_ts'] ?>" aria-label="زمان باقی‌مانده تخفیف">
                <span class="deal-countdown__label">پایان تخفیف تا</span>
                <span class="deal-countdown__time" data-countdown-output>--:--:--</span>
            </div>
        <?php endif; ?>
        <?php
        $cardDefaultVariantId = (int) ($variantSummary['default_variant_id'] ?? 0);
        $cardHasVariants = !empty($variantSummary['has_variants']);
        ?>
        <?php if ($stock > 0 && $cardHasVariants && $cardDefaultVariantId < 1): ?>
            <a class="home-add-button" href="<?= e(url('/product/' . $product['slug'])) ?>">انتخاب گزینه</a>
        <?php elseif ($stock > 0): ?>
            <?php
            $cardProductId = (int) $product['id'];
            $cardMaxQty = min(99, $cardDefaultVariantId > 0 ? (int) ($variantSummary['default_stock'] ?? $stock) : $stock);
            $cardInCart = $cardDefaultVariantId > 0
                ? Cart::quantityForProductVariant($cardProductId, $cardDefaultVariantId)
                : Cart::quantityForProduct($cardProductId);
            $cardReturnTo = (string) ($_SERVER['REQUEST_URI'] ?? '/');
            ?>
            <div class="cart-action cart-action--home" data-cart-control data-product-id="<?= $cardProductId ?>" data-variant-id="<?= $cardDefaultVariantId ?>" data-stock="<?= $cardMaxQty ?>" data-current-qty="<?= $cardInCart ?>">
                <form method="post" action="<?= e(url('/cart/add')) ?>" class="home-product-card__action" data-ajax-cart data-cart-add-form<?= $cardInCart > 0 ? ' hidden' : '' ?>>
                    <?= csrf_field() ?>
                    <input type="hidden" name="product_id" value="<?= $cardProductId ?>">
                    <?php if ($cardDefaultVariantId > 0): ?><input type="hidden" name="variant_id" value="<?= $cardDefaultVariantId ?>"><?php endif; ?>
                    <input type="hidden" name="return_to" value="<?= e($cardReturnTo) ?>">
                    <button class="home-add-button" type="submit">افزودن به سبد</button>
                </form>
                <?php
                $stepperProductId = $cardProductId;
                $stepperQty = $cardInCart;
                $stepperMax = $cardMaxQty;
                $stepperReturnTo = $cardReturnTo;
                $stepperVariantId = $cardDefaultVariantId > 0 ? $cardDefaultVariantId : null;
                $stepperVariant = 'home';
                $stepperManagedByWrapper = false;
                require __DIR__ . '/cart-stepper.php';
                ?>
            </div>
        <?php else: ?>
            <button class="home-add-button" type="button" disabled>ناموجود</button>
        <?php endif; ?>
    </div>
</article>
