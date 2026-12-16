<?php

declare(strict_types=1);

/** Checkout calculations and the single source of truth for card-transfer readiness. */
final class Checkout
{
    public static function salesEnabled(?PDO $currentReadPdo = null): bool
    {
        return ($currentReadPdo === null
            ? Setting::get('sales_enabled', false)
            : Setting::getForUpdate($currentReadPdo, 'sales_enabled', false)) === true;
    }

    /** @return array{ready:bool,card_number:string,card_owner:string,reason:?string} */
    public static function cardTransferReady(?PDO $currentReadPdo = null): array
    {
        $closed = ['ready' => false, 'card_number' => '', 'card_owner' => '', 'reason' => 'sales_closed'];
        if (!self::salesEnabled($currentReadPdo)) return $closed;
        $number = $currentReadPdo === null ? Setting::get('card_number', '') : Setting::getForUpdate($currentReadPdo, 'card_number', '');
        $owner = $currentReadPdo === null ? Setting::get('card_owner', '') : Setting::getForUpdate($currentReadPdo, 'card_owner', '');
        if (!is_string($number) || preg_match('/^[0-9]{16}$/D', $number) !== 1
            || !is_string($owner) || !AdminSettings::cardPairConfigured($number, $owner)) {
            $closed['reason'] = 'card_not_configured';
            return $closed;
        }
        return ['ready' => true, 'card_number' => $number, 'card_owner' => trim($owner), 'reason' => null];
    }

    public static function normalizeTrackingCode(mixed $raw): ?string
    {
        if ($raw === null || $raw === '') return null;
        if (!is_string($raw) || preg_match('//u', $raw) !== 1 || preg_match('/[\x00-\x1F\x7F]/u', $raw) || self::length($raw) > 64) throw new DomainException('شماره پیگیری معتبر نیست.');
        $value = trim(self::normalizeDigits($raw));
        return $value === '' ? null : $value;
    }

    public static function currentShippingPreview(int $userId): ?array
    {
        $preview = $_SESSION['_checkout_shipping_preview'] ?? null;
        if (!is_array($preview) || !is_string($preview['token'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $preview['token'])) return null;
        $address = self::shippingPreviewAddress($preview['token'], $userId);
        $quote = self::shippingPreviewQuote($preview['token'], $userId);
        if ($address === null || $quote === null || $quote['items'] === [] || $quote['subtotal'] < 0 || $quote['shipping_toman'] < 0 || $quote['discount_toman'] > $quote['subtotal'] || !in_array($quote['shipping_method'], ['post', 'ahvaz_courier'], true)) return null;
        foreach (['recipient_name','recipient_mobile','province','city','postal_code','address_line','note'] as $field) if (!isset($address[$field]) || !is_string($address[$field])) return null;
        return ['user_id' => $userId, 'token' => $preview['token'], 'address' => $address, 'quote' => $quote];
    }

    /** Store a validated address snapshot in the server-side session for the confirmation step. */
    public static function rememberShippingPreview(int $userId, array $address, array $quote): string
    {
        if ($userId < 1 || !is_array($quote['items'] ?? null) || $quote['items'] === []) {
            throw new InvalidArgumentException('Invalid checkout customer or item quote.');
        }
        $couponCode = $quote['coupon_code'] ?? '';
        $discount = $quote['discount_toman'] ?? 0;
        if (!is_string($couponCode) || !is_int($discount) || $discount < 0) throw new InvalidArgumentException('Invalid coupon quote.');
        $items = self::cartItemSnapshot($quote['items']);
        $token = bin2hex(random_bytes(32));
        $_SESSION['_checkout_shipping_preview'] = [
            'user_id' => $userId,
            'token' => $token,
            'address' => $address,
            'quote' => [
                'subtotal' => (int) ($quote['subtotal'] ?? 0),
                'shipping_method' => (string) ($quote['shipping_method'] ?? ''),
                'shipping_toman' => (int) ($quote['shipping_toman'] ?? -1),
                'coupon_code' => $couponCode,
                'discount_toman' => $discount,
                'items' => $items,
            ],
        ];
        return $token;
    }

    /** @return array<string,string>|null */
    public static function shippingPreviewAddress(mixed $token, int $userId): ?array
    {
        $preview = self::shippingPreview($token, $userId);
        if ($preview === null || !is_array($preview['address'] ?? null)) {
            return null;
        }
        foreach ($preview['address'] as $value) {
            if (!is_string($value)) {
                return null;
            }
        }
        return $preview['address'];
    }

    /** @return array{subtotal:int,shipping_method:string,shipping_toman:int,items:array<int,array{product_id:int,quantity:int,unit_price_toman:int}>}|null */
    public static function shippingPreviewQuote(mixed $token, int $userId): ?array
    {
        $preview = self::shippingPreview($token, $userId);
        $quote = $preview['quote'] ?? null;
        if (!is_array($quote) || !is_int($quote['subtotal'] ?? null)
            || !is_string($quote['shipping_method'] ?? null) || !is_int($quote['shipping_toman'] ?? null)
            || !is_array($quote['items'] ?? null)) {
            return null;
        }
        $quote['coupon_code'] = $quote['coupon_code'] ?? '';
        $quote['discount_toman'] = $quote['discount_toman'] ?? 0;
        if (!is_string($quote['coupon_code']) || !is_int($quote['discount_toman']) || $quote['discount_toman'] < 0) return null;
        try {
            $quote['items'] = self::cartItemSnapshot($quote['items']);
        } catch (Throwable) {
            return null;
        }
        return $quote;
    }

    /** Clear the quote while optionally returning its address for the editable form. */
    public static function clearShippingPreview(int $userId): ?array
    {
        $preview = $_SESSION['_checkout_shipping_preview'] ?? null;
        unset($_SESSION['_checkout_shipping_preview']);
        if (!is_array($preview) || (int) ($preview['user_id'] ?? 0) !== $userId) {
            return null;
        }
        $address = is_array($preview['address'] ?? null) ? $preview['address'] : null;
        if ($address === null) {
            return null;
        }
        foreach ($address as $value) {
            if (!is_string($value)) {
                return null;
            }
        }
        return $address;
    }

    /** @return array<string,mixed>|null */
    private static function shippingPreview(mixed $token, int $userId): ?array
    {
        $preview = $_SESSION['_checkout_shipping_preview'] ?? null;
        if ($userId < 1 || !is_string($token) || !is_array($preview)
            || (int) ($preview['user_id'] ?? 0) !== $userId || !is_string($preview['token'] ?? null)
            || !hash_equals($preview['token'], $token)) {
            return null;
        }
        return $preview;
    }

    /** @return array{method:string,cost:int,label:string} */
    public static function shippingFor(string $province, string $city, ?PDO $currentReadPdo = null): array
    {
        $province = trim(preg_replace('/^استان\s*/u', '', $province) ?? $province);
        $city = trim($city);
        $ahvaz = $province === 'خوزستان' && $city === 'اهواز';
        $key = $ahvaz ? 'shipping_ahvaz_cost' : 'shipping_post_cost';
        $default = $ahvaz
            ? (int) config('shipping.ahvaz_cost', 100000)
            : (int) config('shipping.post_cost', 195000);
        $raw = $currentReadPdo === null
            ? Setting::get($key, $default)
            : Setting::getForUpdate($currentReadPdo, $key, $default);
        if (!is_int($raw) && !(is_string($raw) && preg_match('/^[0-9]+$/D', $raw) === 1)) {
            throw new RuntimeException('Invalid shipping configuration.');
        }
        $cost = (int) $raw;
        if ($cost < 0 || $cost > 1000000000) {
            throw new RuntimeException('Invalid shipping configuration.');
        }
        return [
            'method' => $ahvaz ? 'ahvaz_courier' : 'post',
            'cost' => $cost,
            'label' => $ahvaz ? 'پیک اهواز' : 'پست',
        ];
    }

    /** Canonical, sorted identity/quantity/unit-price snapshot for purchasable cart lines. */
    public static function cartItemSnapshot(array $items): array
    {
        $snapshot = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException('Invalid cart item snapshot.');
            }
            $productId = filter_var($item['product_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $variantRaw = $item['variant_id'] ?? 0;
            $variantId = (is_int($variantRaw) || (is_string($variantRaw) && ctype_digit($variantRaw)))
                ? filter_var($variantRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) : false;
            $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            // Cart::items() carries both its stale saved cart price and the current catalog price.
            // For preview rows, current_price is authoritative; persisted snapshots and locked order rows use unit_price_toman.
            $unitPrice = filter_var(
                $item['current_price'] ?? $item['unit_price_toman'] ?? $item['price'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 0]]
            );
            if ($productId === false || $variantId === false || $quantity === false || $unitPrice === false) {
                throw new InvalidArgumentException('Invalid cart item snapshot.');
            }
            $snapshot[] = [
                'product_id' => (int) $productId,
                'variant_id' => (int) $variantId,
                'quantity' => (int) $quantity,
                'unit_price_toman' => (int) $unitPrice,
            ];
        }
        usort($snapshot, static fn(array $left, array $right): int =>
            [$left['product_id'], $left['variant_id'], $left['quantity'], $left['unit_price_toman']]
            <=> [$right['product_id'], $right['variant_id'], $right['quantity'], $right['unit_price_toman']]
        );
        return $snapshot;
    }

    public static function itemSnapshotsMatch(mixed $expected, array $actual): bool
    {
        if (!is_array($expected)) {
            return false;
        }
        try {
            return self::cartItemSnapshot($expected) === self::cartItemSnapshot($actual);
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array{subtotal:int,items:array<int,array<string,mixed>>,warnings:array<int,string>} */
    public static function cartSummary(): array
    {
        $items = Cart::items();
        $purchasable = [];
        $warnings = [];
        $subtotal = 0;
        foreach ($items as $item) {
            $quantity = (int) ($item['quantity'] ?? 0);
            $stock = (int) ($item['stock'] ?? 0);
            $active = (int) ($item['product_is_active'] ?? 0) === 1
                && (int) ($item['category_is_active'] ?? 0) === 1;
            if (!$active || (array_key_exists('is_catalog_visible', $item) && !$item['is_catalog_visible']) || $stock < 1 || $quantity < 1 || $quantity > $stock || empty($item['catalog_product_id'])) {
                $warnings[] = (string) ($item['name'] ?? 'یک محصول') . ' در حال حاضر قابل سفارش نیست.';
                continue;
            }
            $price = (int) ($item['current_price'] ?? 0);
            if ($price < 0 || $quantity > intdiv(PHP_INT_MAX, max(1, $price))) {
                throw new RuntimeException('Invalid cart amount.');
            }
            $item['current_price'] = $price;
            $item['line_total'] = $price * $quantity;
            $subtotal += $item['line_total'];
            $purchasable[] = $item;
        }
        return ['subtotal' => $subtotal, 'items' => $purchasable, 'warnings' => $warnings];
    }

    public static function normalizeDigits(string $value): string
    {
        return strtr($value, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }

    public static function normalizeMobile(string $value): ?string
    {
        $mobile = trim(self::normalizeDigits($value));
        $mobile = preg_replace('/[\s\-()]+/u', '', $mobile) ?? '';
        if (str_starts_with($mobile, '+98')) {
            $mobile = '0' . substr($mobile, 3);
        } elseif (str_starts_with($mobile, '0098')) {
            $mobile = '0' . substr($mobile, 4);
        } elseif (str_starts_with($mobile, '98') && strlen($mobile) === 12) {
            $mobile = '0' . substr($mobile, 2);
        }
        return preg_match('/^09[0-9]{9}$/D', $mobile) === 1 ? $mobile : null;
    }

    public static function length(string $value): int
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($value, 'UTF-8');
        }
        $length = preg_match_all('/./us', $value, $matches);
        return $length === false ? strlen($value) : $length;
    }

}
