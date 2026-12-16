<?php
/** @var array<string,mixed> $checkoutSummary */
$summary = is_array($checkoutSummary ?? null) ? $checkoutSummary : ['subtotal' => 0, 'items' => [], 'warnings' => []];
$items = is_array($summary['items'] ?? null) ? $summary['items'] : [];
$subtotal = (int) ($summary['subtotal'] ?? 0);
$warnings = is_array($summary['warnings'] ?? null) ? $summary['warnings'] : [];
$old = is_array($checkoutOld ?? null) ? $checkoutOld : [];
$errors = is_array($checkoutErrors ?? null) ? $checkoutErrors : [];
$ready = !empty($cardTransfer['ready']);
$step = (int) ($checkoutStep ?? 1);
$preview = is_array($checkoutPreview ?? null) ? $checkoutPreview : null;
$quote = is_array($preview['quote'] ?? null) ? $preview['quote'] : [];
$addr = is_array($preview['address'] ?? null) ? $preview['address'] : [];
$savedAddresses = is_array($savedAddresses ?? null) ? $savedAddresses : [];
$ahvazCost = (int) ($shippingCosts['ahvaz'] ?? 0);
$postCost = (int) ($shippingCosts['post'] ?? 0);
$initialDiscount = (int) ($quote['discount_toman'] ?? 0);
$previewShippingCost = (int) ($quote['shipping_toman'] ?? 0);
$previewTotal = max(0, $subtotal - $initialDiscount + $previewShippingCost);
$shipping = $preview !== null
    ? Checkout::shippingFor((string) ($addr['province'] ?? ''), (string) ($addr['city'] ?? ''))
    : ['method' => 'post', 'label' => 'پست', 'cost' => $postCost];
$recipientCompact = trim((string) ($old['recipient_name'] ?? '')) !== ''
    && trim((string) ($old['recipient_mobile'] ?? '')) !== ''
    && !isset($errors['recipient_name'])
    && !isset($errors['recipient_mobile']);
$couponOpen = trim((string) ($old['coupon_code'] ?? '')) !== '' || isset($errors['coupon_code']);
$noteOpen = trim((string) ($old['note'] ?? '')) !== '' || isset($errors['note']);
$fieldError = static fn(string $name): string => isset($errors[$name])
    ? '<span class="checkout-error" id="error-' . e($name) . '" role="alert">' . e($errors[$name]) . '</span>'
    : '';
$fieldInvalid = static fn(string $name): string => isset($errors[$name])
    ? ' aria-invalid="true" aria-describedby="error-' . e($name) . '"'
    : '';
$cardDigits = preg_replace('/\D+/', '', (string) ($cardTransfer['card_number'] ?? '')) ?? '';
$cardFormatted = trim(chunk_split($cardDigits, 4, ' '));
$previewAddressText = implode(' · ', array_filter([
    trim((string) ($addr['recipient_name'] ?? '')),
    trim((string) ($addr['province'] ?? '')) !== '' ? trim((string) $addr['province']) . '، ' . trim((string) ($addr['city'] ?? '')) : '',
    trim((string) ($addr['address_line'] ?? '')),
    $shipping['label'],
], static fn(string $part): bool => $part !== ''));
?>
<section
    class="checkout-page container"
    data-checkout
    data-subtotal="<?= e((string) $subtotal) ?>"
    data-ahvaz="<?= e((string) $ahvazCost) ?>"
    data-post="<?= e((string) $postCost) ?>"
    data-initial-discount="<?= e((string) $initialDiscount) ?>"
    data-coupon-url="<?= e(url('/checkout/coupon')) ?>"
>
    <header class="checkout-heading">
        <span class="cart-page__eyebrow">تکمیل خرید</span>
        <h1>تسویه‌حساب</h1>
        <p data-step-subtitle><?= $step === 2 ? 'یه قدم تا ثبت نهایی و آماده‌سازی بسته‌ت' : 'فقط بگو بسته‌ت رو کجا بفرستیم' ?></p>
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
    <?php elseif (!$ready): ?>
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
        <?php $progressStep = $step; require __DIR__ . '/../partials/checkout-progress.php'; ?>
        <?php foreach ($warnings as $warning): ?>
            <div class="checkout-alert checkout-alert--warning" role="status"><?= e($warning) ?> این قلم در جمع سفارش محاسبه نشده است.</div>
        <?php endforeach; ?>

        <div class="checkout-columns checkout-columns--form">
            <div class="checkout-main-col">
                <section data-step-one<?= $step === 2 ? ' hidden' : '' ?>>
                    <form class="checkout-form glass-card" method="post" action="<?= e(url('/checkout/shipping')) ?>" data-shipping-form novalidate>
                        <?= csrf_field() ?>
                        <h2>۱. نشانی و روش ارسال</h2>

                        <div class="checkout-delivery" role="group" aria-label="انتخاب سریع روش ارسال">
                            <button type="button" class="checkout-delivery__card" data-delivery="ahvaz">
                                <span class="checkout-delivery__title">اهواز · پیک</span>
                                <small><?= e(toman($ahvazCost)) ?></small>
                            </button>
                            <button type="button" class="checkout-delivery__card" data-delivery="post">
                                <span class="checkout-delivery__title">سایر شهرها · پست</span>
                                <small><?= e(toman($postCost)) ?></small>
                            </button>
                        </div>

                        <?php if ($savedAddresses !== []): ?>
                            <div class="checkout-saved">
                                <h3>انتخاب از نشانی‌های ذخیره‌شده</h3>
                                <div class="checkout-saved__list">
                                    <?php foreach ($savedAddresses as $saved): ?>
                                        <button
                                            type="button"
                                            class="checkout-saved__item"
                                            data-saved-address
                                            data-name="<?= e((string) ($saved['receiver_name'] ?? '')) ?>"
                                            data-mobile="<?= e((string) ($saved['receiver_mobile'] ?? '')) ?>"
                                            data-province="<?= e((string) ($saved['province'] ?? '')) ?>"
                                            data-city="<?= e((string) ($saved['city'] ?? '')) ?>"
                                            data-postal="<?= e((string) ($saved['postal_code'] ?? '')) ?>"
                                            data-address="<?= e((string) ($saved['address_line'] ?? '')) ?>"
                                        >
                                            <strong><?= e((string) ($saved['receiver_name'] ?? '')) ?> · <?= e((string) ($saved['city'] ?? '')) ?></strong>
                                            <span><?= e((string) ($saved['address_line'] ?? '')) ?></span>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <details class="checkout-accordion" open data-recipient-details data-compact="<?= $recipientCompact ? '1' : '0' ?>">
                            <summary>
                                <span data-recipient-summary>گیرنده: <?= e((string) ($old['recipient_name'] ?? '')) ?><?= !empty($old['recipient_mobile']) ? ' · ' . e((string) $old['recipient_mobile']) : '' ?></span>
                                <em class="checkout-accordion__action">ویرایش</em>
                            </summary>
                            <div class="checkout-accordion__body">
                                <div class="checkout-field-grid">
                                    <label class="checkout-field">
                                        <span>نام گیرنده</span>
                                        <input name="recipient_name" value="<?= e((string) ($old['recipient_name'] ?? '')) ?>" autocomplete="name" maxlength="160" required<?= $fieldInvalid('recipient_name') ?>>
                                        <?= $fieldError('recipient_name') ?>
                                    </label>
                                    <label class="checkout-field">
                                        <span>موبایل گیرنده</span>
                                        <input name="recipient_mobile" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" maxlength="20" value="<?= e((string) ($old['recipient_mobile'] ?? '')) ?>" required<?= $fieldInvalid('recipient_mobile') ?>>
                                        <?= $fieldError('recipient_mobile') ?>
                                    </label>
                                </div>
                            </div>
                        </details>

                        <div class="checkout-field-grid">
                            <label class="checkout-field">
                                <span>استان</span>
                                <select name="province" required<?= $fieldInvalid('province') ?>>
                                    <option value="">انتخاب استان</option>
                                    <?php foreach ($checkoutProvinces as $province): ?>
                                        <option value="<?= e($province) ?>" <?= ($old['province'] ?? '') === $province ? 'selected' : '' ?>><?= e($province) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?= $fieldError('province') ?>
                            </label>
                            <label class="checkout-field">
                                <span>شهر</span>
                                <input name="city" value="<?= e((string) ($old['city'] ?? '')) ?>" maxlength="100" required<?= $fieldInvalid('city') ?>>
                                <?= $fieldError('city') ?>
                            </label>
                            <label class="checkout-field">
                                <span>کد پستی <small>(۱۰ رقم، الزامی)</small></span>
                                <input name="postal_code" dir="ltr" inputmode="numeric" autocomplete="postal-code" maxlength="20" placeholder="مثلاً 6133712345" value="<?= e((string) ($old['postal_code'] ?? '')) ?>" required<?= $fieldInvalid('postal_code') ?>>
                                <?= $fieldError('postal_code') ?>
                            </label>
                            <label class="checkout-field checkout-field--wide">
                                <span>آدرس کامل</span>
                                <textarea name="address_line" rows="2" maxlength="500" placeholder="خیابان، کوچه، پلاک، واحد" required<?= $fieldInvalid('address_line') ?>><?= e((string) ($old['address_line'] ?? '')) ?></textarea>
                                <?= $fieldError('address_line') ?>
                            </label>
                        </div>

                        <details class="checkout-accordion checkout-accordion--soft" data-coupon-details<?= $couponOpen ? ' open' : '' ?>>
                            <summary>
                                <span>کد تخفیف داری؟</span>
                                <em class="checkout-accordion__action">باز کردن</em>
                            </summary>
                            <div class="checkout-accordion__body">
                                <div class="checkout-coupon-row">
                                    <label class="checkout-field">
                                        <span>کد تخفیف</span>
                                        <input name="coupon_code" dir="ltr" maxlength="40" placeholder="مثلاً GISOO10" value="<?= e((string) ($old['coupon_code'] ?? '')) ?>"<?= $fieldInvalid('coupon_code') ?>>
                                    </label>
                                    <div class="checkout-coupon-actions">
                                        <button type="button" class="checkout-pill-btn checkout-pill-btn--primary" data-coupon-apply>اعمال</button>
                                        <button type="button" class="checkout-pill-btn" data-coupon-clear>حذف</button>
                                    </div>
                                </div>
                                <?= $fieldError('coupon_code') ?>
                                <p class="checkout-coupon-msg" data-coupon-message role="status" hidden></p>
                            </div>
                        </details>

                        <details class="checkout-accordion checkout-accordion--soft" data-note-details<?= $noteOpen ? ' open' : '' ?>>
                            <summary>
                                <span>یادداشت برای سفارش؟ <small>(اختیاری)</small></span>
                                <em class="checkout-accordion__action">باز کردن</em>
                            </summary>
                            <div class="checkout-accordion__body">
                                <label class="checkout-field">
                                    <span>یادداشت</span>
                                    <textarea name="note" rows="2" maxlength="500" placeholder="مثلاً زمان تحویل یا توضیح آدرس"<?= $fieldInvalid('note') ?>><?= e((string) ($old['note'] ?? '')) ?></textarea>
                                    <?= $fieldError('note') ?>
                                </label>
                            </div>
                        </details>

                        <div data-form-error class="checkout-alert" role="alert"<?= empty($errors['_form']) ? ' hidden' : '' ?>><?= e((string) ($errors['_form'] ?? '')) ?></div>
                        <button class="btn btn--primary checkout-submit checkout-submit--full" type="submit">ادامه به پرداخت</button>
                    </form>
                </section>

                <section data-step-two<?= $step !== 2 ? ' hidden' : '' ?>>
                    <div class="glass-card checkout-payment-step">
                        <div class="checkout-step-head">
                            <h2>۲. واریز و ارسال رسید</h2>
                            <a class="checkout-pill-btn" href="<?= e(url('/checkout?step=1')) ?>" data-edit-address>ویرایش نشانی</a>
                        </div>

                        <p class="checkout-address-chip" data-preview-address><?= e($previewAddressText) ?></p>

                        <div class="checkout-amount-box">
                            <div class="checkout-total-row">
                                <span>جمع اقلام</span>
                                <strong data-preview-subtotal><?= e(toman($subtotal)) ?></strong>
                            </div>
                            <div class="checkout-total-row checkout-total-row--discount" data-preview-discount-row<?= $initialDiscount > 0 ? '' : ' hidden' ?>>
                                <span>تخفیف</span>
                                <strong data-preview-discount>− <?= e(toman($initialDiscount)) ?></strong>
                            </div>
                            <div class="checkout-total-row">
                                <span>هزینه ارسال</span>
                                <strong data-preview-shipping><?= e(toman($previewShippingCost)) ?></strong>
                            </div>
                            <div class="checkout-total-row checkout-total-row--grand">
                                <span>مبلغ قابل واریز</span>
                                <strong data-preview-total><?= e(toman($previewTotal)) ?></strong>
                            </div>
                            <button type="button" class="checkout-pill-btn checkout-amount-copy" data-copy="<?= e((string) $previewTotal) ?>" data-copy-total>کپی مبلغ</button>
                        </div>

                        <div class="checkout-bank">
                            <span class="checkout-bank__label">شماره کارت جهت واریز</span>
                            <strong class="checkout-bank__number" dir="ltr" data-card-number><?= e($cardFormatted) ?></strong>
                            <div class="checkout-bank__foot">
                                <span data-card-owner><?= e((string) ($cardTransfer['card_owner'] ?? '')) ?></span>
                                <button type="button" class="checkout-bank__copy" data-copy="<?= e($cardDigits) ?>" data-copy-card>کپی شماره کارت</button>
                            </div>
                        </div>

                        <p class="checkout-rule-note">سفارش تنها پس از ارسال تصویر رسید ثبت می‌شود (برای کالاهای با موجودی محدود، اولویت با اولین رسید ثبت‌شده است).</p>

                        <?php if ($flash !== null): ?>
                            <div class="checkout-alert" data-step-two-alert role="alert"><?= e((string) ($flash['message'] ?? '')) ?></div>
                        <?php endif; ?>

                        <form method="post" action="<?= e(url('/checkout')) ?>" enctype="multipart/form-data" data-receipt-form>
                            <?= csrf_field() ?>
                            <input type="hidden" name="preview_token" value="<?= e((string) ($preview['token'] ?? '')) ?>">

                            <label class="checkout-drop" data-dropzone>
                                <span class="checkout-drop__title">انتخاب یا رها کردن تصویر رسید</span>
                                <small class="checkout-drop__meta">فرمت JPEG، PNG یا WebP — حداکثر ۱.۵ مگابایت</small>
                                <input type="file" name="receipt" accept="image/jpeg,image/png,image/webp" required>
                            </label>

                            <p data-upload-error role="alert" class="checkout-error checkout-error--box" hidden></p>

                            <div class="checkout-preview" data-upload-preview hidden>
                                <img alt="پیش‌نمایش رسید">
                                <div class="checkout-preview__info">
                                    <strong class="checkout-preview__badge">رسید آماده ارسال است ✓</strong>
                                    <span data-upload-name></span>
                                </div>
                            </div>

                            <label class="checkout-field checkout-tracking">
                                <span>شماره پیگیری یا چهار رقم آخر کارت <small>(اختیاری)</small></span>
                                <input name="tracking_code" maxlength="64" inputmode="numeric" dir="ltr" placeholder="مثلاً 1234">
                            </label>

                            <button class="btn btn--primary checkout-submit checkout-submit--full" type="submit">ثبت نهایی سفارش و ارسال رسید</button>
                            <p class="checkout-upload-hint" data-upload-hint hidden>ابتدا تصویر رسید واریز را انتخاب کن تا سفارش ثبت شود.</p>
                        </form>
                    </div>
                </section>
            </div>

            <?php require __DIR__ . '/checkout-summary.php'; ?>
        </div>
    <?php endif; ?>
</section>
