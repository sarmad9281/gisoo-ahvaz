<?php

declare(strict_types=1);

/** Owner-only site lock and dashboard. */
final class OwnerController
{
    public function login(): void
    {
        $flash = flash_get();
        $configured = $this->ownerConfig();
        $this->renderOwnerPage('login', [
            'title' => 'ورود مالک | گیسو بیوتی',
            'configured' => $configured !== null,
            'notice' => $flash['message'] ?? null,
        ]);
    }

    public function authenticate(): void
    {
        if (!csrf_verify()) {
            http_response_code(419);
            $this->renderOwnerPage('login', ['title' => 'ورود مالک | گیسو بیوتی', 'configured' => $this->ownerConfig() !== null, 'notice' => 'درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.']);
            return;
        }

        $owner = $this->ownerConfig();
        if ($owner === null) {
            $this->renderOwnerPage('login', ['title' => 'ورود مالک | گیسو بیوتی', 'configured' => false, 'notice' => null], 503);
            return;
        }

        $username = (string) ($_POST['username'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $validUser = hash_equals($owner['username'], $username);
        $validPassword = $owner['password_hash'] !== ''
            ? password_verify($password, $owner['password_hash'])
            : ($owner['password'] !== '' && hash_equals($owner['password'], $password));

        if (!$validUser || !$validPassword) {
            $this->renderOwnerPage('login', ['title' => 'ورود مالک | گیسو بیوتی', 'configured' => true, 'notice' => 'نام کاربری یا گذرواژه نادرست است.'], 401);
            return;
        }

        session_regenerate_id(true);
        $_SESSION['owner_authenticated'] = true;
        $_SESSION['owner_username'] = $owner['username'];
        $_SESSION['owner_last_activity'] = time();
        redirect('/malek');
    }

    public function logout(): void
    {
        if (!csrf_verify()) {
            http_response_code(419);
            echo 'درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.';
            return;
        }
        unset($_SESSION['owner_authenticated'], $_SESSION['owner_username'], $_SESSION['owner_last_activity']);
        session_regenerate_id(true);
        flash_set('success', 'با موفقیت خارج شدید.');
        redirect('/malek/login');
    }

    public function dashboard(): void
    {
        $flash = flash_get();
        $this->renderOwnerPage('dashboard', [
            'title' => 'پنل مالک | گیسو بیوتی',
            'locked' => (bool) setting('site_lock_enabled', false),
            'message' => (string) setting('site_lock_message', 'فروشگاه گیسو بیوتی در حال به‌روزرسانی است. به‌زودی بازمی‌گردیم.'),
            'notice' => $flash['message'] ?? null,
            'supportPhone' => $this->settingText('support_phone'),
            'supportWhatsApp' => $this->settingText('support_whatsapp'),
            'supportInstagram' => $this->settingText('support_instagram_url'),
            'supportEnabled' => $this->supportEnabledSetting(),
            'footerSettings' => $this->footerSettings(),
            'supportError' => null,
            'snapshot' => $this->systemSnapshot(),
            'ownerUsername' => (string) ($_SESSION['owner_username'] ?? 'مالک'),
        ]);
    }

    public function updateLock(): void
    {
        if (!csrf_verify()) {
            http_response_code(419);
            echo 'درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.';
            return;
        }
        $locked = isset($_POST['site_lock_enabled']) && $_POST['site_lock_enabled'] === '1';
        $message = trim((string) ($_POST['site_lock_message'] ?? ''));
        if ($message === '') {
            $message = 'فروشگاه گیسو بیوتی در حال به‌روزرسانی است. به‌زودی بازمی‌گردیم.';
        }
        if (strlen($message) > 4000) {
            http_response_code(422);
            echo 'پیام طولانی‌تر از حد مجاز است.';
            return;
        }
        try {
            $pdo = Database::connection();
            if ($pdo === null) {
                throw new RuntimeException('Database connection is required to save site-lock settings.');
            }
            $pdo->beginTransaction();
            try {
                Setting::set('site_lock_enabled', $locked);
                Setting::set('site_lock_message', $message);
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
        } catch (RuntimeException $exception) {
            error_log('Owner site-lock settings could not be saved: ' . $exception->getMessage());
            http_response_code(503);
            echo 'برای ذخیره تنظیمات، اتصال پایدار به دیتابیس لازم است.';
            return;
        }
        flash_set('success', $locked ? 'قفل سایت فعال شد.' : 'قفل سایت غیرفعال شد.');
        redirect('/malek');
    }

    public function updateSupport(): void
    {
        if (!csrf_verify()) {
            http_response_code(419);
            echo 'درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.';
            return;
        }

        $phone = $this->postedText('support_phone');
        $whatsapp = $this->postedText('support_whatsapp');
        $instagram = $this->postedText('support_instagram_url');
        $footerSettings = $this->footerSettings();
        foreach ($footerSettings as $key => $previous) {
            if (array_key_exists($key, $_POST)) $footerSettings[$key] = $this->postedText($key);
        }
        $enabledValue = $_POST['support_fab_enabled'] ?? null;
        $enabled = is_scalar($enabledValue) && (string) $enabledValue === '1';
        $errors = [];

        if ($phone === null) {
            $phone = '';
            $errors[] = 'شماره تلفن معتبر نیست.';
        } elseif ($this->characterLength($phone) > 20) {
            $errors[] = 'شماره تلفن حداکثر می‌تواند ۲۰ نویسه باشد.';
        } elseif ($phone !== '' && Support::normalizePhone($phone) === null) {
            $errors[] = 'شماره تلفن معتبر نیست.';
        }

        if ($whatsapp === null) {
            $whatsapp = '';
            $errors[] = 'شماره واتساپ معتبر نیست.';
        } elseif ($this->characterLength($whatsapp) > 200) {
            $errors[] = 'شماره واتساپ حداکثر می‌تواند ۲۰۰ نویسه باشد.';
        } elseif ($whatsapp !== '' && Support::normalizeWhatsApp($whatsapp) === null) {
            $errors[] = 'شماره واتساپ معتبر نیست.';
        }

        if ($instagram === null) {
            $instagram = '';
            $errors[] = 'آدرس اینستاگرام معتبر نیست.';
        } elseif ($this->characterLength($instagram) > 200) {
            $errors[] = 'آدرس اینستاگرام حداکثر می‌تواند ۲۰۰ نویسه باشد.';
        } elseif ($instagram !== '' && Support::normalizeInstagram($instagram) === null) {
            $errors[] = 'آدرس اینستاگرام معتبر نیست.';
        }

        foreach ($footerSettings as $key => $value) {
            $limit = match ($key) { 'footer_slogan', 'footer_copyright' => 80, 'footer_trust' => 120, 'footer_tagline' => 160, 'shop_address' => 220, 'shop_map_url', 'maker_website' => 300, 'shop_about' => 400, 'footer_enamad_visible' => 1, default => 200 };
            if ($value === null || preg_match('//u', $value) !== 1 || $this->characterLength($value) > $limit) {
                $errors[] = 'متن یا نشانی تنظیمات فوتر معتبر نیست.';
                continue;
            }
            $valid = match ($key) {
                'shop_map_url' => $value === '' || Support::validMapUrl($value),
                'footer_enamad_visible' => in_array($value, ['', '0', '1'], true),
                'maker_telegram' => $value === '' || Support::normalizeTelegram($value) !== null,
                'maker_whatsapp' => $value === '' || Support::normalizeWhatsApp($value) !== null,
                'maker_instagram' => $value === '' || Support::normalizeInstagram($value) !== null,
                'maker_website' => $value === '' || Support::normalizeWebsite($value) !== null,
                default => true,
            };
            if (!$valid) $errors[] = 'نشانی یا مقدار تنظیمات فوتر معتبر نیست.';
        }

        if ($errors !== []) {
            $this->renderOwnerPage('dashboard', [
                'title' => 'پنل مالک | گیسو بیوتی',
                'locked' => (bool) setting('site_lock_enabled', false),
                'message' => $this->settingText('site_lock_message', 'فروشگاه گیسو بیوتی در حال به‌روزرسانی است. به‌زودی بازمی‌گردیم.'),
                'notice' => null,
                'supportPhone' => $phone,
                'supportWhatsApp' => $whatsapp,
                'supportInstagram' => $instagram,
                'supportEnabled' => $enabled,
                'footerSettings' => $footerSettings,
                'supportError' => implode(' ', $errors),
                'snapshot' => $this->systemSnapshot(),
                'ownerUsername' => (string) ($_SESSION['owner_username'] ?? 'مالک'),
            ], 422);
            return;
        }

        try {
            $pdo = Database::connection();
            if ($pdo === null) {
                throw new RuntimeException('A database connection is required to save support settings.');
            }
            $pdo->beginTransaction();
            try {
                Setting::set('support_phone', $phone);
                Setting::set('support_whatsapp', $whatsapp);
                Setting::set('support_instagram_url', $instagram);
                Setting::set('support_fab_enabled', $enabled);
                foreach ($footerSettings as $key => $value) Setting::set($key, $value);
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
        } catch (Throwable $exception) {
            error_log('Owner support settings could not be saved: ' . get_class($exception));
            http_response_code(503);
            echo 'برای ذخیره تنظیمات پشتیبانی، اتصال پایدار به دیتابیس لازم است.';
            return;
        }

        flash_set('success', 'تنظیمات پشتیبانی ذخیره شد.');
        redirect('/malek');
    }

    /** Render standalone owner HTML without the storefront layout. */
    private function renderOwnerPage(string $page, array $data, int $status = 200): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex, nofollow');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        http_response_code($status);
        extract($data, EXTR_SKIP);
        require __DIR__ . '/../views/owner/' . $page . '.php';
    }

    /** Only non-sensitive, aggregate state is returned to the view. */
    private function systemSnapshot(): array
    {
        $username = config('admin.username', '');
        $hash = config('admin.password_hash', '');
        $configured = is_string($username) && trim($username) !== '' && is_string($hash)
            && (password_get_info($hash)['algoName'] ?? 'unknown') !== 'unknown';
        $snapshot = [
            'dbConnected' => false, 'salesEnabled' => false, 'activeProducts' => null,
            'pendingOrders' => null, 'adminConfigured' => $configured,
            'serverTime' => fa_datetime(gmdate('Y-m-d\TH:i:s\Z'), true, true),
        ];
        try {
            $pdo = Database::connection();
            if ($pdo !== null) {
                $snapshot['dbConnected'] = true;
                $snapshot['salesEnabled'] = Checkout::salesEnabled();
                $stats = AdminManagement::stats($pdo);
                $snapshot['activeProducts'] = $stats['activeProductsCount'];
                $snapshot['pendingOrders'] = $stats['reviewCount'];
            }
        } catch (Throwable $exception) {
            error_log('Owner system snapshot failed: ' . get_class($exception));
        }
        return $snapshot;
    }

    private function footerSettings(): array
    {
        $result = [];
        foreach (['footer_slogan', 'shop_about', 'footer_trust', 'footer_tagline', 'footer_copyright', 'shop_address', 'shop_map_url', 'footer_enamad_visible', 'maker_telegram', 'maker_whatsapp', 'maker_instagram', 'maker_website'] as $key) $result[$key] = $this->settingText($key);
        return $result;
    }

    private function postedText(string $key): ?string
    {
        $value = $_POST[$key] ?? '';
        if (!is_string($value) && !is_numeric($value)) {
            return null;
        }
        return trim((string) $value);
    }

    private function settingText(string $key, string $default = ''): string
    {
        $value = setting($key, $default);
        return is_scalar($value) ? (string) $value : $default;
    }

    private function supportEnabledSetting(): bool
    {
        $value = setting('support_fab_enabled', true);
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return $value !== 0;
        }
        return is_string($value) && in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
    }

    private function characterLength(string $value): int
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($value, 'UTF-8');
        }
        $count = preg_match_all('/./us', $value, $matches);
        return $count === false ? strlen($value) : $count;
    }

    /** @return array{username:string,password:string,password_hash:string}|null */
    private function ownerConfig(): ?array
    {
        $username = trim((string) config('owner.username', ''));
        $password = (string) config('owner.password', '');
        $hash = (string) config('owner.password_hash', '');
        if ($username === '' || ($password === '' && $hash === '')) {
            return null;
        }
        return ['username' => $username, 'password' => $password, 'password_hash' => $hash];
    }
}
