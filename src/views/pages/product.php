<?php
/**
 * صفحه محصول — گیسو بیوتی
 * متغیرها: $product, $images, $related
 */
$discount = discount_percent($product);
$price = final_price($product);
$stock = (int) ($product['stock'] ?? 0);
$variants = $variants ?? [];
$attributes = $attributes ?? [];
$variantCartQuantities = $variantCartQuantities ?? [];
$defaultVariant = null;
if ($variants !== []) {
    $defaultVariant = $variants[0];
    foreach ($variants as $candidate) { if ((int)$candidate['stock'] > 0) { $defaultVariant = $candidate; break; } }
    $stock = (int)$defaultVariant['stock'];
    $price = final_price($defaultVariant);
    $discount = discount_percent($defaultVariant);
}

$isNew = isset($product['created_at']) && strtotime((string) $product['created_at']) > time() - 30 * 86400;
// Resolve every gallery image consistently so thumbnails and the main view agree.
foreach ($images as &$image) $image['path'] = catalog_demo_image(isset($image['path']) ? (string)$image['path'] : null, $product);
unset($image);
$mainImage = $images[0] ?? ['path' => catalog_demo_image(null, $product), 'alt' => (string) $product['name']];
$wishlistUserId = (int) ($_SESSION['user_id'] ?? 0);
$wishlistAuthenticated = $wishlistUserId > 0;
$wishlistSaved = $wishlistAuthenticated && Wishlist::contains($wishlistUserId, (int) $product['id']);
$wishlistReturnTo = (string) ($_SERVER['REQUEST_URI'] ?? url('/product/' . $product['slug']));
$wishlistProductId = (int) $product['id'];
$wishlistProductName = (string) $product['name'];
?>
<div class="product-page">
    <div class="container">
        <nav class="breadcrumb" aria-label="مسیر صفحه">
            <a href="<?= e(url('/')) ?>">خانه</a>
            <span aria-hidden="true">‹</span>
            <a href="<?= e(url('/category/' . ($product['category_slug'] ?? ''))) ?>"><?= e($product['category_name'] ?? 'دسته‌بندی') ?></a>
            <span aria-hidden="true">‹</span>
            <span aria-current="page"><?= e($product['name']) ?></span>
        </nav>

        <div class="product-detail">
            <!-- گالری -->
            <div class="product-gallery reveal">
                <div class="product-gallery__main<?= str_ends_with(strtolower((string) $mainImage['path']), '.svg') ? ' product-gallery__main--svg' : '' ?>">
                    <img src="<?= e(asset((string) $mainImage['path'])) ?>" alt="<?= e($mainImage['alt'] ?? $product['name']) ?>">
                    <?php require __DIR__ . '/../partials/wishlist-button.php'; ?>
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
                </div>
                <?php if (count($images) > 1): ?>
                    <div class="product-gallery__thumbs">
                        <?php foreach ($images as $i => $img): ?>
                            <button type="button" class="product-gallery__thumb <?= $i === 0 ? 'is-active' : '' ?>" data-full="<?= e(asset((string) $img['path'])) ?>" aria-label="تصویر <?= fa_num($i + 1) ?>">
                                <img src="<?= e(asset((string) $img['path'])) ?>" alt="<?= e($img['alt'] ?? $product['name']) ?>" loading="lazy">
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- اطلاعات محصول -->
            <div class="product-info">
                <?php if (trim((string) ($product['brand'] ?? '')) !== ''): ?><span class="product-info__brand"><?= e($product['brand']) ?></span><?php endif; ?>
                <h1 class="product-info__title"><?= e($product['name']) ?></h1>

                <div class="product-info__meta">
                    <?php if ($reviewSummary['count'] > 0): ?><a class="product-info__rating" href="#reviews">★ <?= e(fa_num(number_format($reviewSummary['avg'],1,'.',''))) ?> (<?= e(fa_num($reviewSummary['count'])) ?> دیدگاه)</a><?php endif; ?>
                    <span class="sku">کد کالا: <b dir="ltr"<?= $defaultVariant !== null ? ' data-product-sku' : '' ?>><?= e($defaultVariant !== null ? ($defaultVariant['sku'] ?: '—') : ($product['sku'] ?? '—')) ?></b></span>
                    <?php if ($stock > 0 || $defaultVariant !== null): ?>
                        <span class="stock <?= $stock > 0 ? 'stock--in' : 'stock--out' ?>"<?= $defaultVariant !== null ? ' data-product-stock' : '' ?>>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"<?= $stock <= 0 ? ' hidden' : '' ?>><polyline points="20 6 9 17 4 12"/></svg>
                            <span data-product-stock-text><?= $stock <= 0 ? 'ناموجود' : ($stock <= 3 ? 'فقط ' . e(fa_num($stock)) . ' عدد موجود' : 'موجود در انبار') ?></span>
                        </span>
                    <?php else: ?>
                        <span class="stock stock--out"><span data-product-stock-text>ناموجود</span></span>
                    <?php endif; ?>
                </div>

                <?php if (trim((string) ($product['short_description'] ?? '')) !== ''): ?><p class="product-info__short"><?= e($product['short_description']) ?></p><?php endif; ?>

                <?php if ($defaultVariant !== null): ?>
                <div class="variant-picker" data-variant-picker>
                    <p>انتخاب <span data-variant-selected-option><?= e($defaultVariant['option_name']) ?></span>: <strong data-variant-selected-label><?= e($defaultVariant['label']) ?></strong></p>
                    <?php foreach ($variants as $variant): ?>
                        <?php $variantFinalPrice = final_price($variant); $isSelected = (int)$variant['id'] === (int)$defaultVariant['id']; ?>
                        <button type="button" class="variant-chip<?= $isSelected ? ' is-active' : '' ?><?= (int)$variant['stock'] < 1 ? ' is-out' : '' ?>" aria-pressed="<?= $isSelected ? 'true' : 'false' ?>"
                            data-variant-id="<?= (int)$variant['id'] ?>" data-label="<?= e($variant['label']) ?>" data-option-name="<?= e($variant['option_name']) ?>" data-price="<?= $variantFinalPrice ?>" data-orig-price="<?= (int)$variant['price_toman'] ?>" data-discount="<?= discount_percent($variant) ?>" data-stock="<?= (int)$variant['stock'] ?>" data-sku="<?= e($variant['sku'] ?? '') ?>" data-cart-qty="<?= (int)($variantCartQuantities[(int)$variant['id']] ?? 0) ?>">
                            <?php if (preg_match('/^#[0-9A-Fa-f]{6}$/D', (string)($variant['color_hex'] ?? ''))): ?><span class="variant-chip__dot" aria-hidden="true" style="display:inline-block;width:16px;height:16px;border:1px solid rgba(31,24,38,.18);border-radius:50%;background:<?= e($variant['color_hex']) ?>"></span><?php endif; ?>
                            <?= e($variant['label']) ?><?= (int)$variant['stock'] < 1 ? ' (ناموجود)' : '' ?>
                        </button>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <div class="product-info__price">
                    <?php if ($defaultVariant !== null): ?>
                        <del class="price-old" data-product-price-old<?= $discount > 0 ? '' : ' hidden' ?>><?= toman((int)$defaultVariant['price_toman']) ?></del>
                        <span class="badge badge--discount" data-product-discount<?= $discount > 0 ? '' : ' hidden' ?>><?= fa_num($discount) ?>٪ تخفیف</span>
                    <?php elseif ($discount > 0): ?>
                        <del class="price-old"><?= toman((int) $product['price_toman']) ?></del>
                        <span class="badge badge--discount"><?= fa_num($discount) ?>٪ تخفیف</span>
                    <?php endif; ?>
                    <span class="price-now price-now--lg"<?= $defaultVariant !== null ? ' data-product-price-now' : '' ?>><?= toman($price) ?></span>
                </div>

                <?php if ($stock > 0 || $defaultVariant !== null): ?>
                    <?php
                    $detailProductId = (int) $product['id'];
                    $detailMaxQty = min(99, $stock);
                    $detailInCart = $defaultVariant !== null ? (int)($variantCartQuantities[(int)$defaultVariant['id']] ?? 0) : Cart::quantityForProduct($detailProductId);
                    $detailReturnTo = (string) ($_SERVER['REQUEST_URI'] ?? '/product/' . $product['slug']);
                    ?>
                    <div class="cart-action cart-action--lg" data-cart-control data-product-id="<?= $detailProductId ?>" data-stock="<?= $detailMaxQty ?>" data-current-qty="<?= $detailInCart ?>"<?= $defaultVariant !== null ? ' data-variant-id="' . (int)$defaultVariant['id'] . '"' : '' ?>>
                        <form class="add-to-cart add-to-cart--lg" method="post" action="<?= e(url('/cart/add')) ?>" data-ajax-cart data-cart-add-form<?= $detailInCart > 0 || $stock <= 0 ? ' hidden' : '' ?>>
                            <?= csrf_field() ?>
                            <input type="hidden" name="product_id" value="<?= $detailProductId ?>">
                            <?php if ($defaultVariant !== null): ?><input type="hidden" name="variant_id" value="<?= (int)$defaultVariant['id'] ?>"><?php endif; ?>
                            <input type="hidden" name="return_to" value="<?= e($detailReturnTo) ?>">
                            <div class="qty">
                                <button type="button" class="qty__btn" data-qty="-1" aria-label="کاهش تعداد">−</button>
                                <input type="number" name="quantity" value="1" min="1" max="<?= $detailMaxQty ?>" inputmode="numeric" aria-label="تعداد">
                                <button type="button" class="qty__btn" data-qty="1" aria-label="افزایش تعداد">+</button>
                            </div>
                            <button type="submit" class="btn btn--primary btn--lg btn--grow">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                                افزودن به سبد خرید
                            </button>
                        </form>
                        <div class="cart-stepper-bar" data-cart-stepper<?= $detailInCart <= 0 || $stock <= 0 ? ' hidden' : '' ?>>
                            <?php
                            $stepperProductId = $detailProductId;
                            $stepperQty = $detailInCart;
                            $stepperMax = $detailMaxQty;
                            $stepperReturnTo = $detailReturnTo;
                            $stepperVariantId = $defaultVariant !== null ? (int)$defaultVariant['id'] : null;
                            $stepperVariant = 'lg';
                            $stepperManagedByWrapper = true;
                            require __DIR__ . '/../partials/cart-stepper.php';
                            ?>
                            <a class="btn btn--outline btn--lg cart-stepper-bar__link" href="<?= e(url('/cart')) ?>">مشاهده سبد خرید</a>
                        </div>
                        <?php if ($defaultVariant !== null): ?><button type="button" class="btn btn--ghost btn--lg btn--block" data-variant-out disabled<?= $stock > 0 ? ' hidden' : '' ?>>این گزینه ناموجود است</button><?php endif; ?>
                    </div>
                <?php else: ?>
                    <button type="button" class="btn btn--ghost btn--lg btn--block" disabled>این محصول ناموجود است</button>
                <?php endif; ?>

                <ul class="product-info__perks">
                    <li>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                        ضمانت اصالت کالا
                    </li>
                    <li>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="15" height="13" rx="1"/><path d="M16 8h4l3 3v5h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                        ارسال سریع داخل اهواز
                    </li>
                    <li>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>
                        امکان مرجوعی
                    </li>
                </ul>
            </div>
        </div>

        <!-- توضیحات -->
        <?php if (trim((string) ($product['description'] ?? '')) !== ''): ?>
        <section class="product-desc reveal">
            <h2>توضیحات محصول</h2>
            <p><?= nl2br(e(trim((string) $product['description'])), false) ?></p>
        </section>
        <?php endif; ?>

        <?php if ($attributes !== []): ?>
        <section class="product-specs"><h2>مشخصات محصول</h2><dl class="product-specs__list">
            <?php foreach ($attributes as $attribute): ?><div><dt><?= e($attribute['name']) ?></dt><dd><?= e($attribute['value']) ?></dd></div><?php endforeach; ?>
        </dl></section>
        <?php endif; ?>

        <?php require __DIR__ . '/../partials/product-reviews.php'; ?>

        <!-- محصولات مرتبط -->
        <?php if ($related !== []): ?>
            <section class="section">
                <div class="section__head reveal">
                    <div>
                        <h2 class="section__title">محصولات مرتبط</h2>
                    </div>
                </div>
                <div class="product-grid">
                    <?php foreach ($related as $relatedProduct): ?>
                        <?php (static function (array $product): void {
                            require __DIR__ . '/../partials/product-card.php';
                        })($relatedProduct); ?>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </div>
</div>
