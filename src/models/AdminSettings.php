<?php

declare(strict_types=1);

final class AdminSettingsValidationException extends RuntimeException
{
    /** @param array<string,string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Invalid admin settings input.');
    }
}

final class AdminSettingsCardChangeBlockedException extends DomainException
{
    public function __construct()
    {
        parent::__construct('تغییر یا پاک‌کردن شماره کارت و نام صاحب آن تا زمانی که سفارش کارت‌به‌کارت ثبت‌شده وجود دارد مجاز نیست. هزینه‌های ارسال را می‌توانید جداگانه ذخیره کنید.');
    }
}

/** Transactional storage for the four settings approved in Phase 4A. */
final class AdminSettings
{
    private const KEYS = ['card_number', 'card_owner', 'shipping_ahvaz_cost', 'shipping_post_cost'];
    public const MAX_SHIPPING_COST = 1000000000;

    /** @return array{card_number:mixed,card_owner:mixed,shipping_ahvaz_cost:mixed,shipping_post_cost:mixed} */
    public static function current(): array
    {
        return self::read(self::pdo(), false);
    }

    /** @param array<string,mixed> $input
     *  @return array{card_number:string,card_owner:string,shipping_ahvaz_cost:int,shipping_post_cost:int}
     */
    public static function save(array $input): array
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            // All supported card changes and order creations serialize on this row first.
            SettingsOrderLock::acquire($pdo);
            $current = self::read($pdo, true);
            [$next, $errors] = self::validate($input, $current);
            if ($errors !== []) {
                throw new AdminSettingsValidationException($errors);
            }

            $cardChanged = self::canonicalCard($current['card_number']) !== self::canonicalCard($next['card_number'])
                || self::scalarText($current['card_owner']) !== $next['card_owner'];
            if ($cardChanged && self::hasCardTransferOrder($pdo)) {
                throw new AdminSettingsCardChangeBlockedException();
            }

            foreach (self::KEYS as $key) {
                Setting::set($key, $next[$key]);
            }
            $pdo->commit();
            return $next;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    public static function cardPairConfigured(mixed $cardNumber, mixed $cardOwner): bool
    {
        return preg_match('/^[0-9]{16}$/D', self::cardDigits($cardNumber)) === 1
            && self::validOwner(self::scalarText($cardOwner));
    }

    public static function maskedCard(mixed $value): string
    {
        $digits = self::cardDigits($value);
        if ($digits === '') {
            return 'ثبت نشده';
        }
        if (preg_match('/^[0-9]{16}$/D', $digits) !== 1) {
            return 'مقدار ذخیره‌شده نیاز به اصلاح دارد';
        }
        return '•••• •••• •••• ' . substr($digits, -4);
    }

    /** @param array<string,mixed> $input @param array<string,mixed> $current
     * @return array{0:array{card_number:string,card_owner:string,shipping_ahvaz_cost:int,shipping_post_cost:int},1:array<string,string>}
     */
    private static function validate(array $input, array $current): array
    {
        $errors = [];
        $action = $input['card_action'] ?? null;
        if (!is_string($action) || !in_array($action, ['keep', 'replace'], true)) {
            $errors['card_action'] = 'حفظ اطلاعات فعلی یا جایگزینی/پاک‌کردن هر دو مقدار کارت را انتخاب کنید.';
            $action = 'keep';
        }

        if ($action === 'keep') {
            $cardNumber = self::scalarText($current['card_number']);
            $owner = self::scalarText($current['card_owner']);
        } else {
            $rawNumber = $input['card_number'] ?? null;
            $rawOwner = $input['card_owner'] ?? null;
            if (!is_string($rawNumber) || strlen($rawNumber) > 64 || !self::validText($rawNumber)) {
                $errors['card_number'] = 'شماره کارت معتبر نیست.';
                $cardNumber = '';
            } else {
                $cardNumber = self::cardDigits($rawNumber);
                if ($cardNumber !== '' && preg_match('/^[0-9]{16}$/D', $cardNumber) !== 1) {
                    $errors['card_number'] = 'شماره کارت باید پس از نرمال‌سازی دقیقاً ۱۶ رقم باشد.';
                }
            }
            $owner = is_string($rawOwner) ? trim($rawOwner) : '';
            if (!is_string($rawOwner) || !self::validText($owner)) {
                $errors['card_owner'] = 'نام صاحب کارت معتبر نیست.';
            } elseif ($owner !== '' && !self::validOwner($owner)) {
                $errors['card_owner'] = 'نام صاحب کارت باید بین ۲ تا ۱۲۰ نویسه معتبر باشد.';
            }
            if (($cardNumber === '') !== ($owner === '')) {
                $errors['card_pair'] = 'برای ذخیره کارت، شماره و نام هر دو لازم‌اند؛ برای پاک‌کردن هر دو فیلد را خالی بگذارید.';
            }
        }

        $ahvaz = self::postedCost($input['shipping_ahvaz_cost'] ?? null);
        if ($ahvaz === null) {
            $errors['shipping_ahvaz_cost'] = 'هزینه پیک اهواز باید عدد صحیح نامنفی حداکثر ۱٬۰۰۰٬۰۰۰٬۰۰۰ تومان باشد.';
            $ahvaz = 0;
        }
        $post = self::postedCost($input['shipping_post_cost'] ?? null);
        if ($post === null) {
            $errors['shipping_post_cost'] = 'هزینه پست باید عدد صحیح نامنفی حداکثر ۱٬۰۰۰٬۰۰۰٬۰۰۰ تومان باشد.';
            $post = 0;
        }

        return [[
            'card_number' => $cardNumber,
            'card_owner' => $owner,
            'shipping_ahvaz_cost' => $ahvaz,
            'shipping_post_cost' => $post,
        ], $errors];
    }

    private static function postedCost(mixed $value): ?int
    {
        if (!is_string($value) || strlen($value) > 20 || !self::validText($value)) {
            return null;
        }
        $digits = self::normalizeDigits(trim($value));
        if (preg_match('/^[0-9]{1,10}$/D', $digits) !== 1) {
            return null;
        }
        $cost = (int) $digits;
        return $cost <= self::MAX_SHIPPING_COST ? $cost : null;
    }

    /** Current/locking read, serialized after the mutex; catches all historical statuses. */
    private static function hasCardTransferOrder(PDO $pdo): bool
    {
        $stmt = $pdo->query(
            "SELECT `id` FROM `orders` WHERE `payment_method` = 'card_transfer' ORDER BY `id` ASC LIMIT 1 FOR UPDATE"
        );
        return $stmt->fetchColumn() !== false;
    }

    /** @return array{card_number:mixed,card_owner:mixed,shipping_ahvaz_cost:mixed,shipping_post_cost:mixed} */
    private static function read(PDO $pdo, bool $forUpdate): array
    {
        $placeholders = [];
        $params = [];
        foreach (self::KEYS as $index => $key) {
            $holder = ':key_' . $index;
            $placeholders[] = $holder;
            $params[$holder] = $key;
        }
        $sql = 'SELECT `key`,`value_json` FROM `settings` WHERE `key` IN (' . implode(',', $placeholders) . ') ORDER BY `key`';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $values = [
            'card_number' => '',
            'card_owner' => '',
            'shipping_ahvaz_cost' => config('shipping.ahvaz_cost', 100000),
            'shipping_post_cost' => config('shipping.post_cost', 195000),
        ];
        foreach ($stmt->fetchAll() as $row) {
            $key = (string) ($row['key'] ?? '');
            if (!in_array($key, self::KEYS, true)) {
                continue;
            }
            $values[$key] = json_decode((string) $row['value_json'], true, 512, JSON_THROW_ON_ERROR);
        }
        return $values;
    }

    private static function canonicalCard(mixed $value): string
    {
        $text = self::scalarText($value);
        $digits = self::cardDigits($text);
        return preg_match('/^[0-9]{16}$/D', $digits) === 1 ? $digits : $text;
    }

    private static function cardDigits(mixed $value): string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return '';
        }
        $digits = self::normalizeDigits(trim((string) $value));
        return preg_replace('/[\s\p{Z}\-]+/u', '', $digits) ?? '';
    }

    private static function normalizeDigits(string $value): string
    {
        return strtr($value, [
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        ]);
    }

    private static function scalarText(mixed $value): string
    {
        return is_string($value) || is_numeric($value) ? trim((string) $value) : '';
    }

    private static function validText(string $value): bool
    {
        return preg_match('//u', $value) === 1 && preg_match('/[\x00-\x1F\x7F]/u', $value) !== 1;
    }

    private static function validOwner(string $value): bool
    {
        return self::validText($value) && Checkout::length($value) >= 2 && Checkout::length($value) <= 120;
    }

    private static function pdo(): PDO
    {
        $pdo = Database::connection();
        if ($pdo === null) {
            throw new RuntimeException('Admin settings require a database connection.');
        }
        return $pdo;
    }
}
