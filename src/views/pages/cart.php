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
        <header class="cart-page__head">
            <div>
                <span class="cart-page__eyebrow">خرید شما</span>
                <h1>سبد خرید</h1>
                <p><?= fa_num($cartCount) ?> کالا در سبد شما</p>
            </div>
            <?php if ($cartItems !== []): ?>
                <form method="post" action="<?= e(url('/cart/clear')) ?>" onsubmit="return confirm('سبد خرید خالی شود؟')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="return_to" value="/cart">
                    <button type="submit" class="cart-clear">خالی‌کردن سبد</button>
                </form>
            <?php endif; ?>
        </header>

        <?php if ($cartItems === []): ?>
            <div class="cart-empty glass-card">
                <img src="<?= e(asset('icons/3d/perfume.svg')) ?>" alt="" width="104" height="104">
                <h2>سبدت خالیه</h2>
                <p>هنوز چیزی به سبد خریدت اضافه نکردی. محصولات گیسو را ببین و انتخابت را پیدا کن.</p>
                <a class="btn btn--primary" href="<?= e(url('/categories')) ?>">دیدن محصولات</a>
            </div>
        <?php else: ?>
            <div class="cart-layout">
                <div class="cart-items" aria-label="اقلام سبد خرید">
                    <?php foreach ($cartItems as $item): ?>
                        <?php
                        $productExists = !empty($item['catalog_product_id']);
                        $isAvailable = $productExists && (int) ($item['product_is_active'] ?? 0) === 1 && (int) ($item['stock'] ?? 0) > 0;
                        $quantity = max(1, (int) ($item['quantity'] ?? 1));
                        $stock = max(0, (int) ($item['stock'] ?? 0));
                        $currentPrice = max(0, (int) ($item['current_price'] ?? 0));
                        $image = (string) ($item['image'] ?? 'icons/3d/perfume.svg');
                        ?>
                        <article class="cart-item glass-card <?= !$isAvailable ? 'cart-item--unavailable' : '' ?>">
                            <a class="cart-item__image" href="<?= $productExists ? e(url('/product/' . (string) $item['slug'])) : e(url('/categories')) ?>" aria-label="<?= e($item['name'] ?? 'محصول') ?>">
                                <img src="<?= e(asset($image)) ?>" alt="" loading="lazy">
                            </a>
                            <div class="cart-item__content">
                                <div class="cart-item__top">
                                    <div>
                                        <?php if ($productExists): ?>
                                            <a class="cart-item__name" href="<?= e(url('/product/' . (string) $item['slug'])) ?>"><?= e($item['name']) ?></a>
                                        <?php else: ?>
                                            <span class="cart-item__name">محصول حذف‌شده</span>
                                        <?php endif; ?>
                                        <?php if (!empty($item['brand'])): ?><span class="cart-item__brand"><?= e($item['brand']) ?></span><?php endif; ?>
                                    </div>
                                    <form method="post" action="<?= e(url('/cart/remove')) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="item_id" value="<?= (int) $item['item_id'] ?>">
                                        <input type="hidden" name="return_to" value="/cart">
                                        <button class="cart-item__remove" type="submit" aria-label="حذف <?= e($item['name'] ?? 'محصول') ?> از سبد">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2m3 0-1 14H6L5 6m4 4v6m6-6v6"/></svg>
                                            <span>حذف</span>
                                        </button>
                                    </form>
                                </div>

                                <?php if (!$isAvailable): ?>
                                    <p class="cart-item__notice cart-item__notice--error">این محصول دیگر موجود نیست؛ از جمع سفارش محاسبه نمی‌شود.</p>
                                <?php elseif ($quantity > $stock): ?>
                                    <p class="cart-item__notice">تنها <?= fa_num($stock) ?> عدد موجود است. برای ادامه، تعداد را اصلاح کنید.</p>
                                <?php endif; ?>

                                <div class="cart-item__bottom">
                                    <div class="cart-item__price">
                                        <span><?= toman($currentPrice) ?></span>
                                        <small>قیمت هر کالا</small>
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
                                        <strong class="cart-item__total"><?= toman($currentPrice * $quantity) ?></strong>
                                    <?php else: ?>
                                        <strong class="cart-item__total cart-item__total--muted">—</strong>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <aside class="cart-summary glass-card">
                    <h2>خلاصه سفارش</h2>
                    <div class="cart-summary__line"><span>جمع اقلام</span><strong><?= toman($cartSubtotal) ?></strong></div>
                    <div class="cart-summary__line cart-summary__shipping"><span>هزینه ارسال</span><span>در مرحله بعد محاسبه می‌شود</span></div>
                    <div class="cart-summary__total"><span>مبلغ قابل پرداخت</span><strong><?= toman($cartSubtotal) ?></strong></div>
                    <a class="btn btn--primary btn--block" href="<?= e(url('/checkout')) ?>">ادامه تسویه‌حساب</a>
                    <a class="cart-summary__continue" href="<?= e(url('/categories')) ?>">ادامه خرید</a>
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
