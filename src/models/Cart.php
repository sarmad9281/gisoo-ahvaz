<?php

declare(strict_types=1);

/** Guest/customer carts persisted in carts + cart_items. */
final class Cart
{
    /** @var array<string, int> Per-request item-count cache keyed by current cart identity. */
    private static array $countCache = [];

    /** @var array<string, array<int, int>> Per-request product-id => quantity map cache. */
    private static array $quantitiesCache = [];

    public static function currentKey(): string
    {
        $userId = self::currentUserId();
        return $userId !== null ? 'user:' . $userId : 'guest:' . session_id();
    }

    /** Current guest-cart key, including a server-side fallback after a rotation DB failure. */
    public static function guestSessionIdForCurrent(): string
    {
        $sessionId = session_id();
        if (self::currentUserId() !== null) {
            return $sessionId;
        }
        $fallback = $_SESSION['_guest_cart_session_id'] ?? null;
        return is_string($fallback) && $fallback !== '' && strlen($fallback) <= 128
            ? $fallback
            : $sessionId;
    }

    /**
     * Move a guest cart to the new PHP session ID after session fixation protection.
     * Failure is non-destructive: callers keep the old key in server-side session state
     * so the cart remains resolvable and can be retried by a later rotation.
     */
    public static function rebindGuestSession(string $previousSessionId, string $newSessionId): bool
    {
        if (self::currentUserId() !== null || $previousSessionId === '' || $newSessionId === ''
            || strlen($previousSessionId) > 128 || strlen($newSessionId) > 128) {
            return self::currentUserId() !== null;
        }
        if (hash_equals($previousSessionId, $newSessionId)) {
            return true;
        }
        try {
            $pdo = Database::connection();
            if ($pdo === null) {
                return false;
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'UPDATE `carts` SET `session_id` = :new_session_id
                 WHERE `session_id` = :old_session_id AND `user_id` IS NULL'
            );
            $stmt->execute([
                ':new_session_id' => $newSessionId,
                ':old_session_id' => $previousSessionId,
            ]);
            $pdo->commit();
            self::invalidateCountCache();
            return true;
        } catch (Throwable $exception) {
            if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Guest cart session rebind failed (' . get_class($exception) . ').');
            return false;
        }
    }

    /** Rotate the PHP session ID and preserve the guest-cart database key without weakening fixation protection. */
    public static function regenerateSessionIdPreservingGuestCart(): bool
    {
        $isCustomer = self::currentUserId() !== null;
        $previousCartSessionId = self::guestSessionIdForCurrent();
        if (!session_regenerate_id(true)) {
            return false;
        }
        if ($isCustomer) {
            // Customer carts are keyed by user_id; preserve any pending guest-cart fallback
            // until customer login/logout flow can merge or resolve it.
            return true;
        }
        if (self::rebindGuestSession($previousCartSessionId, session_id())) {
            unset($_SESSION['_guest_cart_session_id']);
        } elseif ($previousCartSessionId !== '') {
            // The old session ID is no longer valid; this is only an internal cart lookup alias.
            $_SESSION['_guest_cart_session_id'] = $previousCartSessionId;
        }
        return true;
    }

    /** @return array<string, mixed>|null */
    public static function resolveCart(bool $create = false): ?array
    {
        $pdo = Database::connection();
        if ($pdo === null) {
            return null;
        }
        $userId = self::currentUserId();
        if ($userId !== null) self::retryPendingGuestCartMerges($userId);
        $sessionId = self::guestSessionIdForCurrent();
        if ($sessionId === '') {
            return null;
        }
        $currentSessionId = session_id();
        $cart = self::findCart($pdo, $userId, $sessionId);
        if ($userId === null && $sessionId !== $currentSessionId) {
            // A failed/ambiguous COMMIT may have moved the row despite an error response.
            // Check the new key too before creating or returning an empty cart.
            if ($cart === null) {
                $cart = self::findCart($pdo, null, $currentSessionId);
            }
            if ($cart !== null) {
                return $cart;
            }
            self::clearGuestSessionAlias($sessionId);
            $sessionId = $currentSessionId;
        }
        if ($cart !== null || !$create) {
            return $cart;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO `carts` (`user_id`, `session_id`) VALUES (:user_id, :session_id)
             ON DUPLICATE KEY UPDATE `id` = LAST_INSERT_ID(`id`)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':session_id' => $sessionId,
        ]);
        $cartId = (int) $pdo->lastInsertId();
        if ($cartId > 0) {
            $byId = $pdo->prepare('SELECT `id`, `user_id`, `session_id` FROM `carts` WHERE `id` = :id LIMIT 1');
            $byId->execute([':id' => $cartId]);
            $row = $byId->fetch();
            if (is_array($row)) {
                return $row;
            }
        }
        return self::findCart($pdo, $userId, $sessionId);
    }

    /** @return array<int, array<string, mixed>> */
    public static function items(): array
    {
        $pdo = Database::connection();
        if ($pdo === null) {
            return [];
        }
        $cart = self::resolveCart(false);
        if ($cart === null) {
            return [];
        }

        $stmt = $pdo->prepare(
            'SELECT ci.`id` AS `item_id`, ci.`cart_id`, ci.`product_id`, ci.`variant_id`, ci.`quantity`, ci.`unit_price_toman`,
                    pv.`id` AS `variant_found`, pv.`option_name` AS `variant_option_name`, pv.`label` AS `variant_option_label`,
                    pv.`stock` AS `variant_stock`, pv.`price_toman` AS `variant_price`, pv.`sale_price_toman` AS `variant_sale`, pv.`is_active` AS `variant_active`,
                    EXISTS(SELECT 1 FROM `product_variants` av WHERE av.`product_id` = ci.`product_id` AND av.`is_active` = 1) AS `has_active_variants`,
                    p.`id` AS `catalog_product_id`, p.`slug`, p.`name`, p.`brand`, p.`price_toman`,
                    p.`sale_price_toman`, p.`stock`, p.`is_active` AS `product_is_active`,
                    c.`is_active` AS `category_is_active`, c.`slug` AS `category_slug`, c.`name` AS `category_name`,
                    (SELECT pi.`path` FROM `product_images` pi WHERE pi.`product_id` = p.`id`
                     ORDER BY pi.`sort_order` ASC, pi.`id` ASC LIMIT 1) AS `image`
             FROM `cart_items` ci
             LEFT JOIN `products` p ON p.`id` = ci.`product_id`
             LEFT JOIN `product_variants` pv ON pv.`id` = ci.`variant_id` AND pv.`product_id` = ci.`product_id`
             LEFT JOIN `categories` c ON c.`id` = p.`category_id`
             WHERE ci.`cart_id` = :cart_id
             ORDER BY ci.`created_at` DESC, ci.`id` DESC'
        );
        $stmt->execute([':cart_id' => (int) $cart['id']]);
        $items = $stmt->fetchAll();
        foreach ($items as &$item) {
            $item['quantity'] = (int) $item['quantity'];
            $item['stock'] = (int) ($item['stock'] ?? 0);
            $item['product_is_active'] = (int) ($item['product_is_active'] ?? 0);
            $item['category_is_active'] = (int) ($item['category_is_active'] ?? 0);
            $item['is_catalog_visible'] = isset($item['catalog_product_id'])
                && $item['product_is_active'] === 1 && $item['category_is_active'] === 1;
            $item['variant_id'] = $item['variant_id'] === null ? null : (int) $item['variant_id'];
            $item['variant_label'] = null;
            if ($item['variant_id'] !== null) {
                $item['is_catalog_visible'] = $item['is_catalog_visible'] && $item['variant_found'] !== null && (int) $item['variant_active'] === 1;
                $item['stock'] = (int) ($item['variant_stock'] ?? 0);
                if ($item['variant_found'] !== null) {
                    $item['variant_label'] = trim((string) $item['variant_option_name']) . ': ' . trim((string) $item['variant_option_label']);
                    $item['price_toman'] = $item['variant_price'];
                    $item['sale_price_toman'] = $item['variant_sale'];
                }
            } elseif ((int) $item['has_active_variants'] === 1) {
                $item['is_catalog_visible'] = false;
            }
            $item['current_price'] = $item['is_catalog_visible'] ? final_price($item) : 0;
            if (!$item['is_catalog_visible'] || empty($item['image'])) {
                $item['image'] = 'icons/3d/sparkle.svg';
            }
        }
        unset($item);
        return $items;
    }

    /** Quantity sum (not row count), cached once per current cart per request. */
    public static function count(): int
    {
        return self::countForCurrentKey();
    }

    /** @return array<int, int> Map of product_id => quantity for the current cart, cached per request. */
    public static function quantitiesForCurrentKey(): array
    {
        $key = self::currentKey();
        if (array_key_exists($key, self::$quantitiesCache)) {
            return self::$quantitiesCache[$key];
        }
        try {
            $pdo = Database::connection();
            if ($pdo === null) {
                self::$countCache[$key] = 0;
                return self::$quantitiesCache[$key] = [];
            }
            $cart = self::resolveCart(false);
            if ($cart === null) {
                self::$countCache[$key] = 0;
                return self::$quantitiesCache[$key] = [];
            }
            $stmt = $pdo->prepare('SELECT `product_id`, `variant_key`, `quantity` FROM `cart_items` WHERE `cart_id` = :cart_id');
            $stmt->execute([':cart_id' => (int) $cart['id']]);
            $map = [];
            $total = 0;
            foreach ($stmt->fetchAll() as $row) {
                $pid = (int) ($row['product_id'] ?? 0);
                $qty = max(0, (int) ($row['quantity'] ?? 0));
                if ($pid > 0 && $qty > 0) {
                    if ((int) $row['variant_key'] === 0) $map[$pid] = $qty;
                    $total += $qty;
                }
            }
            self::$countCache[$key] = $total;
            return self::$quantitiesCache[$key] = $map;
        } catch (Throwable $exception) {
            error_log('Cart quantities lookup failed: ' . get_class($exception));
            return self::$quantitiesCache[$key] = [];
        }
    }

    public static function quantityForProduct(int $productId): int
    {
        if ($productId < 1) {
            return 0;
        }
        $map = self::quantitiesForCurrentKey();
        return $map[$productId] ?? 0;
    }

    /** @return array<int,int> Variant ID to quantity in the current cart. */
    public static function variantQuantitiesForProduct(int $productId): array
    {
        if ($productId < 1) return [];
        $pdo = Database::connection();
        if ($pdo === null || ($cart = self::resolveCart(false)) === null) return [];
        $stmt = $pdo->prepare('SELECT variant_id, quantity FROM cart_items WHERE cart_id = ? AND product_id = ? AND variant_id IS NOT NULL');
        $stmt->execute([(int) $cart['id'], $productId]);
        $result = [];
        foreach ($stmt->fetchAll() as $row) $result[(int) $row['variant_id']] = (int) $row['quantity'];
        return $result;
    }

    public static function quantityForProductVariant(int $productId, ?int $variantId = null): int
    {
        if ($variantId === null || $variantId < 1) return self::quantityForProduct($productId);
        return self::variantQuantitiesForProduct($productId)[$variantId] ?? 0;
    }

    public static function countForCurrentKey(): int
    {
        $key = self::currentKey();
        if (array_key_exists($key, self::$countCache)) {
            return self::$countCache[$key];
        }
        try {
            $pdo = Database::connection();
            if ($pdo === null) {
                return self::$countCache[$key] = 0;
            }
            $cart = self::resolveCart(false);
            if ($cart === null) {
                return self::$countCache[$key] = 0;
            }
            $stmt = $pdo->prepare('SELECT COALESCE(SUM(`quantity`), 0) FROM `cart_items` WHERE `cart_id` = :cart_id');
            $stmt->execute([':cart_id' => (int) $cart['id']]);
            return self::$countCache[$key] = max(0, (int) $stmt->fetchColumn());
        } catch (Throwable $exception) {
            error_log('Cart count lookup failed: ' . get_class($exception));
            return self::$countCache[$key] = 0;
        }
    }

    /** @return array{ok:bool,quantity:int,limited:bool,stock:int,message:?string} */
    public static function add(int $productId, int $quantity = 1, ?int $variantId = null): array
    {
        $variantId = $variantId !== null && $variantId > 0 ? $variantId : null;
        $variantKey = $variantId ?? 0;
        if ($productId < 1 || $quantity < 1 || $quantity > 99) {
            return self::result(false, 0, false, 0, 'اطلاعات محصول یا تعداد معتبر نیست.') + ['variant_id' => $variantKey];
        }
        $pdo = Database::connection();
        if ($pdo === null) {
            return self::result(false, 0, false, 0, 'سبد خرید موقتاً در دسترس نیست. لطفاً کمی بعد دوباره تلاش کنید.') + ['variant_id' => $variantKey];
        }
        if (session_id() === '') {
            return self::result(false, 0, false, 0, 'نشست خرید برقرار نیست. صفحه را تازه‌سازی و دوباره تلاش کنید.') + ['variant_id' => $variantKey];
        }

        $pdo->beginTransaction();
        try {
            $cart = self::resolveCart(true);
            if ($cart === null) {
                $pdo->rollBack();
                return self::result(false, 0, false, 0, 'سبد خرید موقتاً در دسترس نیست. لطفاً کمی بعد دوباره تلاش کنید.') + ['variant_id' => $variantKey];
            }
            self::lockCart($pdo, (int) $cart['id']);
            $product = self::lockActiveProduct($pdo, $productId);
            if ($product === null) {
                $pdo->rollBack();
                return self::result(false, 0, false, 0, 'محصول در دسترس نیست.') + ['variant_id' => $variantKey];
            }
            $selected = self::lockVariantSelection($pdo, $productId, $variantId);
            if (isset($selected['error'])) {
                $pdo->rollBack();
                return self::result(false, 0, false, 0, $selected['error']) + ['variant_id' => $variantKey];
            }
            if ($variantId !== null) $product = $selected;
            $stock = (int) $product['stock'];
            if ($stock <= 0) {
                $pdo->rollBack();
                return self::result(false, 0, false, 0, 'این محصول فعلاً ناموجود است.') + ['variant_id' => $variantKey];
            }

            $existing = self::findItemForUpdate($pdo, (int) $cart['id'], $productId, $variantKey);
            if ($existing === null) {
                $rows = self::rowCount($pdo, (int) $cart['id']);
                if ($rows >= 50) {
                    $pdo->rollBack();
                    return self::result(false, 0, false, $stock, 'سبد خرید پر است؛ برای افزودن کالای تازه ابتدا یک قلم را حذف کنید.') + ['variant_id' => $variantKey];
                }
            }
            $currentQuantity = (int) ($existing['quantity'] ?? 0);
            $nextQuantity = min($currentQuantity + $quantity, $stock);
            $limited = $currentQuantity + $quantity > $stock;
            $unitPrice = final_price($product);
            $stmt = $pdo->prepare(
                'INSERT INTO `cart_items` (`cart_id`, `product_id`, `variant_id`, `variant_key`, `quantity`, `unit_price_toman`)
                 VALUES (:cart_id, :product_id, :variant_id, :variant_key, :quantity, :unit_price)
                 ON DUPLICATE KEY UPDATE
                   `quantity` = LEAST(`quantity` + VALUES(`quantity`), :stock),
                   `unit_price_toman` = VALUES(`unit_price_toman`)'
            );
            $stmt->execute([
                ':cart_id' => (int) $cart['id'],
                ':product_id' => $productId,
                ':variant_id' => $variantId,
                ':variant_key' => $variantKey,
                ':quantity' => min($quantity, $stock),
                ':unit_price' => $unitPrice,
                ':stock' => $stock,
            ]);
            self::touchCart($pdo, (int) $cart['id']);
            $pdo->commit();
            self::invalidateCountCache();
            $message = $limited
                ? 'حداکثر ' . fa_num($stock) . ' عدد از این محصول موجود است؛ تعداد به ' . fa_num($nextQuantity) . ' اصلاح شد.'
                : 'محصول به سبد خرید اضافه شد.';
            return self::result(true, $nextQuantity, $limited, $stock, $message) + ['variant_id' => $variantKey];
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Set the exact quantity for a product in the current cart (0 removes the line).
     *
     * @return array{ok:bool,quantity:int,limited:bool,stock:int,message:?string}
     */
    public static function setProductQuantity(int $productId, int $quantity, ?int $variantId = null): array
    {
        $variantId = $variantId !== null && $variantId > 0 ? $variantId : null;
        $variantKey = $variantId ?? 0;
        if ($productId < 1 || $quantity < 0 || $quantity > 99) {
            return self::result(false, 0, false, 0, 'اطلاعات محصول یا تعداد معتبر نیست.') + ['variant_id' => $variantKey];
        }
        $pdo = Database::connection();
        if ($pdo === null) {
            return self::result(false, 0, false, 0, 'سبد خرید موقتاً در دسترس نیست. لطفاً کمی بعد دوباره تلاش کنید.') + ['variant_id' => $variantKey];
        }
        if (session_id() === '') {
            return self::result(false, 0, false, 0, 'نشست خرید برقرار نیست. صفحه را تازه‌سازی و دوباره تلاش کنید.') + ['variant_id' => $variantKey];
        }

        if ($quantity === 0) {
            $pdo->beginTransaction();
            try {
                $cart = self::resolveCart(false);
                if ($cart === null) {
                    $pdo->commit();
                    return self::result(true, 0, false, 0, 'محصول از سبد خرید حذف شد.') + ['variant_id' => $variantKey];
                }
                self::lockCart($pdo, (int) $cart['id']);
                $stmt = $pdo->prepare('DELETE FROM `cart_items` WHERE `cart_id` = :cart_id AND `product_id` = :product_id AND `variant_key` = :variant_key');
                $stmt->execute([':cart_id' => (int) $cart['id'], ':product_id' => $productId, ':variant_key' => $variantKey]);
                if ($stmt->rowCount() > 0) {
                    self::touchCart($pdo, (int) $cart['id']);
                }
                $pdo->commit();
                self::invalidateCountCache();
                return self::result(true, 0, false, 0, 'محصول از سبد خرید حذف شد.') + ['variant_id' => $variantKey];
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
        }

        $pdo->beginTransaction();
        try {
            $cart = self::resolveCart(true);
            if ($cart === null) {
                $pdo->rollBack();
                return self::result(false, 0, false, 0, 'سبد خرید موقتاً در دسترس نیست. لطفاً کمی بعد دوباره تلاش کنید.') + ['variant_id' => $variantKey];
            }
            self::lockCart($pdo, (int) $cart['id']);
            $existing = self::findItemForUpdate($pdo, (int) $cart['id'], $productId, $variantKey);
            $currentQuantity = (int) ($existing['quantity'] ?? 0);
            $product = self::lockActiveProduct($pdo, $productId);
            if ($product === null) {
                $pdo->rollBack();
                return self::result(false, $currentQuantity, false, 0, 'محصول در دسترس نیست.') + ['variant_id' => $variantKey];
            }
            $selected = self::lockVariantSelection($pdo, $productId, $variantId);
            if (isset($selected['error'])) {
                $pdo->rollBack();
                return self::result(false, 0, false, 0, $selected['error']) + ['variant_id' => $variantKey];
            }
            if ($variantId !== null) $product = $selected;
            $stock = (int) $product['stock'];
            if ($stock <= 0) {
                $pdo->rollBack();
                return self::result(false, $currentQuantity, false, 0, 'این محصول فعلاً ناموجود است.') + ['variant_id' => $variantKey];
            }
            if ($existing === null && self::rowCount($pdo, (int) $cart['id']) >= 50) {
                $pdo->rollBack();
                return self::result(false, 0, false, $stock, 'سبد خرید پر است؛ برای افزودن کالای تازه ابتدا یک قلم را حذف کنید.') + ['variant_id' => $variantKey];
            }

            $nextQuantity = min($quantity, $stock);
            $limited = $quantity > $stock;
            $unitPrice = final_price($product);
            if ($existing !== null) {
                $update = $pdo->prepare(
                    'UPDATE `cart_items` SET `quantity` = :quantity, `unit_price_toman` = :unit_price
                     WHERE `id` = :item_id AND `cart_id` = :cart_id'
                );
                $update->execute([
                    ':quantity' => $nextQuantity,
                    ':unit_price' => $unitPrice,
                    ':item_id' => (int) $existing['id'],
                    ':cart_id' => (int) $cart['id'],
                ]);
            } else {
                $insert = $pdo->prepare(
                    'INSERT INTO `cart_items` (`cart_id`, `product_id`, `variant_id`, `variant_key`, `quantity`, `unit_price_toman`)
                     VALUES (:cart_id, :product_id, :variant_id, :variant_key, :quantity, :unit_price)
                     ON DUPLICATE KEY UPDATE `quantity` = VALUES(`quantity`), `unit_price_toman` = VALUES(`unit_price_toman`)'
                );
                $insert->execute([
                    ':cart_id' => (int) $cart['id'],
                    ':product_id' => $productId,
                    ':variant_id' => $variantId,
                    ':variant_key' => $variantKey,
                    ':quantity' => $nextQuantity,
                    ':unit_price' => $unitPrice,
                ]);
            }
            self::touchCart($pdo, (int) $cart['id']);
            $pdo->commit();
            self::invalidateCountCache();
            if ($limited) {
                $message = 'حداکثر ' . fa_num($stock) . ' عدد از این محصول موجود است؛ تعداد به ' . fa_num($nextQuantity) . ' اصلاح شد.';
            } elseif ($existing === null) {
                $message = 'محصول به سبد خرید اضافه شد.';
            } else {
                $message = 'تعداد کالا به‌روزرسانی شد.';
            }
            return self::result(true, $nextQuantity, $limited, $stock, $message) + ['variant_id' => $variantKey];
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /** @return array{ok:bool,quantity:int,limited:bool,stock:int,message:?string} */
    public static function updateQuantity(int $itemId, int $quantity): array
    {
        if ($itemId < 1 || $quantity < 1 || $quantity > 99) {
            return self::result(false, 0, false, 0, 'شناسه قلم یا تعداد معتبر نیست.');
        }
        $pdo = Database::connection();
        if ($pdo === null) {
            return self::result(false, 0, false, 0, 'سبد خرید موقتاً در دسترس نیست. لطفاً کمی بعد دوباره تلاش کنید.');
        }
        if (session_id() === '') {
            return self::result(false, 0, false, 0, 'نشست خرید برقرار نیست. صفحه را تازه‌سازی و دوباره تلاش کنید.');
        }

        $pdo->beginTransaction();
        try {
            $cart = self::resolveCart(false);
            if ($cart === null) {
                $pdo->rollBack();
                return self::result(false, 0, false, 0, 'این قلم در سبد فعلی پیدا نشد.');
            }
            self::lockCart($pdo, (int) $cart['id']);
            $stmt = $pdo->prepare(
                'SELECT ci.`id`, ci.`quantity`, ci.`variant_id`, p.`stock`, p.`is_active`, c.`is_active` AS `category_is_active`, p.`price_toman`, p.`sale_price_toman`,
                        pv.`id` AS `variant_found`, pv.`stock` AS `variant_stock`, pv.`price_toman` AS `variant_price`, pv.`sale_price_toman` AS `variant_sale`, pv.`is_active` AS `variant_active`,
                        EXISTS(SELECT 1 FROM product_variants av WHERE av.product_id=ci.product_id AND av.is_active=1) AS has_active_variants
                 FROM `cart_items` ci JOIN `products` p ON p.`id` = ci.`product_id`
                 JOIN `categories` c ON c.`id` = p.`category_id`
                 LEFT JOIN `product_variants` pv ON pv.`id` = ci.`variant_id` AND pv.`product_id` = ci.`product_id`
                 WHERE ci.`id` = :item_id AND ci.`cart_id` = :cart_id LIMIT 1 FOR UPDATE'
            );
            $stmt->execute([':item_id' => $itemId, ':cart_id' => (int) $cart['id']]);
            $row = $stmt->fetch();
            if (!is_array($row)) {
                $pdo->rollBack();
                return self::result(false, 0, false, 0, 'این قلم در سبد فعلی پیدا نشد.');
            }
            if ($row['variant_id'] !== null && $row['variant_found'] !== null) {
                $row['stock'] = $row['variant_stock'];
                $row['price_toman'] = $row['variant_price'];
                $row['sale_price_toman'] = $row['variant_sale'];
            }
            if ((int) $row['is_active'] !== 1 || (int) $row['category_is_active'] !== 1
                || ($row['variant_id'] !== null && ($row['variant_found'] === null || (int) $row['variant_active'] !== 1))
                || ($row['variant_id'] === null && (int) $row['has_active_variants'] === 1)) {
                $pdo->rollBack();
                return self::result(false, (int) $row['quantity'], false, (int) $row['stock'], 'این قلم فعلاً پنهان/غیرفعال است؛ تعداد آن تغییر نکرد. برای حذف، دکمه حذف را بزنید.');
            }
            $stock = (int) $row['stock'];
            if ($stock <= 0) {
                $pdo->rollBack();
                return self::result(false, (int) $row['quantity'], false, 0, 'این محصول فعلاً ناموجود است؛ آن را از سبد حذف کنید.');
            }
            $nextQuantity = min($quantity, $stock);
            $limited = $quantity > $stock;
            $unitPrice = final_price($row);
            $update = $pdo->prepare(
                'UPDATE `cart_items` SET `quantity` = :quantity, `unit_price_toman` = :unit_price
                 WHERE `id` = :item_id AND `cart_id` = :cart_id'
            );
            $update->execute([
                ':quantity' => $nextQuantity,
                ':unit_price' => $unitPrice,
                ':item_id' => $itemId,
                ':cart_id' => (int) $cart['id'],
            ]);
            self::touchCart($pdo, (int) $cart['id']);
            $pdo->commit();
            self::invalidateCountCache();
            $message = $limited
                ? 'حداکثر ' . fa_num($stock) . ' عدد از این محصول موجود است؛ تعداد به ' . fa_num($nextQuantity) . ' اصلاح شد.'
                : 'تعداد کالا به‌روزرسانی شد.';
            return self::result(true, $nextQuantity, $limited, $stock, $message);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function remove(int $itemId): bool
    {
        if ($itemId < 1 || session_id() === '') {
            return false;
        }
        $pdo = Database::connection();
        if ($pdo === null) {
            return false;
        }
        $cart = self::resolveCart(false);
        if ($cart === null) {
            return false;
        }
        $stmt = $pdo->prepare('DELETE FROM `cart_items` WHERE `id` = :item_id AND `cart_id` = :cart_id');
        $stmt->execute([':item_id' => $itemId, ':cart_id' => (int) $cart['id']]);
        if ($stmt->rowCount() > 0) {
            self::touchCart($pdo, (int) $cart['id']);
            self::invalidateCountCache();
            return true;
        }
        return false;
    }

    public static function clear(): void
    {
        if (session_id() === '') {
            return;
        }
        $pdo = Database::connection();
        if ($pdo === null) {
            return;
        }
        $cart = self::resolveCart(false);
        if ($cart === null) {
            return;
        }
        $stmt = $pdo->prepare('DELETE FROM `cart_items` WHERE `cart_id` = :cart_id');
        $stmt->execute([':cart_id' => (int) $cart['id']]);
        if ($stmt->rowCount() > 0) {
            self::touchCart($pdo, (int) $cart['id']);
        }
        self::invalidateCountCache();
    }

    /** Merge guest carts without dropping unavailable items; failed source IDs remain retryable in session. */
    public static function mergeGuestInto(
        int $userId,
        ?string $guestSessionId,
        ?string $alternateGuestSessionId = null
    ): bool {
        if ($userId < 1) return false;
        $sessionIds = array_values(array_unique(array_filter(
            [$guestSessionId, $alternateGuestSessionId],
            static fn (mixed $id): bool => is_string($id) && $id !== '' && strlen($id) <= 128
        )));
        if ($sessionIds === []) return true;

        $pending = is_array($_SESSION['_pending_guest_cart_session_ids'] ?? null)
            ? $_SESSION['_pending_guest_cart_session_ids'] : [];
        $allMerged = true;
        foreach ($sessionIds as $sessionId) {
            $ok = self::mergeOneGuestCart($userId, $sessionId);
            if ($ok) {
                $pending = array_values(array_filter($pending, static fn ($id): bool => !is_string($id) || !hash_equals($id, $sessionId)));
            } else {
                $allMerged = false;
                if (!in_array($sessionId, $pending, true)) $pending[] = $sessionId;
            }
        }
        if ($pending !== []) {
            $_SESSION['_pending_guest_cart_session_ids'] = array_slice($pending, 0, 4);
            $_SESSION['_pending_guest_cart_merge_notice'] = 'ورود انجام شد، اما ادغام بخشی از سبد مهمان موقتاً ناموفق بود. اقلام حذف نشده‌اند و برای تلاش دوباره نگه داشته شده‌اند.';
        } else {
            unset($_SESSION['_pending_guest_cart_session_ids'], $_SESSION['_pending_guest_cart_merge_notice']);
        }
        return $allMerged && $pending === [];
    }

    /** Retry previous merge failures before serving the authenticated cart. */
    private static function retryPendingGuestCartMerges(int $userId): void
    {
        $pending = $_SESSION['_pending_guest_cart_session_ids'] ?? null;
        if (!is_array($pending) || $pending === []) return;
        // Use the same transaction path for each alias, without recursively resolving the cart.
        $remaining = [];
        foreach ($pending as $sessionId) {
            if (!is_string($sessionId) || $sessionId === '' || strlen($sessionId) > 128) continue;
            if (!self::mergeOneGuestCart($userId, $sessionId)) $remaining[] = $sessionId;
        }
        if ($remaining !== []) {
            $_SESSION['_pending_guest_cart_session_ids'] = array_values(array_unique($remaining));
        } else {
            unset($_SESSION['_pending_guest_cart_session_ids'], $_SESSION['_pending_guest_cart_merge_notice']);
        }
    }

    private static function mergeOneGuestCart(int $userId, string $guestSessionId): bool
    {
        if ($guestSessionId === session_id()) $guestSessionId = self::guestSessionIdForCurrent();
        $pdo = Database::connection();
        if ($pdo === null) return false;
        try {
            $pdo->beginTransaction();
            $guestStmt = $pdo->prepare(
                'SELECT `id` FROM `carts` WHERE `session_id`=:session_id AND `user_id` IS NULL LIMIT 1 FOR UPDATE'
            );
            $guestStmt->execute([':session_id'=>$guestSessionId]);
            $guestCart = $guestStmt->fetch();
            if (!is_array($guestCart)) {
                $pdo->commit();
                self::clearGuestSessionAlias($guestSessionId);
                return true;
            }
            $guestCartId = (int)$guestCart['id'];
            $userCart = self::findUserCartForUpdate($pdo, $userId);
            if ($userCart === null) {
                try {
                    $assign = $pdo->prepare('UPDATE `carts` SET `user_id`=:user_id WHERE `id`=:cart_id AND `user_id` IS NULL');
                    $assign->execute([':user_id'=>$userId, ':cart_id'=>$guestCartId]);
                    // Older session-rotation tests construct a minimal pre-variant cart schema.
                    $column = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='cart_items' AND COLUMN_NAME='variant_id'");
                    if ((int) $column->fetchColumn() > 0) {
                        $cap = $pdo->prepare('UPDATE cart_items ci JOIN product_variants pv ON pv.id=ci.variant_id AND pv.product_id=ci.product_id SET ci.quantity=LEAST(ci.quantity, GREATEST(pv.stock, 1)) WHERE ci.cart_id=? AND pv.is_active=1');
                        $cap->execute([$guestCartId]);
                    }
                    $pdo->commit();
                    self::invalidateCountCache();
                    self::clearGuestSessionAlias($guestSessionId);
                    return true;
                } catch (PDOException $exception) {
                    if ((string)$exception->getCode() !== '23000') throw $exception;
                    $userCart = self::findUserCartForUpdate($pdo, $userId);
                    if ($userCart === null) throw $exception;
                }
            }
            self::lockCart($pdo, (int)$userCart['id']);
            self::mergeCartItems($pdo, (int)$userCart['id'], $guestCartId);
            self::touchCart($pdo, (int)$userCart['id']);
            $delete = $pdo->prepare('DELETE FROM `carts` WHERE `id`=:cart_id AND `user_id` IS NULL');
            $delete->execute([':cart_id'=>$guestCartId]);
            $pdo->commit();
            self::invalidateCountCache();
            self::clearGuestSessionAlias($guestSessionId);
            return true;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Guest cart merge failed (' . get_class($exception) . ').');
            return false;
        }
    }

    /** Prune at most 50 guest carts older than 30 days; this is intentionally best-effort. */
    public static function pruneStaleGuestCarts(): void
    {
        try {
            if (random_int(1, 100) !== 1) {
                return;
            }
            $pdo = Database::connection();
            if ($pdo === null) {
                return;
            }
            $stmt = $pdo->prepare(
                'DELETE FROM `carts` WHERE `user_id` IS NULL
                 AND `updated_at` < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 30 DAY)
                 ORDER BY `updated_at` ASC LIMIT 50'
            );
            $stmt->execute();
        } catch (Throwable $exception) {
            error_log('Stale guest cart pruning failed: ' . get_class($exception));
        }
    }

    public static function invalidateCountCache(): void
    {
        self::$countCache = [];
        self::$quantitiesCache = [];
    }

    /** @return array<string, mixed>|null */
    private static function findCart(PDO $pdo, ?int $userId, string $sessionId): ?array
    {
        if ($userId !== null) {
            $stmt = $pdo->prepare('SELECT `id`, `user_id`, `session_id` FROM `carts` WHERE `user_id` = :user_id LIMIT 1');
            $stmt->execute([':user_id' => $userId]);
        } else {
            if ($sessionId === '') {
                return null;
            }
            $stmt = $pdo->prepare('SELECT `id`, `user_id`, `session_id` FROM `carts` WHERE `session_id` = :session_id AND `user_id` IS NULL LIMIT 1');
            $stmt->execute([':session_id' => $sessionId]);
        }
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    private static function currentUserId(): ?int
    {
        $rawUserId = $_SESSION['user_id'] ?? null;
        if (!is_scalar($rawUserId)) {
            return null;
        }
        $userId = filter_var((string) $rawUserId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $userId === false ? null : (int) $userId;
    }

    private static function lockCart(PDO $pdo, int $cartId): void
    {
        $stmt = $pdo->prepare('SELECT `id` FROM `carts` WHERE `id` = :id FOR UPDATE');
        $stmt->execute([':id' => $cartId]);
        $stmt->fetchColumn();
    }

    private static function touchCart(PDO $pdo, int $cartId): void
    {
        $stmt = $pdo->prepare('UPDATE `carts` SET `updated_at` = CURRENT_TIMESTAMP WHERE `id` = :cart_id');
        $stmt->execute([':cart_id' => $cartId]);
    }

    /** @return array<string, mixed>|null */
    private static function lockActiveProduct(PDO $pdo, int $productId): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT p.`id`, p.`price_toman`, p.`sale_price_toman`, p.`stock`, p.`is_active`
             FROM `products` p JOIN `categories` c ON c.`id`=p.`category_id` WHERE p.`id` = :product_id AND p.`is_active` = 1 AND c.`is_active`=1 LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([':product_id' => $productId]);
        $product = $stmt->fetch();
        return is_array($product) ? $product : null;
    }

    /** The product row is already locked by the caller. */
    private static function lockVariantSelection(PDO $pdo, int $productId, ?int $variantId): array
    {
        $stmt = $pdo->prepare('SELECT id, price_toman, sale_price_toman, stock FROM product_variants WHERE product_id = ? AND is_active = 1 ORDER BY id FOR UPDATE');
        $stmt->execute([$productId]);
        $variants = $stmt->fetchAll();
        if ($variantId === null) return $variants ? ['error' => 'لطفاً ابتدا رنگ یا گزینه محصول را انتخاب کنید.'] : [];
        foreach ($variants as $variant) if ((int) $variant['id'] === $variantId) return $variant;
        return ['error' => 'گزینه انتخاب‌شده برای این محصول معتبر نیست.'];
    }

    /** @return array<string, mixed>|null */
    private static function findItemForUpdate(PDO $pdo, int $cartId, int $productId, int $variantKey = 0): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT `id`, `quantity` FROM `cart_items`
             WHERE `cart_id` = :cart_id AND `product_id` = :product_id AND `variant_key` = :variant_key LIMIT 1 FOR UPDATE'
        );
        $stmt->execute([':cart_id' => $cartId, ':product_id' => $productId, ':variant_key' => $variantKey]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    private static function rowCount(PDO $pdo, int $cartId): int
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM `cart_items` WHERE `cart_id` = :cart_id');
        $stmt->execute([':cart_id' => $cartId]);
        return (int) $stmt->fetchColumn();
    }

    /** @return array<string, mixed>|null */
    private static function findUserCartForUpdate(PDO $pdo, int $userId): ?array
    {
        $stmt = $pdo->prepare('SELECT `id` FROM `carts` WHERE `user_id` = :user_id LIMIT 1 FOR UPDATE');
        $stmt->execute([':user_id' => $userId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    private static function clearGuestSessionAlias(string $sessionId): void
    {
        $alias = $_SESSION['_guest_cart_session_id'] ?? null;
        if (is_string($alias) && $alias !== '' && hash_equals($alias, $sessionId)) {
            unset($_SESSION['_guest_cart_session_id']);
        }
    }

    private static function mergeCartItems(PDO $pdo, int $targetCartId, int $guestCartId): void
    {
        $stmt = $pdo->prepare(
            'SELECT ci.`product_id`, ci.`variant_id`, ci.`variant_key`, ci.`quantity`, ci.`unit_price_toman`,
                    pv.`id` AS `variant_found`, pv.`stock` AS `variant_stock`, pv.`price_toman` AS `variant_price`, pv.`sale_price_toman` AS `variant_sale`, pv.`is_active` AS `variant_active`,
                    p.`price_toman`, p.`sale_price_toman`, p.`stock`, p.`is_active`, c.`is_active` AS `category_is_active`
             FROM `cart_items` ci
             JOIN `products` p ON p.`id` = ci.`product_id`
             JOIN `categories` c ON c.`id` = p.`category_id`
             LEFT JOIN `product_variants` pv ON pv.`id` = ci.`variant_id` AND pv.`product_id` = ci.`product_id`
             WHERE ci.`cart_id` = :guest_cart_id ORDER BY ci.`id` ASC FOR UPDATE'
        );
        $stmt->execute([':guest_cart_id' => $guestCartId]);
        $guestItems = $stmt->fetchAll();
        $maxQuantity = 4_294_967_295;

        foreach ($guestItems as $guestItem) {
            $productId = (int) $guestItem['product_id'];
            $existing = self::findItemForUpdate($pdo, $targetCartId, $productId, (int) $guestItem['variant_key']);
            $guestQuantity = (int) $guestItem['quantity'];
            $currentQuantity = (int) ($existing['quantity'] ?? 0);
            $quantity = $currentQuantity + $guestQuantity;
            if ($quantity < 1 || $quantity > $maxQuantity) {
                // Abort the whole transaction; the guest source cart remains intact.
                throw new RuntimeException('Merged cart quantity exceeds the database-supported range.');
            }
            $isVisible = (int) $guestItem['is_active'] === 1 && (int) $guestItem['category_is_active'] === 1;
            if ($guestItem['variant_id'] !== null) {
                $isVisible = $isVisible && $guestItem['variant_found'] !== null && (int) $guestItem['variant_active'] === 1;
                if ($isVisible) {
                    $guestItem['price_toman'] = $guestItem['variant_price'];
                    $guestItem['sale_price_toman'] = $guestItem['variant_sale'];
                    $quantity = min($quantity, max(1, (int) $guestItem['variant_stock']));
                }
            }
            $price = $isVisible ? final_price($guestItem) : (int) $guestItem['unit_price_toman'];
            if ($existing !== null) {
                $update = $pdo->prepare(
                    'UPDATE `cart_items` SET `quantity` = :quantity, `unit_price_toman` = :unit_price
                     WHERE `id` = :item_id AND `cart_id` = :cart_id'
                );
                $update->execute([
                    ':quantity' => $quantity,
                    ':unit_price' => max(0, $price),
                    ':item_id' => (int) $existing['id'],
                    ':cart_id' => $targetCartId,
                ]);
            } else {
                $insert = $pdo->prepare(
                    'INSERT INTO `cart_items` (`cart_id`, `product_id`, `variant_id`, `variant_key`, `quantity`, `unit_price_toman`)
                     VALUES (:cart_id, :product_id, :variant_id, :variant_key, :quantity, :unit_price)'
                );
                $insert->execute([
                    ':cart_id' => $targetCartId,
                    ':product_id' => $productId,
                    ':variant_id' => $guestItem['variant_id'],
                    ':variant_key' => (int) $guestItem['variant_key'],
                    ':quantity' => $quantity,
                    ':unit_price' => max(0, $price),
                ]);
            }
        }
    }

    /** @return array{ok:bool,quantity:int,limited:bool,stock:int,message:?string} */
    private static function result(bool $ok, int $quantity, bool $limited, int $stock, ?string $message): array
    {
        return [
            'ok' => $ok,
            'quantity' => $quantity,
            'limited' => $limited,
            'stock' => $stock,
            'message' => $message,
        ];
    }
}
