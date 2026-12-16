<?php
$cardTransfer = is_array($cardTransfer ?? null) ? $cardTransfer : ['ready' => false];
$paymentMeta = json_decode((string) ($order['payment_meta_json'] ?? ''), true);
$paymentMeta = is_array($paymentMeta) ? $paymentMeta : [];
$orderId = (int) ($order['id'] ?? 0);
$isSuccessPage = ($paymentBoxContext ?? '') === 'success';
$boxClass = $isSuccessPage
    ? 'glass-card checkout-payment order-success__payment'
    : 'account-card account-detail-section';
$buttonClass = $isSuccessPage ? 'btn btn--primary' : 'account-button';
?>
<section class="<?= e($boxClass) ?>" style="min-width:0;overflow-wrap:anywhere">
    <?php if ($isSuccessPage): ?><span class="cart-page__eyebrow">پرداخت کارت‌به‌کارت</span><h2>واریز و ارسال رسید</h2><?php else: ?><h2>پرداخت کارت‌به‌کارت</h2><?php endif; ?>
    <?php if (($order['status'] ?? '') === 'awaiting_payment' && in_array($order['payment_status'] ?? '', ['unpaid', 'rejected'], true)): ?>
        <?php if (!empty($cardTransfer['ready'])): ?>
            <p>مبلغ قابل واریز: <strong class="order-success__amount"><?= e(toman((int) $order['total_toman'])) ?></strong></p>
            <p>شماره کارت: <strong dir="ltr"><?= e($cardTransfer['card_number']) ?></strong></p>
            <p>صاحب کارت: <strong><?= e($cardTransfer['card_owner']) ?></strong></p>
        <?php endif; ?>
        <?php if ($order['payment_status'] === 'rejected'): ?>
            <div role="alert" style="margin:12px 0;padding:12px;border-radius:12px;background:#fff0f2;color:#9c3159;line-height:1.8">
                <strong>رسید قبلی تأیید نشد؛</strong> لطفاً تصویر رسید معتبر را دوباره ارسال کنید.
                <?php if (!empty($paymentMeta['reject_reason'])): ?>
                    <div style="margin-top:4px">دلیل: <?= e($paymentMeta['reject_reason']) ?></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <form method="post" enctype="multipart/form-data" action="<?= e(url('/account/orders/' . $orderId . '/receipt')) ?>" style="display:grid;gap:12px;max-width:100%;margin-top:14px">
            <?= csrf_field() ?>
            <label style="display:grid;gap:6px;font-weight:700">
                <span>تصویر رسید (JPEG، PNG یا WebP — حداکثر ۱.۵ مگابایت)</span>
                <input type="file" name="receipt" data-receipt-max-bytes="1572864" accept="image/jpeg,image/png,image/webp" required style="max-width:100%;padding:10px;border:1px solid #ead8df;border-radius:12px;background:#fff">
            </label><span data-receipt-error role="alert" style="color:#b42342" hidden></span>
            <label style="display:grid;gap:6px;font-weight:700">
                <span>شماره پیگیری یا چهار رقم آخر کارت (اختیاری)</span>
                <input type="text" name="tracking_code" maxlength="64" inputmode="numeric" dir="ltr" style="max-width:100%;min-height:44px;padding:10px 12px;border:1px solid #ead8df;border-radius:12px;background:#fff;text-align:left">
            </label>
            <button class="<?= e($buttonClass) ?>" type="submit">ارسال رسید پرداخت</button>
        </form>
    <?php elseif (($order['payment_status'] ?? '') === 'pending'): ?>
        <div role="status" style="margin:10px 0;padding:12px;border-radius:12px;background:#fff8e6;color:#7a5600;line-height:1.8">
            رسید شما ارسال شده و در انتظار تأیید فروشگاه است.
        </div>
        <?php if (!empty($order['payment_ref_id'])): ?>
            <p>شماره پیگیری: <strong dir="ltr"><?= e($order['payment_ref_id']) ?></strong></p>
        <?php endif; ?>
        <?php if (!empty($order['payment_receipt_image'])): ?>
            <p style="margin-top:10px">
                <a href="<?= e(url('/account/orders/' . $orderId . '/receipt')) ?>" target="_blank" rel="noopener">
                    <img src="<?= e(url('/account/orders/' . $orderId . '/receipt')) ?>" alt="رسید پرداخت" style="display:block;max-width:240px;max-height:240px;object-fit:contain;border-radius:12px;border:1px solid #ead8df;margin-bottom:6px">
                    مشاهده تصویر کامل رسید
                </a>
            </p>
        <?php endif; ?>
    <?php elseif (($order['payment_status'] ?? '') === 'paid'): ?>
        <div role="status" style="margin:10px 0;padding:12px;border-radius:12px;background:#eaf8f1;color:#28784f;line-height:1.8">
            پرداخت شما تأیید شده است.
        </div>
    <?php elseif (($order['payment_status'] ?? '') === 'refunded'): ?>
        <p>مبلغ این سفارش بازپرداخت شده است.</p>
    <?php elseif (($order['status'] ?? '') === 'cancelled'): ?>
        <p>این سفارش لغو شده است.</p>
    <?php endif; ?>
</section>
