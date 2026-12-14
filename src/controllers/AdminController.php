<?php

declare(strict_types=1);

/** Independent Phase 4A admin authentication and the four approved settings only. */
final class AdminController extends Controller
{
    private const IDLE_SECONDS = 1800;
    private const ABSOLUTE_SECONDS = 28800;

    public function login(): void
    {
        $this->privateHeaders();
        $config = $this->adminConfig();
        if ($config === null) {
            $this->renderPage('login', ['title' => 'ورود مدیر | گیسو بیوتی', 'configured' => false, 'notice' => null], 503);
            return;
        }
        if ($this->isAuthenticated($config)) {
            redirect('/admin');
        }
        $notice = is_string($_SESSION['_admin_notice'] ?? null) ? $_SESSION['_admin_notice'] : null;
        unset($_SESSION['_admin_notice']);
        $this->renderPage('login', ['title' => 'ورود مدیر | گیسو بیوتی', 'configured' => true, 'notice' => $notice]);
    }

    public function authenticate(): void
    {
        $this->privateHeaders();
        $config = $this->adminConfig();
        if ($config === null) {
            $this->renderPage('login', ['title' => 'ورود مدیر | گیسو بیوتی', 'configured' => false, 'notice' => null], 503);
            return;
        }
        if (!admin_csrf_verify()) {
            $this->renderPage('login', [
                'title' => 'ورود مدیر | گیسو بیوتی', 'configured' => true,
                'notice' => 'درخواست نامعتبر است؛ صفحه را تازه‌سازی و دوباره تلاش کنید.',
            ], 419);
            return;
        }

        $usernameRaw = $_POST['username'] ?? null;
        $passwordRaw = $_POST['password'] ?? null;
        $username = is_string($usernameRaw) ? substr(trim($usernameRaw), 0, 128) : '';
        $password = is_string($passwordRaw) ? $passwordRaw : '';
        try {
            $rateKeys = $this->rateKeys($username);
            if (AuthRateLimit::isBlocked('admin_login', $rateKeys)) {
                $this->loginError('تعداد تلاش‌های ورود زیاد است. کمی بعد دوباره تلاش کنید.', 429);
                return;
            }
            $validUser = hash_equals($config['username'], $username);
            $validPassword = strlen($password) <= 1024
                && password_verify(substr($password, 0, 1024), $config['password_hash']);
            if (!$validUser || !$validPassword) {
                AuthRateLimit::recordFailure('admin_login', $rateKeys);
                $blocked = AuthRateLimit::isBlocked('admin_login', $rateKeys);
                $this->loginError(
                    $blocked ? 'تعداد تلاش‌های ورود زیاد است. کمی بعد دوباره تلاش کنید.' : 'نام کاربری یا گذرواژه نادرست است.',
                    $blocked ? 429 : 401
                );
                return;
            }
            // Clear only this username bucket; resetting the shared IP bucket on a successful
            // login would let an attacker bypass IP throttling by signing in as the admin.
            AuthRateLimit::clear('admin_login', [$rateKeys[0]]);
        } catch (Throwable $exception) {
            error_log('Admin login storage unavailable (' . get_class($exception) . ').');
            $this->loginError('ورود امن موقتاً در دسترس نیست. کمی بعد دوباره تلاش کنید.', 503);
            return;
        }

        if (!Cart::regenerateSessionIdPreservingGuestCart()) {
            $this->loginError('ساخت نشست امن انجام نشد. دوباره تلاش کنید.', 503);
            return;
        }
        unset($_SESSION['_admin_csrf_token'], $_SESSION['_admin_notice']);
        $now = time();
        $_SESSION['admin_authenticated'] = true;
        $_SESSION['admin_identity'] = $config['fingerprint'];
        $_SESSION['admin_started_at'] = $now;
        $_SESSION['admin_last_activity'] = $now;
        admin_csrf_token();
        redirect('/admin');
    }

    public function logout(): void
    {
        $this->privateHeaders();
        if (!$this->requireAdmin()) {
            return;
        }
        if (!admin_csrf_verify()) {
            $this->renderPage('dashboard', [
                'title' => 'پنل مدیریت | گیسو بیوتی', 'notice' => 'درخواست خروج نامعتبر است؛ صفحه را تازه‌سازی کنید.',
            ], 419);
            return;
        }
        $this->clearAdminSession();
        if (!Cart::regenerateSessionIdPreservingGuestCart()) {
            $this->renderPage('unavailable', ['title' => 'سرویس موقتاً در دسترس نیست | گیسو بیوتی'], 503);
            return;
        }
        unset($_SESSION['_admin_csrf_token']);
        $_SESSION['_admin_notice'] = 'از پنل مدیریت خارج شدید.';
        admin_csrf_token();
        redirect('/admin/login');
    }

    public function dashboard(): void
    {
        $this->privateHeaders();
        if (!$this->requireAdmin()) {
            return;
        }
        $notice = is_string($_SESSION['_admin_notice'] ?? null) ? $_SESSION['_admin_notice'] : null;
        unset($_SESSION['_admin_notice']);
        $this->renderPage('dashboard', ['title' => 'پنل مدیریت | گیسو بیوتی', 'notice' => $notice]);
    }

    public function settings(): void
    {
        $this->privateHeaders();
        if (!$this->requireAdmin()) {
            return;
        }
        try {
            $this->renderSettings(AdminSettings::current(), [], 200);
        } catch (Throwable $exception) {
            $this->unavailable($exception, 'Admin settings read failed.');
        }
    }

    public function saveSettings(): void
    {
        $this->privateHeaders();
        if (!$this->requireAdmin()) {
            return;
        }
        if (!admin_csrf_verify()) {
            try {
                $this->renderSettings(AdminSettings::current(), ['_form' => 'درخواست نامعتبر است؛ صفحه را تازه‌سازی کنید.'], 419);
            } catch (Throwable $exception) {
                $this->unavailable($exception, 'Admin settings CSRF response failed.');
            }
            return;
        }
        try {
            AdminSettings::save($_POST);
            $_SESSION['_admin_notice'] = 'تنظیمات ذخیره شد. فروش در این نسخه همچنان بسته است.';
            redirect('/admin/settings');
        } catch (AdminSettingsValidationException $exception) {
            try {
                $this->renderSettings(AdminSettings::current(), $exception->errors, 422, $_POST);
            } catch (Throwable $readException) {
                $this->unavailable($readException, 'Admin settings validation response failed.');
            }
        } catch (AdminSettingsCardChangeBlockedException $exception) {
            try {
                $this->renderSettings(AdminSettings::current(), ['card_action' => $exception->getMessage()], 409, $_POST);
            } catch (Throwable $readException) {
                $this->unavailable($readException, 'Admin card guard response failed.');
            }
        } catch (Throwable $exception) {
            $this->unavailable($exception, 'Admin settings transaction failed.');
        }
    }

    private function requireAdmin(): bool
    {
        $config = $this->adminConfig();
        if ($config === null) {
            $this->renderPage('login', ['title' => 'ورود مدیر | گیسو بیوتی', 'configured' => false, 'notice' => null], 503);
            return false;
        }
        if (!$this->isAuthenticated($config)) {
            redirect('/admin/login');
        }
        return true;
    }

    /** @return array{username:string,password_hash:string,fingerprint:string}|null */
    private function adminConfig(): ?array
    {
        $username = config('admin.username', '');
        $hash = config('admin.password_hash', '');
        if (!is_string($username) || !is_string($hash)
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,79}$/D', $username) !== 1
            || strlen($hash) < 20 || strlen($hash) > 255) {
            $this->clearAdminSession();
            return null;
        }
        $info = password_get_info($hash);
        if (!is_array($info) || !is_string($info['algoName'] ?? null) || ($info['algoName'] ?? 'unknown') === 'unknown') {
            $this->clearAdminSession();
            return null;
        }
        return [
            'username' => $username,
            'password_hash' => $hash,
            'fingerprint' => hash('sha256', $username . "\0" . $hash),
        ];
    }

    private function isAuthenticated(array $config): bool
    {
        if (($_SESSION['admin_authenticated'] ?? null) !== true) {
            return false;
        }
        $identity = $_SESSION['admin_identity'] ?? null;
        $started = filter_var($_SESSION['admin_started_at'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $last = filter_var($_SESSION['admin_last_activity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $now = time();
        if (!is_string($identity) || $started === false || $last === false
            || (int) $started > $now || (int) $last > $now || (int) $last < (int) $started
            || $now - (int) $started >= self::ABSOLUTE_SECONDS
            || $now - (int) $last >= self::IDLE_SECONDS
            || !hash_equals($config['fingerprint'], $identity)) {
            $this->clearAdminSession();
            $_SESSION['_admin_notice'] = 'نشست مدیر منقضی شده یا پیکربندی تغییر کرده است؛ دوباره وارد شوید.';
            return false;
        }
        $_SESSION['admin_last_activity'] = $now;
        return true;
    }

    /** @return list<string> */
    private function rateKeys(string $username): array
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        if (!is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            throw new RuntimeException('Admin login requires a valid direct peer address.');
        }
        return array_values(array_unique([
            AuthRateLimit::fingerprint('admin_username', strtolower($username)),
            AuthRateLimit::fingerprint('admin_ip', $ip),
        ]));
    }

    private function loginError(string $notice, int $status): void
    {
        $this->renderPage('login', ['title' => 'ورود مدیر | گیسو بیوتی', 'configured' => true, 'notice' => $notice], $status);
    }

    /** @param array<string,mixed> $values @param array<string,string> $errors @param array<string,mixed> $old */
    private function renderSettings(array $values, array $errors, int $status, array $old = []): void
    {
        $this->renderPage('settings', [
            'title' => 'تنظیمات پرداخت و ارسال | گیسو بیوتی',
            'notice' => is_string($_SESSION['_admin_notice'] ?? null) ? $_SESSION['_admin_notice'] : null,
            'errors' => $errors,
            'cardMasked' => AdminSettings::maskedCard($values['card_number'] ?? ''),
            'cardConfigured' => AdminSettings::cardPairConfigured($values['card_number'] ?? '', $values['card_owner'] ?? ''),
            'currentCardOwner' => is_string($values['card_owner'] ?? null) ? $values['card_owner'] : '',
            'cardAction' => ($old['card_action'] ?? null) === 'replace' ? 'replace' : 'keep',
            'shippingAhvaz' => $this->postedDisplay($old, 'shipping_ahvaz_cost', $values['shipping_ahvaz_cost'] ?? ''),
            'shippingPost' => $this->postedDisplay($old, 'shipping_post_cost', $values['shipping_post_cost'] ?? ''),
        ], $status);
    }

    private function postedDisplay(array $old, string $key, mixed $fallback): string
    {
        if (isset($old[$key]) && is_string($old[$key])) {
            return substr($old[$key], 0, 20);
        }
        return is_scalar($fallback) ? (string) $fallback : '';
    }

    private function renderPage(string $page, array $data, int $status = 200): void
    {
        http_response_code($status);
        extract($data, EXTR_SKIP);
        $file = __DIR__ . '/../views/admin/' . $page . '.php';
        if (!is_file($file)) {
            http_response_code(500);
            echo 'خطای داخلی سرور';
            return;
        }
        require __DIR__ . '/../views/layouts/admin.php';
    }

    private function privateHeaders(): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex, nofollow');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
    }

    private function clearAdminSession(): void
    {
        unset($_SESSION['admin_authenticated'], $_SESSION['admin_identity'], $_SESSION['admin_started_at'], $_SESSION['admin_last_activity']);
    }

    private function unavailable(Throwable $exception, string $context): void
    {
        error_log($context . ' (' . get_class($exception) . ').');
        $this->privateHeaders();
        $this->renderPage('unavailable', ['title' => 'سرویس موقتاً در دسترس نیست | گیسو بیوتی'], 503);
    }
}
