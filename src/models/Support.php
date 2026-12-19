<?php

declare(strict_types=1);

/** Validated public contact channels for the support floating action button. */
final class Support
{
    /** @return array<int, array{key:string,label:string,href:string,icon:string}> */
    public static function channels(): array
    {
        $channels = [];
        $phone = self::normalizePhone(self::settingText('support_phone'));
        if ($phone !== null) {
            $channels[] = [
                'key' => 'phone',
                'label' => 'تماس تلفنی',
                'href' => 'tel:' . $phone,
                'icon' => 'phone.svg',
            ];
        }

        $whatsapp = self::normalizeWhatsApp(self::settingText('support_whatsapp'));
        if ($whatsapp !== null) {
            $channels[] = [
                'key' => 'whatsapp',
                'label' => 'واتساپ',
                'href' => $whatsapp,
                'icon' => 'whatsapp.svg',
            ];
        }

        $instagram = self::normalizeInstagram(self::settingText('support_instagram_url'));
        if ($instagram !== null) {
            $channels[] = [
                'key' => 'instagram',
                'label' => 'اینستاگرام',
                'href' => $instagram,
                'icon' => 'instagram.svg',
            ];
        }
        return $channels;
    }

    public static function visible(): bool
    {
        $enabled = self::settingBool(setting('support_fab_enabled', true));
        return $enabled && self::channels() !== [];
    }

    /** Persian/Arabic digits become Latin digits; telephone links accept only digits and a leading plus. */
    public static function normalizePhone(string $value): ?string
    {
        $value = trim(self::latinDigits($value));
        if ($value === '' || strlen($value) > 20 || preg_match('/^\+?[0-9]{1,19}$/D', $value) !== 1) {
            return null;
        }
        return $value;
    }

    /** Return a canonical wa.me URL, never a user-supplied URL. */
    public static function normalizeWhatsApp(string $value): ?string
    {
        $value = trim(self::latinDigits($value));
        if ($value === '' || self::characterLength($value) > 200) {
            return null;
        }

        if (preg_match('#^https?://#i', $value) === 1) {
            $parts = parse_url($value);
            if (!is_array($parts) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])) {
                return null;
            }
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = strtolower((string) ($parts['host'] ?? ''));
            if (!in_array($scheme, ['http', 'https'], true) || !in_array($host, ['wa.me', 'api.whatsapp.com'], true)) {
                return null;
            }

            if ($host === 'wa.me') {
                $path = trim(rawurldecode((string) ($parts['path'] ?? '')), '/');
                if ($path === '' || preg_match('/^[+0-9().\s-]+$/u', $path) !== 1) {
                    return null;
                }
                return self::whatsAppUrlFromNumber($path);
            }

            if (rtrim((string) ($parts['path'] ?? ''), '/') !== '/send') {
                return null;
            }
            $query = [];
            parse_str((string) ($parts['query'] ?? ''), $query);
            $phone = $query['phone'] ?? null;
            if (!is_string($phone) && !is_numeric($phone)) {
                return null;
            }
            return self::whatsAppUrlFromNumber((string) $phone);
        }

        if (preg_match('/^[+0-9().\s-]+$/u', $value) !== 1) {
            return null;
        }
        return self::whatsAppUrlFromNumber($value);
    }

    /** Validate externally supplied map links before rendering or saving. */
    public static function validMapUrl(string $value): bool
    {
        if ($value === '' || preg_match('/[\x00-\x20\x7f]/', $value) || filter_var($value, FILTER_VALIDATE_URL) === false) return false;
        $parts = parse_url($value);
        return is_array($parts) && in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)
            && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']);
    }

    /** Validate a maker website URL before saving or rendering it. */
    public static function normalizeWebsite(string $value): ?string
    {
        return self::characterLength($value) <= 300 && self::validMapUrl($value) ? $value : null;
    }

    /** Only Telegram profile usernames are accepted; return a canonical HTTPS URL. */
    public static function normalizeTelegram(string $value): ?string
    {
        $value = trim($value);
        if ($value === '' || strlen($value) > 200) return null;
        if (preg_match('#^https?://#i', $value) === 1) {
            $parts = parse_url($value);
            if (!is_array($parts) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['query']) || isset($parts['fragment']) || strtolower((string)($parts['host'] ?? '')) !== 't.me') return null;
            $value = trim((string)($parts['path'] ?? ''), '/');
        } elseif (str_starts_with($value, '@')) {
            $value = substr($value, 1);
        }
        if (preg_match('/^[A-Za-z0-9_]{5,32}$/D', $value) !== 1) return null;
        return 'https://t.me/' . $value;
    }

    /** Return a canonical Instagram profile URL. */
    public static function normalizeInstagram(string $value): ?string
    {
        $value = trim(self::latinDigits($value));
        if ($value === '' || self::characterLength($value) > 200) {
            return null;
        }

        if (preg_match('#^https?://#i', $value) === 1) {
            $parts = parse_url($value);
            if (!is_array($parts) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])) {
                return null;
            }
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = strtolower((string) ($parts['host'] ?? ''));
            if (!in_array($scheme, ['http', 'https'], true) || !in_array($host, ['instagram.com', 'www.instagram.com'], true)) {
                return null;
            }
            $path = trim(rawurldecode((string) ($parts['path'] ?? '')), '/');
            if ($path === '' || str_contains($path, '/')) {
                return null;
            }
            $value = $path;
        }

        if (str_starts_with($value, '@')) {
            $value = substr($value, 1);
        }
        if (preg_match('/^[A-Za-z0-9._]{1,30}$/D', $value) !== 1) {
            return null;
        }
        return 'https://instagram.com/' . $value . '/';
    }

    private static function whatsAppUrlFromNumber(string $value): ?string
    {
        $value = trim(self::latinDigits($value));
        if ($value === '' || preg_match('/^[+0-9().\s-]+$/u', $value) !== 1) {
            return null;
        }
        $digits = preg_replace('/[^0-9]/', '', $value) ?? '';
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            $digits = '98' . substr($digits, 1);
        } elseif (str_starts_with($digits, '9') && !str_starts_with($digits, '98')) {
            $digits = '98' . $digits;
        }
        if (strlen($digits) < 7 || strlen($digits) > 15) {
            return null;
        }
        return 'https://wa.me/' . $digits;
    }

    private static function settingText(string $key): string
    {
        $value = setting($key, '');
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private static function settingBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return $value !== 0;
        }
        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
        }
        return false;
    }

    private static function latinDigits(string $value): string
    {
        return strtr($value, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }

    private static function characterLength(string $value): int
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($value, 'UTF-8');
        }
        $count = preg_match_all('/./us', $value, $matches);
        return $count === false ? strlen($value) : $count;
    }
}
