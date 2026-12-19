<?php
/**
 * کارت محصول — گیسو بیوتی
 * متغیر ورودی: $product (آرایه محصول)
 */
$discount = discount_percent($product);
$price = final_price($product);
$stock = (int) ($product['stock'] ?? 0);
$variantSummary = class_exists(ProductVariant::class, false) ? ProductVariant::cardSummary((int)$product['id']) : ['has_variants' => false];
$isNew = isset($product['created_at']) && strtotime((string) $product['created_at']) > time() - 30 * 86400;
$image = catalog_demo_image(isset($product['image']) ? (string)$product['image'] : null, $product);
$wishlistUserId = (int) ($_SESSION['user_id'] ?? 0);
$wishlistAuthenticated = $wishlistUserId > 0;
$wishlistSaved = $wishlistAuthenticated && Wishlist::contains($wishlistUserId, (int) $product['id']);
$wishlistReturnTo = (string) ($_SERVER['REQUEST_URI'] ?? '/wishlist');
?>
<article class="product-card reveal">
    <a class="product-card__media<?= str_ends_with(strtolower($image), '.svg') ? ' product-card__media--svg' : '' ?>" href="<?= e(url('/product/' . $product['slug'])) ?>" aria-label="<?= e($product['name']) ?>">
        <img src="<?= e(asset($image)) ?>" alt="<?= e($product['name']) ?>" loading="lazy">
        <span class="product-card__badges">
            <?php if ($discount > 0): ?>
                <span class="badge badge--discount"><?= fa_num($discount) ?>٪ تخفیف</span>
            <?php endif; ?>
            <?php if ((int) ($product['is_featured'] ?? 0) === 1): ?>
                <span class="badge badge--hot">پرفروش</span>
            <?php elseif ($isNew): ?>
                <span class="badge badge--new">جدید</span>
            <?php endif; ?>
        </span>
        <?php if ($stock === 0): ?>
            <span class="product-card__out">ناموجود</span>
        <?php endif; ?>
    </a>

    <?php
    $wishlistProductId = (int) $product['id'];
    $wishlistProductName = (string) $product['name'];
    require __DIR__ . '/wishlist-button.php';
    ?>

    <div class="product-card__body">
        <span class="product-card__brand"><?= e($product['brand'] ?? '') ?></span>
        <h3 class="product-card__name">
            <a href="<?= e(url('/product/' . $product['slug'])) ?>"><?= e($product['name']) ?></a>
        </h3>

        <?php require __DIR__ . '/review-mini.php'; ?>
        <?php if (!empty($variantSummary['has_variants']) && !empty($variantSummary['swatches'])): ?>
            <div class="variant-swatches-mini" aria-label="رنگ‌های موجود"><?php foreach ($variantSummary['swatches'] as $swatch): ?><?php if (preg_match('/^#[0-9A-Fa-f]{6}$/D', (string)$swatch['hex'])): ?><span title="<?= e($swatch['label']) ?>" aria-label="<?= e($swatch['label']) ?>" style="display:inline-block;width:12px;height:12px;border-radius:50%;border:1px solid rgba(31,24,38,.18);background:<?= e($swatch['hex']) ?>"></span><?php endif; ?><?php endforeach; ?><?php if (($variantSummary['swatch_total'] ?? 0) > 4): ?><small>+<?= e(fa_num($variantSummary['swatch_total'] - 4)) ?></small><?php endif; ?></div>
        <?php endif; ?>
        <div class="product-card__price">
            <?php if ($discount > 0): ?>
                <del class="price-old"><?= toman((int) $product['price_toman']) ?></del>
            <?php endif; ?>
            <span class="price-now"><?php if (!empty($variantSummary['has_variants']) && $variantSummary['min_price'] < $variantSummary['max_price']): ?>از <?php endif; ?><?= toman($price) ?></span>
            <?php if ($stock > 0 && $stock <= 5): ?><span class="product-card__lowstock">فقط <?= e(fa_num($stock)) ?> عدد</span><?php endif; ?>
        </div>

        <?php
        $cardDefaultVariantId = (int) ($variantSummary['default_variant_id'] ?? 0);
        $cardHasVariants = !empty($variantSummary['has_variants']);
        ?>
        <?php if ($stock > 0 && $cardHasVariants && $cardDefaultVariantId < 1): ?>
            <a class="btn btn--outline btn--block" href="<?= e(url('/product/' . $product['slug'])) ?>">انتخاب گزینه</a>
        <?php elseif ($stock > 0): ?>
            <?php
            $cardProductId = (int) $product['id'];
            $cardMaxQty = min(99, $cardDefaultVariantId > 0 ? (int) ($variantSummary['default_stock'] ?? $stock) : $stock);
            $cardInCart = $cardDefaultVariantId > 0
                ? Cart::quantityForProductVariant($cardProductId, $cardDefaultVariantId)
                : Cart::quantityForProduct($cardProductId);
            $cardReturnTo = (string) ($_SERVER['REQUEST_URI'] ?? '/');
            ?>
            <div class="cart-action cart-action--card" data-cart-control data-product-id="<?= $cardProductId ?>" data-variant-id="<?= $cardDefaultVariantId ?>" data-stock="<?= $cardMaxQty ?>" data-current-qty="<?= $cardInCart ?>">
                <form class="add-to-cart" method="post" action="<?= e(url('/cart/add')) ?>" data-ajax-cart data-cart-add-form<?= $cardInCart > 0 ? ' hidden' : '' ?>>
                    <?= csrf_field() ?>
                    <input type="hidden" name="product_id" value="<?= $cardProductId ?>">
                    <?php if ($cardDefaultVariantId > 0): ?><input type="hidden" name="variant_id" value="<?= $cardDefaultVariantId ?>"><?php endif; ?>
                    <input type="hidden" name="return_to" value="<?= e($cardReturnTo) ?>">
                    <button type="submit" class="btn btn--primary btn--block">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                        افزودن به سبد
                    </button>
                </form>
                <?php
                $stepperProductId = $cardProductId;
                $stepperQty = $cardInCart;
                $stepperMax = $cardMaxQty;
                $stepperReturnTo = $cardReturnTo;
                $stepperVariantId = $cardDefaultVariantId > 0 ? $cardDefaultVariantId : null;
                $stepperVariant = 'card';
                $stepperManagedByWrapper = false;
                require __DIR__ . '/cart-stepper.php';
                ?>
            </div>
        <?php else: ?>
            <button type="button" class="btn btn--ghost btn--block" disabled>ناموجود</button>
        <?php endif; ?>
    </div>
</article>
