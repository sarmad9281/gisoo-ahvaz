<?php

declare(strict_types=1);

/** Transactional receipt review and stock restoration. */
final class OrderManagement
{
    public const TRANSITIONS = [
        'pending' => ['awaiting_payment', 'cancelled'],
        'awaiting_payment' => ['cancelled'],
        'processing' => ['shipped', 'completed', 'cancelled', 'refunded'],
        'shipped' => ['completed', 'refunded'], 'completed' => ['refunded'],
        'cancelled' => [], 'refunded' => [],
    ];

    private static function pdo(): PDO
    {
        $pdo = Database::connection();
        if (!$pdo) throw new RuntimeException('دسترسی به سفارش‌ها ممکن نیست.');
        return $pdo;
    }

    private static function lockOrder(PDO $pdo, int $id, ?int $userId = null): ?array
    {
        $sql = 'SELECT * FROM `orders` WHERE `id`=:id' . ($userId === null ? '' : ' AND `user_id`=:user') . ' FOR UPDATE';
        $stmt = $pdo->prepare($sql);
        $params = [':id' => $id];
        if ($userId !== null) $params[':user'] = $userId;
        $stmt->execute($params);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    private static function lockPayment(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare("SELECT * FROM `payments` WHERE `order_id`=:id AND `gateway`='card_transfer' ORDER BY `id` DESC LIMIT 1 FOR UPDATE");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public static function uploadReceipt(int $id, int $userId, string $filename, ?string $tracking): void
    {
        if (!ReceiptStorage::isValidFilename($filename)) throw new InvalidArgumentException('نام رسید معتبر نیست.');
        $pdo = self::pdo();
        $previous = null;
        $pdo->beginTransaction();
        try {
            $order = self::lockOrder($pdo, $id, $userId);
            if (!$order) throw new DomainException('سفارش پیدا نشد.');
            if ($order['payment_status'] === 'pending') throw new DomainException('رسید شما قبلاً ارسال شده و در انتظار بررسی فروشگاه است.');
            if ($order['status'] !== 'awaiting_payment' || !in_array($order['payment_status'], ['unpaid', 'rejected'], true)) {
                throw new DomainException('امکان ارسال رسید برای این سفارش وجود ندارد.');
            }
            $payment = self::lockPayment($pdo, $id);
            $previous = $payment['receipt_image'] ?? null;
            $meta = json_decode((string) ($payment['meta_json'] ?? ''), true);
            if (!is_array($meta)) $meta = [];
            unset($meta['reject_reason']);
            $meta['receipt_uploaded_at'] = (new DateTimeImmutable('now', new DateTimeZone('+03:30')))->format('c');
            $encoded = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if ($payment) {
                $stmt = $pdo->prepare("UPDATE `payments` SET `receipt_image`=:receipt,`status`='pending',`ref_id`=:ref,`meta_json`=:meta WHERE `id`=:id");
                $stmt->execute([':receipt'=>$filename, ':ref'=>$tracking, ':meta'=>$encoded, ':id'=>$payment['id']]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO `payments` (`order_id`,`gateway`,`amount_toman`,`status`,`receipt_image`,`ref_id`,`meta_json`) VALUES (:id,'card_transfer',:amount,'pending',:receipt,:ref,:meta)");
                $stmt->execute([':id'=>$id, ':amount'=>$order['total_toman'], ':receipt'=>$filename, ':ref'=>$tracking, ':meta'=>$encoded]);
            }
            $stmt = $pdo->prepare("UPDATE `orders` SET `payment_status`='pending' WHERE `id`=:id");
            $stmt->execute([':id'=>$id]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        if (is_string($previous) && $previous !== $filename) {
            try { ReceiptStorage::deleteFile($previous); } catch (Throwable $e) { error_log('Old receipt cleanup failed: ' . get_class($e)); }
        }
    }

    public static function review(int $id, string $action, string $reason): void
    {
        $reason = trim($reason);
        if (!in_array($action, ['approve','reject'], true) || preg_match('//u', $reason) !== 1 || preg_match('/[\\x00-\\x1F\\x7F]/u', $reason) || Checkout::length($reason) > 300) {
            throw new DomainException('درخواست بررسی یا دلیل رد معتبر نیست.');
        }
        $pdo = self::pdo(); $pdo->beginTransaction();
        try {
            $order = self::lockOrder($pdo, $id);
            $payment = self::lockPayment($pdo, $id);
            if (!$order || !$payment || $order['status'] !== 'awaiting_payment' || $order['payment_status'] !== 'pending') throw new DomainException('این سفارش در وضعیت منتظر بررسی پرداخت نیست.');
            $meta = json_decode((string) ($payment['meta_json'] ?? ''), true);
            if (!is_array($meta)) $meta = [];
            $meta['reviewed_at'] = (new DateTimeImmutable('now', new DateTimeZone('+03:30')))->format('c');
            if ($action === 'reject') $meta['reject_reason'] = $reason;
            else unset($meta['reject_reason']);
            $status = $action === 'approve' ? 'paid' : 'rejected';
            $stmt = $pdo->prepare('UPDATE `payments` SET `status`=:status,`meta_json`=:meta WHERE `id`=:id');
            $stmt->execute([':status'=>$status, ':meta'=>json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), ':id'=>$payment['id']]);
            $stmt = $pdo->prepare('UPDATE `orders` SET `status`=:status,`payment_status`=:payment WHERE `id`=:id');
            $stmt->execute([':status'=>$action === 'approve' ? 'processing' : 'awaiting_payment', ':payment'=>$status, ':id'=>$id]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public static function changeStatus(int $id, string $status): void
    {
        $pdo = self::pdo(); $pdo->beginTransaction();
        try {
            $order = self::lockOrder($pdo, $id);
            if (!$order || !in_array($status, self::TRANSITIONS[$order['status']] ?? [], true)) throw new DomainException('تغییر وضعیت انتخاب‌شده مجاز نیست.');
            $stockState = $order['stock_state'];
            if (in_array($status, ['cancelled','refunded'], true) && $stockState === 'deducted') {
                $stmt = $pdo->prepare('SELECT `product_id`,`variant_id`,`variant_label`,`quantity` FROM `order_items` WHERE `order_id`=:id AND `product_id` IS NOT NULL ORDER BY `product_id` ASC, `variant_id` ASC FOR UPDATE');
                $stmt->execute([':id'=>$id]);
                $items = $stmt->fetchAll();
                $update = $pdo->prepare('UPDATE `products` SET `stock`=`stock`+:qty,`inventory_version`=`inventory_version`+1 WHERE `id`=:id');
                $updateVariant = $pdo->prepare('UPDATE `product_variants` SET `stock`=`stock`+:qty WHERE `id`=:id AND `product_id`=:product');
                $touchedProducts = [];
                $lockProduct = $pdo->prepare('SELECT id FROM products WHERE id = ? FOR UPDATE');
                $lastProduct = null;
                foreach ($items as $item) {
                    $product = (int) $item['product_id'];
                    if ($lastProduct !== $product) { $lockProduct->execute([$product]); $lockProduct->fetchColumn(); $lastProduct = $product; }
                    if ($item['variant_id'] !== null) {
                        if (!class_exists('ProductVariant', false)) require_once __DIR__ . '/ProductVariant.php';
                        $updateVariant->execute([':qty'=>(int)$item['quantity'], ':id'=>(int)$item['variant_id'], ':product'=>$product]);
                        if ($updateVariant->rowCount() === 1) $touchedProducts[$product] = true;
                    } elseif ($item['variant_label'] === null) {
                        // Deleted variants retain their snapshot; never restore their stock as a simple product.
                        $update->execute([':qty'=>(int)$item['quantity'], ':id'=>$product]);
                    }
                }
                foreach (array_keys($touchedProducts) as $product) ProductVariant::syncProductSummary($pdo, $product);
                $stockState = 'restored';
            }
            $paymentStatus = $order['payment_status'];
            if ($status === 'refunded' && $paymentStatus === 'paid') {
                $paymentStatus = 'refunded';
                $payment = self::lockPayment($pdo, $id);
                if ($payment) { $stmt = $pdo->prepare("UPDATE `payments` SET `status`='refunded' WHERE `id`=:id"); $stmt->execute([':id'=>$payment['id']]); }
            }
            $stmt = $pdo->prepare('UPDATE `orders` SET `status`=:status,`payment_status`=:payment,`stock_state`=:stock WHERE `id`=:id');
            $stmt->execute([':status'=>$status, ':payment'=>$paymentStatus, ':stock'=>$stockState, ':id'=>$id]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}
