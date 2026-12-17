<?php
/** @var string|null $notice @var array<string,string> $errors @var string $cardMasked */
/** @var bool $cardConfigured @var string $currentCardOwner @var string $cardAction */
/** @var string $shippingAhvaz @var string $shippingPost */
?>
<header class="admin-head">
    <div><div class="admin-brand"><a href="<?= e(url('/admin')) ?>">گیسو بیوتی · مدیریت فروشگاه</a></div><h1>تنظیمات پرداخت و ارسال</h1></div>
    <nav class="admin-nav"><a class="admin-button admin-button--quiet" href="<?= e(url('/admin')) ?>">پنل اصلی</a><a class="admin-button admin-button--quiet" href="<?= e(url('/')) ?>">سایت</a></nav>
</header>
<?php if (is_string($notice) && $notice !== ''): ?><div class="admin-notice" role="status"><?= e($notice) ?></div><?php endif; ?>
<?php if (isset($errors['_form'])): ?><div class="admin-alert" role="alert"><?= e($errors['_form']) ?></div><?php endif; ?>
<section class="admin-card">
    <h2>اطلاعات کارت</h2>
    <p>وضعیت فعلی: <strong class="admin-badge <?= $cardConfigured ? 'admin-badge--success' : 'admin-badge--warning' ?>"><?= $cardConfigured ? 'کارت و نام ثبت شده' : e($cardMasked) ?></strong></p>
    <?php if ($cardConfigured): ?>
        <p>شمارهٔ ذخیره‌شده: <strong class="admin-value" dir="ltr"><?= e($cardMasked) ?></strong></p>
        <p>نام صاحب کارت فعلی: <strong class="admin-value"><?= e($currentCardOwner) ?></strong></p>
    <?php endif; ?>
    <?php if (isset($errors['card_action'])): ?><p class="admin-error" role="alert"><?= e($errors['card_action']) ?></p><?php endif; ?>
    <?php if (isset($errors['card_pair'])): ?><p class="admin-error" role="alert"><?= e($errors['card_pair']) ?></p><?php endif; ?>
    <p class="admin-hint">تغییر کارت روی سفارش‌های قبلی اثری ندارد و فقط برای سفارش‌های جدید اعمال می‌شود؛ سفارش‌های قدیمیِ باز بدون اطلاعات کارت ذخیره‌شده مانع تغییر کارت هستند. شماره کامل کارت در این صفحه نمایش داده نمی‌شود.</p>
</section>
<section class="admin-card">
    <form class="admin-form" method="post" action="<?= e(url('/admin/settings')) ?>">
        <?= admin_csrf_field() ?>
        <h2>تنظیمات فروش <span class="admin-badge <?= $salesEnabled ? 'admin-badge--success' : 'admin-badge--danger' ?>"><?= $salesEnabled ? 'فروش فعال' : 'فروش بسته' ?></span></h2>
        <label class="admin-radio"><input type="checkbox" name="sales_enabled" value="1" <?= !empty($salesEnabled) ? 'checked' : '' ?>> فعال‌بودن ثبت سفارش و فروش در فروشگاه</label>
        <?php if (isset($errors['sales_enabled'])): ?><div class="admin-error" role="alert"><?= e($errors['sales_enabled']) ?></div><?php endif; ?>
        <fieldset style="border:0;padding:0;margin:0">
            <legend class="admin-label">رفتار اطلاعات کارت</legend>
            <label class="admin-radio"><input type="radio" name="card_action" value="keep" <?= $cardAction === 'keep' ? 'checked' : '' ?>> <span><strong>حفظ اطلاعات فعلی</strong><br><span class="admin-hint">شماره کارت و نام ذخیره‌شده بدون تغییر می‌مانند.</span></span></label>
            <label class="admin-radio"><input type="radio" name="card_action" value="replace" <?= $cardAction === 'replace' ? 'checked' : '' ?>> <span><strong>جایگزینی یا پاک‌کردن هر دو مقدار</strong><br><span class="admin-hint">برای جایگزینی هر دو فیلد را وارد کنید؛ برای پاک‌کردن هر دو را خالی بگذارید. برای تغییر نام نیز شماره کارت را دوباره وارد کنید.</span></span></label>
        </fieldset>
        <label class="admin-label" for="card-number">شماره کارت جدید</label>
        <input class="admin-input admin-input--ltr" id="card-number" name="card_number" type="text" inputmode="numeric" autocomplete="off" maxlength="64" aria-describedby="card-number-hint card-number-error">
        <div class="admin-hint" id="card-number-hint">فقط در حالت جایگزینی استفاده می‌شود؛ ارقام فارسی و عربی پذیرفته می‌شوند.</div>
        <?php if (isset($errors['card_number'])): ?><div class="admin-error" id="card-number-error" role="alert"><?= e($errors['card_number']) ?></div><?php endif; ?>
        <label class="admin-label" for="card-owner">نام صاحب کارت جدید</label>
        <input class="admin-input" id="card-owner" name="card_owner" type="text" maxlength="480" autocomplete="off" aria-describedby="card-owner-hint card-owner-error">
        <div class="admin-hint" id="card-owner-hint">فقط در حالت جایگزینی استفاده می‌شود.</div>
        <?php if (isset($errors['card_owner'])): ?><div class="admin-error" id="card-owner-error" role="alert"><?= e($errors['card_owner']) ?></div><?php endif; ?>
        <div class="admin-grid">
            <div>
                <label class="admin-label" for="shipping-ahvaz">هزینه پیک اهواز (تومان)</label>
                <input class="admin-input" id="shipping-ahvaz" name="shipping_ahvaz_cost" type="text" inputmode="numeric" maxlength="20" value="<?= e($shippingAhvaz) ?>" required aria-describedby="shipping-ahvaz-error">
                <?php if (isset($errors['shipping_ahvaz_cost'])): ?><div class="admin-error" id="shipping-ahvaz-error" role="alert"><?= e($errors['shipping_ahvaz_cost']) ?></div><?php endif; ?>
            </div>
            <div>
                <label class="admin-label" for="shipping-post">هزینه پست (تومان)</label>
                <input class="admin-input" id="shipping-post" name="shipping_post_cost" type="text" inputmode="numeric" maxlength="20" value="<?= e($shippingPost) ?>" required aria-describedby="shipping-post-error">
                <?php if (isset($errors['shipping_post_cost'])): ?><div class="admin-error" id="shipping-post-error" role="alert"><?= e($errors['shipping_post_cost']) ?></div><?php endif; ?>
            </div>
        </div>
        <p class="admin-hint">هزینه‌ها عدد صحیح نامنفی هستند؛ صفر مجاز است و سقف هر مورد ۱٬۰۰۰٬۰۰۰٬۰۰۰ تومان است.</p>
        <div class="admin-actions"><button class="admin-button" type="submit">ذخیره تنظیمات</button><a class="admin-button admin-button--quiet" href="<?= e(url('/admin')) ?>">بازگشت</a></div>
    </form>
</section>
