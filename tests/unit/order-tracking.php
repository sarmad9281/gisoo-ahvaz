<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/src/helpers.php';
$cases = [
    ['awaiting_payment', 'unpaid', 'رسید را بفرستید'],
    ['awaiting_payment', 'pending', 'در حال بررسی رسید'],
    ['awaiting_payment', 'rejected', 'رسید رد شد؛ دوباره ارسال کنید'],
    ['pending', 'unpaid', 'در حال بررسی سفارش'],
    ['processing', 'paid', 'در حال آماده‌سازی'],
    ['shipped', 'paid', 'ارسال شده؛ جزئیات را ببینید'],
    ['completed', 'paid', 'تحویل شده'],
    ['cancelled', 'unpaid', 'سفارش لغو شده'],
    ['refunded', 'refunded', 'سفارش مرجوع شده'],
    ['unexpected', '', 'جزئیات سفارش را ببینید'],
];
foreach ($cases as [$status, $payment, $expected]) {
    if (order_tracking_hint(['status'=>$status, 'payment_status'=>$payment]) !== $expected) throw new RuntimeException('Unexpected tracking hint: ' . $status . '/' . $payment);
}
echo "PASS: customer order tracking hints.\n";
