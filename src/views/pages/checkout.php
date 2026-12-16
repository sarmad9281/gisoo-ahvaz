<?php
/** @var array<string,mixed> $checkoutSummary */
$summary = $checkoutSummary ?? ['subtotal' => 0, 'items' => [], 'warnings' => []];
$items = is_array($summary['items'] ?? null) ? $summary['items'] : [];
$warnings = is_array($summary['warnings'] ?? null) ? $summary['warnings'] : [];
$old = is_array($checkoutOld ?? null) ? $checkoutOld : [];
$errors = is_array($checkoutErrors ?? null) ? $checkoutErrors : [];
$ready = !empty($cardTransfer['ready']);
$subtotal = (int) ($summary['subtotal'] ?? 0);
$fieldError = static fn(string $name): string => isset($errors[$name]) ? '<span class="checkout-error" id="error-' . e($name) . '" role="alert">' . e($errors[$name]) . '</span>' : '';
$fieldInvalid = static fn(string $name): string => isset($errors[$name]) ? ' aria-invalid="true" aria-describedby="error-' . e($name) . '"' : '';
?>
<section class="checkout-page container">
    <header class="checkout-heading">
        <span class="cart-page__eyebrow">تکمیل خرید</span>
        <h1>تسویه‌حساب</h1>
        <p>اطلاعات گیرنده را وارد کن؛ مبلغ نهایی پس از تأیید نشانی نمایش داده می‌شود.</p>
    </header>

    <?php if ($items === []): ?>
        <div class="checkout-empty glass-card">
            <span class="checkout-empty__mark" aria-hidden="true">♡</span>
            <h2>سبدت خالیه</h2>
            <p><?= $warnings !== [] ? 'محصولات سبد فعلاً قابل سفارش نیستند؛ می‌توانی محصولات دیگر را ببینی.' : 'برای ادامه‌ی خرید، اول محصولی به سبدت اضافه کن.' ?></p>
            <?php foreach ($warnings as $warning): ?><p class="checkout-warning"><?= e($warning) ?></p><?php endforeach; ?>
            <div class="checkout-actions">
                <a class="btn btn--primary" href="<?= e(url('/products')) ?>">دیدن محصولات</a>
                <a class="btn btn--outline" href="<?= e(url('/cart')) ?>">دیدن سبد خرید</a>
            </div>
        </div>
    <?php else: ?>
        <?php if (isset($errors['_form'])): ?><div class="checkout-alert" role="alert"><?= e($errors['_form']) ?></div><?php endif; ?>
        <?php foreach ($warnings as $warning): ?><div class="checkout-alert checkout-alert--warning" role="status"><?= e($warning) ?> این قلم در جمع سفارش محاسبه نشده است.</div><?php endforeach; ?>

        <?php if (!$ready): ?>
            <div class="checkout-columns">
                <section class="checkout-soon glass-card">
                    <span class="cart-page__eyebrow">پرداخت کارت‌به‌کارت</span>
                    <h2>به‌زودی</h2>
                    <p>در حال آماده‌سازی پرداخت هستیم. به‌زودی امکان ثبت سفارش و پرداخت کارت‌به‌کارت فعال می‌شود.</p>
                    <button class="btn btn--primary checkout-submit" type="button" aria-disabled="true" disabled>ثبت سفارش</button>
                    <small>تا فعال‌شدن روش پرداخت، سفارش ثبت نمی‌شود.</small>
                </section>
                <?php require __DIR__ . '/checkout-summary.php'; ?>
            </div>
        <?php else: ?>
            <div class="checkout-columns checkout-columns--form">
                <form class="checkout-form glass-card" method="post" action="<?= e(url('/checkout/shipping')) ?>" novalidate>
                    <?= csrf_field() ?>
                    <h2>اطلاعات گیرنده و ارسال</h2>
                    <div class="checkout-field-grid">
                        <label class="checkout-field"><span>نام گیرنده</span><input name="recipient_name" value="<?= e($old['recipient_name'] ?? '') ?>" autocomplete="name" maxlength="160" required<?= $fieldInvalid('recipient_name') ?>><?= $fieldError('recipient_name') ?></label>
                        <label class="checkout-field"><span>موبایل گیرنده</span><input type="tel" name="recipient_mobile" value="<?= e($old['recipient_mobile'] ?? '') ?>" inputmode="tel" autocomplete="tel" dir="ltr" maxlength="20" required<?= $fieldInvalid('recipient_mobile') ?>><?= $fieldError('recipient_mobile') ?></label>
                        <label class="checkout-field"><span>استان</span>
                            <select name="province" required<?= $fieldInvalid('province') ?>><option value="">انتخاب استان</option><?php foreach ($checkoutProvinces as $province): ?><option value="<?= e($province) ?>" <?= ($old['province'] ?? '') === $province ? 'selected' : '' ?>><?= e($province) ?></option><?php endforeach; ?></select><?= $fieldError('province') ?>
                        </label>
                        <label class="checkout-field"><span>شهر</span><input name="city" value="<?= e($old['city'] ?? '') ?>" maxlength="100" required<?= $fieldInvalid('city') ?>><?= $fieldError('city') ?></label>
                        <label class="checkout-field"><span>کد پستی <small>(الزامی، ۱۰ رقم)</small></span><input name="postal_code" value="<?= e($old['postal_code'] ?? '') ?>" inputmode="numeric" autocomplete="postal-code" dir="ltr" maxlength="20" required<?= $fieldInvalid('postal_code') ?>><?= $fieldError('postal_code') ?></label>
                        <label class="checkout-field checkout-field--wide"><span>آدرس کامل</span><textarea name="address_line" rows="3" maxlength="500" required<?= $fieldInvalid('address_line') ?>><?= e($old['address_line'] ?? '') ?></textarea><?= $fieldError('address_line') ?></label>
                        <label class="checkout-field"><span>کد تخفیف <small>(اختیاری)</small></span><input name="coupon_code" dir="ltr" maxlength="40" value="<?= e($old['coupon_code'] ?? '') ?>"<?= $fieldInvalid('coupon_code') ?>><?= $fieldError('coupon_code') ?></label>
                        <label class="checkout-field checkout-field--wide"><span>یادداشت سفارش <small>(اختیاری)</small></span><textarea name="note" rows="2" maxlength="500"<?= $fieldInvalid('note') ?>><?= e($old['note'] ?? '') ?></textarea><?= $fieldError('note') ?></label>
                    </div>
                    <p class="checkout-shipping-note">فقط استان خوزستان و شهر اهواز با پیک ارسال می‌شود؛ سایر شهرها با پست. تغییر شهر پس از نمایش مبلغ، نیازمند محاسبه‌ی دوباره است.</p>
                    <button class="btn btn--primary checkout-submit" type="submit">ادامه و محاسبه‌ی مبلغ نهایی</button>
                </form>
                <?php require __DIR__ . '/checkout-summary.php'; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>
