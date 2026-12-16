<?php

declare(strict_types=1);

if (!class_exists('Jalali', false)) require_once __DIR__ . '/Jalali.php';

final class OrderQuoteChangedException extends RuntimeException
{
}

/** Order persistence, including the atomic checkout transaction. */
final class Order
{
    /** @param array<string,string|null> $address
     *  @return array{id:int,order_no:string,items:array<int,array<string,mixed>>}
     */
    public static function createFromCart(int $userId, array $address, array $expectedQuote, ?string $receiptFilename = null, ?string $trackingCode = null): array
    {
        if ($receiptFilename !== null) {
            if (!class_exists('ReceiptStorage', false)) require_once __DIR__ . '/ReceiptStorage.php';
            if (!ReceiptStorage::isValidFilename($receiptFilename)) throw new InvalidArgumentException('نام فایل رسید معتبر نیست.');
        }
        $normalizedTracking = Checkout::normalizeTrackingCode($trackingCode);
        $pdo = Database::connection();
        if ($pdo === null || $userId < 1) {
            throw new RuntimeException('Order storage is unavailable.');
        }

        $pdo->beginTransaction();
        try {
            // This must be the first row lock in every supported order transaction.
            // It serializes against admin card changes, including creation of the sentinel.
            SettingsOrderLock::acquire($pdo);
            // Earlier request routing may have primed Setting's static cache before this transaction.
            // Reload only after the shared mutex so quote comparison uses the serialized current values.
            Setting::invalidateCache();
            $card = Checkout::cardTransferReady($pdo);
            if (!$card['ready']) {
                throw new DomainException('ثبت سفارش در حال حاضر امکان‌پذیر نیست.');
            }

            $cartStmt = $pdo->prepare('SELECT `id` FROM `carts` WHERE `user_id` = :user_id LIMIT 1 FOR UPDATE');
            $cartStmt->execute([':user_id' => $userId]);
            $cartId = (int) $cartStmt->fetchColumn();
            if ($cartId < 1) {
                throw new DomainException('سبد خرید خالی است.');
            }

            $rowsStmt = $pdo->prepare(
                'SELECT ci.`id` AS `item_id`, ci.`product_id`, ci.`variant_id`, ci.`quantity`,
                        pv.`id` AS `variant_found`, pv.`option_name` AS `variant_option_name`, pv.`label` AS `variant_option_label`,
                        pv.`is_active` AS `variant_active`, pv.`stock` AS `variant_stock`, pv.`price_toman` AS `variant_price`, pv.`sale_price_toman` AS `variant_sale`,
                        p.`name`, p.`price_toman`, p.`sale_price_toman`, p.`stock`, p.`is_active`,
                        c.`is_active` AS `category_is_active`
                 FROM `cart_items` ci
                 INNER JOIN `products` p ON p.`id` = ci.`product_id`
                 INNER JOIN `categories` c ON c.`id` = p.`category_id`
                 LEFT JOIN `product_variants` pv ON pv.`id` = ci.`variant_id` AND pv.`product_id` = ci.`product_id`
                 WHERE ci.`cart_id` = :cart_id ORDER BY ci.`product_id` ASC, ci.`variant_key` ASC FOR UPDATE'
            );
            $rowsStmt->execute([':cart_id' => $cartId]);
            $rows = $rowsStmt->fetchAll();
            $valid = [];
            $subtotal = 0;
            $activeVariantCheck = $pdo->prepare('SELECT id FROM product_variants WHERE product_id = ? AND is_active = 1 LIMIT 1 FOR UPDATE');
            foreach ($rows as $row) {
                $quantity = (int) $row['quantity'];
                $variantId = $row['variant_id'] === null ? null : (int) $row['variant_id'];
                $variantLabel = null;
                if ($variantId !== null) {
                    if ($row['variant_found'] === null || (int) $row['variant_active'] !== 1) continue;
                    $row['stock'] = $row['variant_stock'];
                    $row['price_toman'] = $row['variant_price'];
                    $row['sale_price_toman'] = $row['variant_sale'];
                    if (!class_exists('ProductVariant', false)) require_once __DIR__ . '/ProductVariant.php';
                    $variantLabel = ProductVariant::formatLabel((string) $row['variant_option_name'], (string) $row['variant_option_label']);
                } else {
                    $activeVariantCheck->execute([(int) $row['product_id']]);
                    if ($activeVariantCheck->fetchColumn() !== false) continue;
                }
                $stock = (int) $row['stock'];
                if ((int) $row['is_active'] !== 1 || (int) $row['category_is_active'] !== 1 || $stock < 1 || $quantity < 1 || $quantity > $stock) {
                    continue;
                }
                $price = final_price($row);
                if ($price < 0 || $quantity > intdiv(PHP_INT_MAX, max(1, $price))) {
                    throw new RuntimeException('Invalid order amount.');
                }
                $lineTotal = $price * $quantity;
                if ($subtotal > PHP_INT_MAX - $lineTotal) {
                    throw new RuntimeException('Order amount overflow.');
                }
                $subtotal += $lineTotal;
                $valid[] = [
                    'product_id' => (int) $row['product_id'],
                    'variant_id' => $variantId,
                    'variant_label' => $variantLabel,
                    'name' => (string) $row['name'],
                    'quantity' => $quantity,
                    'price' => $price,
                    'unit_price_toman' => $price,
                    'line_total' => $lineTotal,
                ];
            }
            if ($valid === []) {
                throw new DomainException('هیچ‌یک از محصولات سبد در حال حاضر قابل سفارش نیست.');
            }

            $province = trim((string) ($address['province'] ?? ''));
            $city = trim((string) ($address['city'] ?? ''));
            // Use an InnoDB current read, not the transaction's possibly old RR snapshot.
            $shipping = Checkout::shippingFor($province, $city, $pdo);
            if ((int) ($expectedQuote['subtotal'] ?? -1) !== $subtotal
                || (string) ($expectedQuote['shipping_method'] ?? '') !== $shipping['method']
                || (int) ($expectedQuote['shipping_toman'] ?? -1) !== $shipping['cost']
                || !Checkout::itemSnapshotsMatch($expectedQuote['items'] ?? null, $valid)) {
                throw new OrderQuoteChangedException('Order quote changed after preview.');
            }
            $rawCoupon = $expectedQuote['coupon_code'] ?? '';
            $rawDiscount = $expectedQuote['discount_toman'] ?? 0;
            if (!is_string($rawCoupon) || !is_int($rawDiscount) || $rawDiscount < 0) throw new OrderQuoteChangedException('Order discount quote mismatch.');
            // Legacy callers do not load the coupon model when no coupon is present.
            $expectedCoupon = $rawCoupon === '' ? '' : Coupon::normalizeCode($rawCoupon);
            if ($expectedCoupon === '' && $rawDiscount !== 0) throw new OrderQuoteChangedException('Order discount quote mismatch.');
            $couponId = null; $couponCode = null; $discount = 0;
            if ($expectedCoupon !== '') {
                $evaluated = Coupon::evaluate($pdo, $expectedCoupon, $subtotal, true);
                if (!$evaluated['ok']) throw new DomainException($evaluated['error']);
                if ((int)$evaluated['discount_toman'] !== $rawDiscount) throw new OrderQuoteChangedException('Coupon discount changed after preview.');
                $couponId = (int)$evaluated['coupon']['id']; $couponCode = (string)$evaluated['code']; $discount = (int)$evaluated['discount_toman'];
                $consume = $pdo->prepare('UPDATE coupons SET used_count=used_count+1 WHERE id=:id AND (max_uses IS NULL OR used_count < max_uses)');
                $consume->execute([':id'=>$couponId]);
                if ($consume->rowCount() !== 1) throw new DomainException('ظرفیت استفاده از این کد تخفیف تکمیل شده است.');
            }
            $netSubtotal = $subtotal - $discount;
            if ($netSubtotal > PHP_INT_MAX - $shipping['cost']) throw new RuntimeException('Order amount overflow.');
            $total = $netSubtotal + $shipping['cost'];
            $deduct = $pdo->prepare('UPDATE `products` SET `stock` = `stock` - :qty,
                `inventory_version` = `inventory_version` + 1 WHERE `id` = :id AND `stock` >= :minimum');
            $deductVariant = $pdo->prepare('UPDATE `product_variants` SET `stock` = `stock` - :qty WHERE `id` = :id AND `stock` >= :minimum');
            $touchedProducts = [];
            foreach ($valid as $item) {
                if ($item['variant_id'] !== null) {
                    $deductVariant->execute([':qty' => $item['quantity'], ':minimum' => $item['quantity'], ':id' => $item['variant_id']]);
                    if ($deductVariant->rowCount() !== 1) throw new DomainException('موجودی یکی از محصولات کافی نیست یا تغییر کرده است.');
                    $touchedProducts[$item['product_id']] = true;
                } else {
                    $deduct->execute([':qty' => $item['quantity'], ':minimum' => $item['quantity'], ':id' => $item['product_id']]);
                    if ($deduct->rowCount() !== 1) throw new DomainException('موجودی یکی از محصولات کافی نیست یا تغییر کرده است.');
                }
            }
            foreach (array_keys($touchedProducts) as $productId) ProductVariant::syncProductSummary($pdo, $productId);

            $insertOrder = $pdo->prepare(
                'INSERT INTO `orders` (`order_no`,`user_id`,`status`,`payment_method`,`payment_status`,`stock_state`,
                 `subtotal_toman`,`discount_toman`,`shipping_toman`,`total_toman`,`shipping_method`,
                 `recipient_name`,`recipient_mobile`,`province`,`city`,`address_line`,`postal_code`,`note`)
                 VALUES (:order_no,:user_id,\'awaiting_payment\',\'card_transfer\',:payment_status,\'deducted\',
                 :subtotal,:discount,:shipping,:total,:shipping_method,:recipient_name,:recipient_mobile,
                 :province,:city,:address_line,:postal_code,:note)'
            );
            $orderParams = [
                ':user_id' => $userId,
                ':payment_status' => $receiptFilename !== null ? 'pending' : 'unpaid',
                ':subtotal' => $subtotal,
                ':discount' => $discount,
                ':shipping' => $shipping['cost'],
                ':total' => $total,
                ':shipping_method' => $shipping['method'],
                ':recipient_name' => (string) $address['recipient_name'],
                ':recipient_mobile' => (string) $address['recipient_mobile'],
                ':province' => $province,
                ':city' => $city,
                ':address_line' => (string) $address['address_line'],
                ':postal_code' => $address['postal_code'] !== '' ? (string) $address['postal_code'] : null,
                ':note' => $address['note'] !== '' ? (string) $address['note'] : null,
            ];
            $orderNo = self::insertOrderWithRetry(
                static fn(): string => self::generateOrderNo($pdo),
                static function (string $candidate) use ($insertOrder, $orderParams): void {
                    $insertOrder->execute([':order_no' => $candidate] + $orderParams);
                }
            );
            $orderId = (int) $pdo->lastInsertId();

            $insertItem = $pdo->prepare(
                'INSERT INTO `order_items` (`order_id`,`product_id`,`variant_id`,`product_name`,`variant_label`,`quantity`,`unit_price_toman`,`line_total_toman`)
                 VALUES (:order_id,:product_id,:variant_id,:product_name,:variant_label,:quantity,:unit_price,:line_total)'
            );
            foreach ($valid as $item) {
                $insertItem->execute([
                    ':order_id' => $orderId,
                    ':product_id' => $item['product_id'],
                    ':product_name' => $item['name'],
                    ':variant_id' => $item['variant_id'],
                    ':variant_label' => $item['variant_label'],
                    ':quantity' => $item['quantity'],
                    ':unit_price' => $item['price'],
                    ':line_total' => $item['line_total'],
                ]);
            }

            $insertPayment = $pdo->prepare(
                'INSERT INTO `payments` (`order_id`,`gateway`,`amount_toman`,`status`,`receipt_image`,`ref_id`,`meta_json`)
                 VALUES (:order_id,\'card_transfer\',:amount,:status,:receipt_image,:ref_id,:meta_json)'
            );
            $paymentMeta = ['source' => 'checkout', 'card_number' => $card['card_number'], 'card_owner' => $card['card_owner']];
            if ($receiptFilename !== null) $paymentMeta['receipt_uploaded_at'] = Jalali::tehranNow()->format('c');
            if ($couponId !== null) { $paymentMeta['coupon_id'] = $couponId; $paymentMeta['coupon_code'] = $couponCode; }
            $insertPayment->execute([
                ':order_id' => $orderId,
                ':amount' => $total,
                ':status' => $receiptFilename !== null ? 'pending' : 'initiated',
                ':receipt_image' => $receiptFilename,
                ':ref_id' => $normalizedTracking,
                ':meta_json' => json_encode($paymentMeta, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]);

            $deleteCart = $pdo->prepare('DELETE FROM `cart_items` WHERE `cart_id` = :cart_id');
            $deleteCart->execute([':cart_id' => $cartId]);
            $pdo->commit();
            Cart::invalidateCountCache();
            return ['id' => $orderId, 'order_no' => $orderNo, 'items' => $valid];
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /** @return array<string,mixed>|null */
    public static function findByOrderNoForUser(string $orderNo, int $userId): ?array
    {
        if ($userId < 1 || $orderNo === '' || strlen($orderNo) > 40) {
            return null;
        }
        $pdo = Database::connection();
        if ($pdo === null) {
            throw new RuntimeException('Order storage is unavailable.');
        }
        $stmt = $pdo->prepare('SELECT * FROM `orders` WHERE `order_no` = :order_no AND `user_id` = :user_id LIMIT 1');
        $stmt->execute([':order_no' => $orderNo, ':user_id' => $userId]);
        $order = $stmt->fetch();
        if (!is_array($order)) {
            return null;
        }
        $items = $pdo->prepare(
            'SELECT oi.`product_id`, oi.`variant_id`, oi.`variant_label`, oi.`product_name`, oi.`quantity`, oi.`unit_price_toman`, oi.`line_total_toman`,
                    (SELECT pi.`path` FROM `product_images` pi WHERE pi.`product_id` = oi.`product_id`
                     ORDER BY pi.`sort_order`, pi.`id` LIMIT 1) AS `image`
             FROM `order_items` oi WHERE oi.`order_id` = :order_id ORDER BY oi.`id`'
        );
        $items->execute([':order_id' => (int) $order['id']]);
        $order['items'] = $items->fetchAll();
        self::attachLatestPayment($pdo, $order);
        return $order;
    }

    /** @return array{items:array<int,array<string,mixed>>,page:int,pages:int,total:int} */
    public static function pageForUser(int $userId, int $page): array
    {
        if ($userId < 1) {
            throw new InvalidArgumentException('Invalid customer.');
        }
        $pdo = Database::connection();
        if ($pdo === null) {
            throw new RuntimeException('Order storage is unavailable.');
        }
        $count = $pdo->prepare('SELECT COUNT(*) FROM `orders` WHERE `user_id`=:user_id');
        $count->execute([':user_id' => $userId]);
        $total = max(0, (int) $count->fetchColumn());
        $pages = max(1, (int) ceil($total / 20));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * 20;
        $stmt = $pdo->prepare(
            'SELECT `id`,`order_no`,`status`,`payment_status`,`subtotal_toman`,`discount_toman`,
                    `shipping_toman`,`total_toman`,`shipping_method`,`created_at`
             FROM `orders` WHERE `user_id`=:user_id
             ORDER BY `created_at` DESC, `id` DESC LIMIT 20 OFFSET ' . $offset
        );
        $stmt->execute([':user_id' => $userId]);
        return ['items' => $stmt->fetchAll(), 'page' => $page, 'pages' => $pages, 'total' => $total];
    }

    /** @return array<string,mixed>|null */
    public static function findByIdForUser(int $orderId, int $userId): ?array
    {
        if ($orderId < 1 || $userId < 1) {
            return null;
        }
        $pdo = Database::connection();
        if ($pdo === null) {
            throw new RuntimeException('Order storage is unavailable.');
        }
        $stmt = $pdo->prepare(
            'SELECT `id`,`order_no`,`status`,`payment_status`,`subtotal_toman`,`discount_toman`,
                    `shipping_toman`,`total_toman`,`shipping_method`,`recipient_name`,`recipient_mobile`,
                    `province`,`city`,`address_line`,`postal_code`,`created_at`
             FROM `orders` WHERE `id`=:id AND `user_id`=:user_id LIMIT 1'
        );
        $stmt->execute([':id' => $orderId, ':user_id' => $userId]);
        $order = $stmt->fetch();
        if (!is_array($order)) {
            return null;
        }
        $items = $pdo->prepare(
            'SELECT `product_name`,`variant_id`,`variant_label`,`quantity`,`unit_price_toman`,`line_total_toman`
             FROM `order_items` WHERE `order_id`=:order_id ORDER BY `id`'
        );
        $items->execute([':order_id' => (int) $order['id']]);
        $order['items'] = $items->fetchAll();
        self::attachLatestPayment($pdo, $order);
        return $order;
    }

    private static function attachLatestPayment(PDO $pdo, array &$order): void
    {
        $stmt = $pdo->prepare("SELECT `id`, `status`, `receipt_image`, `ref_id`, `meta_json` FROM `payments` WHERE `order_id`=:id AND `gateway`='card_transfer' ORDER BY `id` DESC LIMIT 1");
        $stmt->execute([':id'=>$order['id']]);
        $payment = $stmt->fetch() ?: [];
        foreach (['id'=>'payment_id', 'status'=>'payment_record_status', 'receipt_image'=>'payment_receipt_image', 'ref_id'=>'payment_ref_id', 'meta_json'=>'payment_meta_json'] as $key=>$alias) $order[$alias] = $payment[$key] ?? null;
    }

    public static function cardDisplayInfo(array $order): array
    {
        $empty = ['ready'=>false, 'card_number'=>'', 'card_owner'=>''];
        if (($order['status'] ?? '') !== 'awaiting_payment' || !in_array($order['payment_status'] ?? '', ['unpaid','rejected'], true)) return $empty;
        $meta = json_decode((string)($order['payment_meta_json'] ?? ''), true);
        if (is_array($meta) && array_key_exists('card_number', $meta)) {
            $number = $meta['card_number']; $owner = $meta['card_owner'] ?? '';
        } else {
            $number = Setting::get('card_number', ''); $owner = Setting::get('card_owner', '');
        }
        return AdminSettings::cardPairConfigured($number, $owner) ? ['ready'=>true, 'card_number'=>$number, 'card_owner'=>$owner] : $empty;
    }

    public static function findByIdForAdmin(int $id): ?array
    {
        $pdo = Database::connection();
        if (!$pdo) throw new RuntimeException('Order storage unavailable.');
        $stmt = $pdo->prepare('SELECT * FROM `orders` WHERE `id`=:id'); $stmt->execute([':id'=>$id]); $order = $stmt->fetch();
        if (!is_array($order)) return null;
        $stmt = $pdo->prepare('SELECT * FROM `order_items` WHERE `order_id`=:id ORDER BY `id`'); $stmt->execute([':id'=>$id]);
        $order['items'] = $stmt->fetchAll(); self::attachLatestPayment($pdo, $order);
        return $order;
    }

    public static function reviewCount(): int
    {
        $pdo = Database::connection(); if (!$pdo) throw new RuntimeException('Order storage unavailable.');
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM `orders` WHERE `status`='awaiting_payment' AND `payment_status`='pending'");
        $stmt->execute(); return (int)$stmt->fetchColumn();
    }

    public static function pageForAdmin(string $filter, string $search, int $page): array
    {
        $pdo = Database::connection(); if (!$pdo) throw new RuntimeException('Order storage unavailable.');
        $filters = ['all'=>'1=1', 'review'=>"o.`status`='awaiting_payment' AND o.`payment_status`='pending'",
            'awaiting_payment'=>"o.`status`='awaiting_payment' AND o.`payment_status` IN ('unpaid','rejected')",
            'processing'=>"o.`status`='processing'", 'shipped'=>"o.`status`='shipped'", 'completed'=>"o.`status`='completed'",
            'cancelled'=>"o.`status` IN ('cancelled','refunded')"];
        $where = $filters[$filter] ?? $filters['all']; $params = [];
        if ($search !== '') {
            $search = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
            $where .= " AND (o.`order_no` LIKE :q1 ESCAPE '!' OR o.`recipient_mobile` LIKE :q2 ESCAPE '!' OR o.`recipient_name` LIKE :q3 ESCAPE '!')";
            $params = [':q1'=>'%'.$search.'%', ':q2'=>'%'.$search.'%', ':q3'=>'%'.$search.'%'];
        }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM `orders` o WHERE ' . $where); $stmt->execute($params);
        $total = (int)$stmt->fetchColumn(); $pages = max(1, (int)ceil($total / 20)); $page = min(max(1,$page),$pages); $offset = ($page-1)*20;
        $stmt = $pdo->prepare("SELECT o.*, (SELECT p.`receipt_image` FROM `payments` p WHERE p.`order_id`=o.`id` AND p.`gateway`='card_transfer' ORDER BY p.`id` DESC LIMIT 1) AS `payment_receipt_image` FROM `orders` o WHERE " . $where . ' ORDER BY o.`created_at` DESC,o.`id` DESC LIMIT 20 OFFSET ' . $offset);
        $stmt->execute($params); return ['items'=>$stmt->fetchAll(), 'page'=>$page, 'pages'=>$pages, 'total'=>$total];
    }

    /** Retry only a MySQL duplicate-key violation of uq_orders_order_no. */
    private static function insertOrderWithRetry(callable $generateOrderNo, callable $insertOrder): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $orderNo = $generateOrderNo();
            try {
                $insertOrder($orderNo);
                return $orderNo;
            } catch (PDOException $exception) {
                if (!self::isOrderNoUniqueViolation($exception)) {
                    throw $exception;
                }
            }
        }
        throw new RuntimeException('Could not insert order after repeated order-number collisions.');
    }

    private static function isOrderNoUniqueViolation(PDOException $exception): bool
    {
        $info = $exception->errorInfo;
        if (!is_array($info) || (string) ($info[0] ?? '') !== '23000' || (int) ($info[1] ?? 0) !== 1062) {
            return false;
        }
        return str_contains((string) ($info[2] ?? ''), 'uq_orders_order_no');
    }

    private static function generateOrderNo(PDO $pdo): string
    {
        $check = $pdo->prepare('SELECT 1 FROM `orders` WHERE `order_no` = :order_no LIMIT 1');
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $orderNo = 'GS-' . Jalali::todayYmd() . '-' . strtoupper(bin2hex(random_bytes(4)));
            $check->execute([':order_no' => $orderNo]);
            if ($check->fetchColumn() === false) {
                return $orderNo;
            }
        }
        throw new RuntimeException('Could not allocate a unique order number.');
    }
}
