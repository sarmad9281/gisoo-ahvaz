<?php
/** @var array<string,mixed> $accountUser @var array<int,array<string,mixed>> $addresses @var array<string,string> $addressForm @var array<string,string> $addressErrors @var array<int,string> $provinces */
$currentAccountSection = 'addresses';
$editingId = is_array($editingAddress ?? null) ? (int) $editingAddress['id'] : null;
?>
<section class="account-page container">
    <header class="account-heading"><span class="eyebrow">نشانی‌های ارسال</span><h1>نشانی‌های من</h1><p>نشانی پیش‌فرض در تسویه‌حساب برای ویرایش پیش‌پر می‌شود.</p></header>
    <?php require __DIR__ . '/../partials/account-nav.php'; ?>
    <div class="account-address-layout">
        <section class="account-section">
            <h2>نشانی‌های ذخیره‌شده</h2>
            <?php if ($addresses === []): ?>
                <div class="account-empty"><p>هنوز نشانی‌ای ذخیره نکرده‌ای. افزودن نشانی اختیاری است و نبود آن مانع خرید نمی‌شود.</p></div>
            <?php else: ?>
                <div class="account-address-list">
                    <?php foreach ($addresses as $address): ?>
                        <article class="account-card account-address-card">
                            <div class="account-address-card__head"><h3><?= e($address['receiver_name']) ?></h3><?php if ((int) $address['is_default'] === 1): ?><span class="account-badge">پیش‌فرض</span><?php endif; ?></div>
                            <p><?= e($address['province']) ?>، <?= e($address['city']) ?><?= trim((string) ($address['district'] ?? '')) !== '' ? '، ' . e($address['district']) : '' ?></p>
                            <p><?= e($address['address_line']) ?></p>
                            <div class="account-address-card__meta"><span dir="ltr"><?= e($address['receiver_mobile']) ?></span><?php if (!empty($address['postal_code'])): ?><span>کد پستی: <?= e(fa_num($address['postal_code'])) ?></span><?php endif; ?></div>
                            <div class="account-inline-actions">
                                <a class="account-button account-button--small account-button--light" href="<?= e(url('/account/addresses/' . (int) $address['id'] . '/edit')) ?>">ویرایش</a>
                                <?php if ((int) $address['is_default'] !== 1): ?><form action="<?= e(url('/account/addresses/' . (int) $address['id'] . '/default')) ?>" method="post"><?= csrf_field() ?><button class="account-button account-button--small account-button--light" type="submit">پیش‌فرض‌کردن</button></form><?php endif; ?>
                                <form action="<?= e(url('/account/addresses/' . (int) $address['id'] . '/delete')) ?>" method="post" onsubmit="return confirm('این نشانی حذف شود؟')"><?= csrf_field() ?><button class="account-text-button account-text-button--danger" type="submit">حذف</button></form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <section class="account-card account-form-card" id="address-form">
            <h2><?= $editingId === null ? 'افزودن نشانی' : 'ویرایش نشانی' ?></h2>
            <?php if (!empty($addressErrors['_form'])): ?><p class="account-error" role="alert"><?= e($addressErrors['_form']) ?></p><?php endif; ?>
            <form class="account-form" action="<?= e(url($editingId === null ? '/account/addresses' : '/account/addresses/' . $editingId . '/edit')) ?>" method="post">
                <?= csrf_field() ?>
                <label class="account-field" for="receiver-name"><span>نام گیرنده</span><?php if (!empty($addressErrors['receiver_name'])): ?><small class="account-field__error" id="receiver-name-error"><?= e($addressErrors['receiver_name']) ?></small><?php endif; ?><input id="receiver-name" name="receiver_name" type="text" minlength="2" maxlength="160" autocomplete="name" value="<?= e($addressForm['receiver_name'] ?? '') ?>" required <?= !empty($addressErrors['receiver_name']) ? 'aria-invalid="true" aria-describedby="receiver-name-error"' : '' ?>></label>
                <label class="account-field" for="receiver-mobile"><span>موبایل گیرنده</span><?php if (!empty($addressErrors['receiver_mobile'])): ?><small class="account-field__error" id="receiver-mobile-error"><?= e($addressErrors['receiver_mobile']) ?></small><?php endif; ?><input id="receiver-mobile" name="receiver_mobile" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" value="<?= e($addressForm['receiver_mobile'] ?? '') ?>" required <?= !empty($addressErrors['receiver_mobile']) ? 'aria-invalid="true" aria-describedby="receiver-mobile-error"' : '' ?>></label>
                <label class="account-field" for="address-province"><span>استان</span><?php if (!empty($addressErrors['province'])): ?><small class="account-field__error" id="province-error"><?= e($addressErrors['province']) ?></small><?php endif; ?><select id="address-province" name="province" required <?= !empty($addressErrors['province']) ? 'aria-invalid="true" aria-describedby="province-error"' : '' ?>><option value="">انتخاب استان</option><?php foreach ($provinces as $province): ?><option value="<?= e($province) ?>" <?= ($addressForm['province'] ?? '') === $province ? 'selected' : '' ?>><?= e($province) ?></option><?php endforeach; ?></select></label>
                <label class="account-field" for="address-city"><span>شهر</span><?php if (!empty($addressErrors['city'])): ?><small class="account-field__error" id="city-error"><?= e($addressErrors['city']) ?></small><?php endif; ?><input id="address-city" name="city" type="text" minlength="2" maxlength="100" autocomplete="address-level2" value="<?= e($addressForm['city'] ?? '') ?>" required <?= !empty($addressErrors['city']) ? 'aria-invalid="true" aria-describedby="city-error"' : '' ?>></label>
                <label class="account-field" for="address-district"><span>محله <small>(اختیاری)</small></span><?php if (!empty($addressErrors['district'])): ?><small class="account-field__error" id="district-error"><?= e($addressErrors['district']) ?></small><?php endif; ?><input id="address-district" name="district" type="text" maxlength="120" value="<?= e($addressForm['district'] ?? '') ?>" <?= !empty($addressErrors['district']) ? 'aria-invalid="true" aria-describedby="district-error"' : '' ?>></label>
                <label class="account-field" for="address-postal"><span>کد پستی <small>(الزامی، ۱۰ رقم)</small></span><?php if (!empty($addressErrors['postal_code'])): ?><small class="account-field__error" id="postal-error"><?= e($addressErrors['postal_code']) ?></small><?php endif; ?><input id="address-postal" name="postal_code" type="text" inputmode="numeric" autocomplete="postal-code" maxlength="20" value="<?= e(fa_num($addressForm['postal_code'] ?? '')) ?>" required <?= !empty($addressErrors['postal_code']) ? 'aria-invalid="true" aria-describedby="postal-error"' : '' ?>></label>
                <label class="account-field" for="address-line"><span>نشانی کامل</span><?php if (!empty($addressErrors['address_line'])): ?><small class="account-field__error" id="address-line-error"><?= e($addressErrors['address_line']) ?></small><?php endif; ?><textarea id="address-line" name="address_line" minlength="10" maxlength="500" rows="4" autocomplete="street-address" required <?= !empty($addressErrors['address_line']) ? 'aria-invalid="true" aria-describedby="address-line-error"' : '' ?>><?= e($addressForm['address_line'] ?? '') ?></textarea></label>
                <button class="account-button" type="submit"><?= $editingId === null ? 'ذخیره نشانی' : 'ذخیره ویرایش' ?></button>
                <?php if ($editingId !== null): ?><a class="account-cancel-link" href="<?= e(url('/account/addresses')) ?>">انصراف از ویرایش</a><?php endif; ?>
            </form>
        </section>
    </div>
</section>
