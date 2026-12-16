<?php
$cardTransfer = is_array($cardTransfer ?? null) ? $cardTransfer : ['ready'=>false];
$paymentMeta = json_decode((string)($order['payment_meta_json'] ?? ''), true);
$paymentMeta = is_array($paymentMeta) ? $paymentMeta : [];
$orderId = (int)($order['id'] ?? 0);
?>
<section class="account-card account-detail-section" style="min-width:0;overflow-wrap:anywhere">
    <h2>پرداخت کارت‌به‌کارت</h2>
    <?php if (($order['status'] ?? '') === 'awaiting_payment' && in_array($order['payment_status'] ?? '', ['unpaid','rejected'], true)): ?>
        <?php if (!empty($cardTransfer['ready'])): ?>
            <p>مبلغ قابل واریز: <?= e(toman((int)$order['total_toman'])) ?></p>
            <p>شماره کارت: <strong dir="ltr"><?= e($cardTransfer['card_number']) ?></strong></p>
            <p>صاحب کارت: <?= e($cardTransfer['card_owner']) ?></p>
        <?php endif; ?>
        <?php if ($order['payment_status'] === 'rejected'): ?>
            <p>رسید قبلی تأیید نشد؛ لطفاً تصویر رسید معتبر را دوباره ارسال کنید.</p>
            <?php if (!empty($paymentMeta['reject_reason'])): ?><p><?= e($paymentMeta['reject_reason']) ?></p><?php endif; ?>
        <?php endif; ?>
        <form method="post" enctype="multipart/form-data" action="<?= e(url('/account/orders/' . $orderId . '/receipt')) ?>" style="display:grid;gap:12px;max-width:100%">
            <?= csrf_field() ?>
            <label>تصویر رسید <input type="file" name="receipt" accept="image/jpeg,image/png,image/webp" required style="max-width:100%"></label>
            <label>شماره پیگیری یا چهار رقم آخر کارت (اختیاری) <input type="text" name="tracking_code" maxlength="64" style="max-width:100%"></label>
            <button class="account-button" type="submit">ارسال رسید پرداخت</button>
        </form>
    <?php elseif (($order['payment_status'] ?? '') === 'pending'): ?>
        <p>رسید شما ارسال شده و در انتظار تأیید فروشگاه است.</p>
        <?php if (!empty($order['payment_receipt_image'])): ?><a href="<?= e(url('/account/orders/' . $orderId . '/receipt')) ?>">مشاهده رسید</a><?php endif; ?>
        <?php if (!empty($order['payment_ref_id'])): ?><p>شماره پیگیری: <?= e($order['payment_ref_id']) ?></p><?php endif; ?>
    <?php elseif (($order['payment_status'] ?? '') === 'paid'): ?><p>پرداخت شما تأیید شده است.</p><?php endif; ?>
</section>
