<?php
/** @var array<int, array<string, mixed>> $cartItems */
/** @var int $cartCount */
/** @var int $cartSubtotal */
$cartItems = is_array($cartItems ?? null) ? $cartItems : [];
$cartCount = max(0, (int) ($cartCount ?? 0));
$cartSubtotal = max(0, (int) ($cartSubtotal ?? 0));
?>
<section class="cart-page">
    <div class="container">
        <nav class="breadcrumb" aria-label="مسیر صفحه"><a href="<?= e(url('/')) ?>">خانه</a><span aria-hidden="true">‹</span><span aria-current="page">سبد خرید</span></nav>
        <header class="cart-page__head">
            <div class="cart-page__heading">
                <span class="cart-page__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4h2l2.2 10.2a2 2 0 0 0 2 1.6h8.2a2 2 0 0 0 1.9-1.4L21 8H6"/><circle cx="10" cy="20" r="1"/><circle cx="18" cy="20" r="1"/></svg></span>
                <div><span class="cart-page__eyebrow visually-hidden">خرید شما</span><h1>سبد خرید</h1><p><?= fa_num($cartCount) ?> کالا در سبد شما</p></div>
            </div>
            <?php if ($cartItems !== []): ?>
                <form method="post" action="<?= e(url('/cart/clear')) ?>" onsubmit="return confirm('همه اقلام سبد، حتی کالاهای موقتاً غیرفعال، حذف شوند؟')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="return_to" value="/cart">
                    <button type="submit" class="cart-clear">خالی‌کردن سبد</button>
                </form>
            <?php endif; ?>
        </header>
        <?php if (is_string($cartNotice ?? null) && $cartNotice !== ''): ?><p class="cart-item__notice cart-item__notice--error" role="status"><?= e($cartNotice) ?></p><?php endif; ?>

        <?php if ($cartItems === []): ?>
            <div class="cart-empty glass-card">
                <img src="<?= e(asset('icons/3d/perfume.svg')) ?>" alt="" width="104" height="104">
                <h2>سبدت خالیه</h2>
                <p>هنوز چیزی به سبد خریدت اضافه نکردی. محصولات گیسو را ببین و انتخابت را پیدا کن.</p>
                <a class="btn btn--primary" href="<?= e(url('/products')) ?>">دیدن محصولات</a>
            </div>
        <?php else: ?>
            <div class="cart-layout">
                <div class="cart-items" aria-label="اقلام سبد خرید">
                    <?php foreach ($cartItems as $item): ?>
                        <?php
                        $productExists = !empty($item['catalog_product_id']);
                        $isCatalogVisible = $productExists && !empty($item['is_catalog_visible']);
                        $isAvailable = $isCatalogVisible && (int) ($item['stock'] ?? 0) > 0;
                        $quantity = max(1, (int) ($item['quantity'] ?? 1));
                        $stock = max(0, (int) ($item['stock'] ?? 0));
                        $currentPrice = max(0, (int) ($item['current_price'] ?? 0));
                        $image = (string) ($item['image'] ?? 'icons/3d/perfume.svg');
                        ?>
                        <article class="cart-item glass-card <?= !$isAvailable ? 'cart-item--unavailable' : '' ?>">
                            <?php if ($isCatalogVisible): ?>
                                <a class="cart-item__image<?= str_ends_with(strtolower($image), '.svg') ? ' cart-item__image--svg' : '' ?>" href="<?= e(url('/product/' . (string) $item['slug'])) ?>" aria-label="<?= e($item['name'] ?? 'محصول') ?>">
                                    <img src="<?= e(asset($image)) ?>" alt="" loading="lazy">
                                </a>
                            <?php else: ?>
                                <span class="cart-item__image cart-item__image--svg" aria-hidden="true"><img src="<?= e(asset('icons/3d/sparkle.svg')) ?>" alt=""></span>
                            <?php endif; ?>
                            <div class="cart-item__content">
                                <div class="cart-item__top">
                                    <div>
                                        <?php if ($isCatalogVisible): ?>
                                            <a class="cart-item__name" href="<?= e(url('/product/' . (string) $item['slug'])) ?>"><?= e($item['name']) ?></a>
                                            <?php if (!empty($item['brand'])): ?><span class="cart-item__brand"><?= e($item['brand']) ?></span><?php endif; ?>
                                        <?php else: ?>
                                            <span class="cart-item__name">کالای غیرفعال یا پنهان</span>
                                        <?php endif; ?>
                                        <?php if ($isCatalogVisible && !empty($item['variant_label'])): ?><small class="variant-label-pill"><?= e($item['variant_label']) ?></small><?php endif; ?>
                                    </div>
                                    <form method="post" action="<?= e(url('/cart/remove')) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="item_id" value="<?= (int) $item['item_id'] ?>">
                                        <input type="hidden" name="return_to" value="/cart">
                                        <button class="cart-item__remove" type="submit" aria-label="حذف <?= $isCatalogVisible ? e($item['name'] ?? 'محصول') : 'کالای غیرفعال' ?> از سبد">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6m4 4v6m6-6v6"/></svg>
                                            <span>حذف</span>
                                        </button>
                                    </form>
                                </div>

                                <?php if (!$isCatalogVisible): ?>
                                    <p class="cart-item__notice cart-item__notice--error">این قلم در سبد حفظ شده اما محصول غیرفعال/پنهان است؛ از مبلغ محاسبه نمی‌شود. برای حذف، دکمه حذف را بزنید.</p>
                                <?php elseif ($stock <= 0): ?>
                                    <p class="cart-item__notice cart-item__notice--error">این محصول فعلاً ناموجود است؛ قلم در سبد حفظ شده و از مبلغ محاسبه نمی‌شود.</p>
                                <?php elseif ($quantity > $stock): ?>
                                    <p class="cart-item__notice">تنها <?= fa_num($stock) ?> عدد موجود است. برای ادامه، تعداد را اصلاح کنید.</p>
                                <?php endif; ?>

                                <div class="cart-item__bottom">
                                    <div class="cart-item__price">
                                        <?php if ($isCatalogVisible): ?><span><?= toman($currentPrice) ?></span><small>قیمت هر کالا</small><?php else: ?><span>—</span><small>قیمت پنهان</small><?php endif; ?>
                                    </div>
                                    <?php if ($isAvailable): ?>
                                        <?php if ($quantity > $stock): ?>
                                            <form class="cart-item__quantity cart-item__quantity--fix" method="post" action="<?= e(url('/cart/update')) ?>">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="item_id" value="<?= (int) $item['item_id'] ?>">
                                                <input type="hidden" name="return_to" value="/cart">
                                                <button class="btn btn--ghost" type="submit">اصلاح تعداد به <?= fa_num($stock) ?></button>
                                            </form>
                                        <?php else: ?>
                                            <form class="cart-item__quantity" method="post" action="<?= e(url('/cart/update')) ?>">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="item_id" value="<?= (int) $item['item_id'] ?>">
                                                <input type="hidden" name="return_to" value="/cart">
                                                <button type="submit" name="quantity" value="<?= min(99, $quantity + 1) ?>" aria-label="افزایش تعداد" <?= $quantity >= min(99, $stock) ? 'disabled' : '' ?>>+</button>
                                                <output aria-label="تعداد"><?= fa_num($quantity) ?></output>
                                                <button type="submit" name="quantity" value="<?= $quantity - 1 ?>" aria-label="کاهش تعداد" <?= $quantity <= 1 ? 'disabled' : '' ?>>−</button>
                                            </form>
                                        <?php endif; ?>
                                        <strong class="cart-item__total"><?= toman($currentPrice * min($quantity, $stock)) ?></strong>
                                    <?php else: ?>
                                        <span class="cart-item__quantity-static">تعداد نگه‌داشته‌شده: <?= fa_num($quantity) ?></span>
                                        <strong class="cart-item__total cart-item__total--muted">—</strong>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <aside class="cart-summary glass-card">
                    <div class="cart-summary__heading"><span class="cart-summary__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 3h14v18l-3-2-4 2-4-2-3 2V3zM8 7h8M8 11h8M8 15h5"/></svg></span><h2>خلاصه سفارش</h2></div>
                    <div class="cart-summary__line"><span>جمع اقلام</span><strong><?= toman($cartSubtotal) ?></strong></div>
                    <div class="cart-summary__line cart-summary__shipping"><span>هزینه ارسال</span><span>در مرحله بعد محاسبه می‌شود</span></div>
                    <div class="cart-summary__total"><span>مبلغ قابل پرداخت</span><strong><?= toman($cartSubtotal) ?></strong></div>
                    <a class="btn btn--primary btn--block" href="<?= e(url('/checkout')) ?>">ادامه تسویه‌حساب</a>
                    <a class="cart-summary__continue" href="<?= e(url('/products')) ?>">ادامه خرید</a>
                </aside>
            </div>
        <?php endif; ?>

        <aside class="cart-trust glass-card">
            <span class="cart-trust__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>
            </span>
            <div><strong>با خیال راحت خرید کن</strong><p>ضمانت اصالت کالا و ارسال سریع گیسو بیوتی</p></div>
        </aside>
    </div>
</section>
