<?php

declare(strict_types=1);

/** Customer-facing mobile/password authentication. */
final class AuthController extends Controller
{
    private const GENERIC_LOGIN_ERROR = 'شماره موبایل یا رمز عبور نادرست است.';
    private const GENERIC_RESET_ERROR = 'اطلاعات بازیابی معتبر نیست. شماره موبایل و کد بازیابی را بررسی کنید.';
    private const DUMMY_PASSWORD_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    public function show(): void
    {
        $userId = $this->sessionUserId();
        if ($userId === null && array_key_exists('user_id', $_SESSION)) {
            unset($_SESSION['user_id'], $_SESSION['user_session_version'], $_SESSION['customer_name'], $_SESSION['customer_mobile'], $_SESSION['customer_authenticated']);
        }
        if ($userId !== null) {
            try {
                $user = User::findActiveCustomerById($userId);
            } catch (Throwable $exception) {
                error_log('Customer account lookup failed.');
                $this->renderAuth('login', 'حساب کاربری موقتاً در دسترس نیست. کمی بعد دوباره تلاش کنید.', [], 503, '/');
                return;
            }
            $sessionVersion = filter_var($_SESSION['user_session_version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($user !== null && $sessionVersion !== false && (int) $user['session_version'] === (int) $sessionVersion) {
                $this->render('pages/auth', [
                    'title' => 'حساب کاربری | گیسو بیوتی',
                    'accountUser' => $user,
                    'authMode' => 'login',
                    'returnTo' => '/',
                ]);
                return;
            }
            unset($_SESSION['user_id'], $_SESSION['user_session_version'], $_SESSION['customer_name'], $_SESSION['customer_mobile'], $_SESSION['customer_authenticated']);
        }

        $mode = (($_GET['mode'] ?? '') === 'register') ? 'register' : 'login';
        $returnTo = $this->safeReturnTo($_GET['return_to'] ?? null);
        $this->renderAuth($mode, null, [], 200, $returnTo);
    }

    public function register(): void
    {
        if ($this->sessionUserId() !== null) {
            redirect('/auth');
        }
        $returnTo = $this->safeReturnTo($_POST['return_to'] ?? null);
        $old = [
            'name' => $this->inputString($_POST['name'] ?? '', 600),
            'mobile' => $this->inputString($_POST['mobile'] ?? '', 128),
        ];
        if (!csrf_verify()) {
            $this->renderAuth('register', 'درخواست نامعتبر است. صفحه را تازه‌سازی و دوباره تلاش کنید.', $old, 419, $returnTo);
            return;
        }

        $name = trim($old['name']);
        $mobile = self::normalizeMobile($old['mobile']);
        $passwordValue = $_POST['password'] ?? '';
        $password = is_string($passwordValue) ? $passwordValue : '';
        $confirmationValue = $_POST['password_confirmation'] ?? '';
        $confirmation = is_string($confirmationValue) ? $confirmationValue : '';
        $pinRaw = $this->inputString($_POST['recovery_pin'] ?? '', 32);
        $pin = self::normalizeDigits($pinRaw);

        if ($name !== '' && self::characterLength($name) > 160) {
            $this->renderAuth('register', 'نام حداکثر می‌تواند ۱۶۰ نویسه باشد.', $old, 422, $returnTo);
            return;
        }
        if ($mobile === null) {
            $this->renderAuth('register', 'شماره موبایل معتبر نیست؛ شماره را به شکل ۰۹xxxxxxxxx وارد کنید.', $old, 422, $returnTo);
            return;
        }
        if (self::characterLength($password) < 4 || strlen($password) > 72) {
            $this->renderAuth('register', 'رمز عبور باید حداقل ۴ نویسه و حداکثر ۷۲ بایت باشد.', $old, 422, $returnTo);
            return;
        }
        if (!hash_equals($password, $confirmation)) {
            $this->renderAuth('register', 'تکرار رمز عبور با رمز واردشده یکسان نیست.', $old, 422, $returnTo);
            return;
        }
        if (preg_match('/^[0-9]{4,6}$/D', $pin) !== 1) {
            $this->renderAuth('register', 'کد بازیابی باید ۴ تا ۶ رقم باشد.', $old, 422, $returnTo);
            return;
        }

        try {
            $userId = User::createCustomer(
                $name,
                $mobile,
                password_hash($password, PASSWORD_DEFAULT),
                password_hash($pin, PASSWORD_DEFAULT)
            );
            $guestCartSessionId = Cart::guestSessionIdForCurrent();
            $guestCartCurrentSessionId = session_id();
            session_regenerate_id(true);
            unset($_SESSION['_csrf_token']);
            $_SESSION['user_id'] = $userId;
            $_SESSION['user_session_version'] = 1;
            $cartMerged = false;
            try {
                $cartMerged = Cart::mergeGuestInto($userId, $guestCartSessionId, $guestCartCurrentSessionId);
            } catch (Throwable $cartException) {
                error_log('Guest cart merge after registration failed: ' . get_class($cartException));
                $_SESSION['_pending_guest_cart_session_ids'] = array_values(array_unique(array_filter([$guestCartSessionId, $guestCartCurrentSessionId], 'is_string')));
                $_SESSION['_pending_guest_cart_merge_notice'] = 'حساب ساخته شد، اما ادغام سبد مهمان موقتاً انجام نشد؛ اقلام حذف نشده و برای تلاش دوباره نگه داشته شده‌اند.';
            }
            flash_set('success', $cartMerged ? 'حساب کاربری شما ساخته شد. خوش آمدید!' : 'حساب ساخته شد؛ سبد مهمان حذف نشده و ادغام آن برای تلاش دوباره محفوظ است.');
            redirect($returnTo);
        } catch (UserMobileAlreadyExistsException) {
            $this->renderAuth('register', 'این شماره موبایل قبلاً ثبت شده است؛ وارد حساب شوید یا رمزتان را بازیابی کنید.', $old, 409, $returnTo);
        } catch (Throwable $exception) {
            error_log('Customer registration failed: ' . get_class($exception));
            $this->renderAuth('register', 'ثبت‌نام موقتاً انجام نشد. لطفاً کمی بعد دوباره تلاش کنید.', $old, 503, $returnTo);
        }
    }

    public function login(): void
    {
        if ($this->sessionUserId() !== null) {
            redirect('/auth');
        }
        $returnTo = $this->safeReturnTo($_POST['return_to'] ?? null);
        $mobileRaw = $this->inputString($_POST['mobile'] ?? '', 128);
        if (!csrf_verify()) {
            $this->renderAuth('login', 'درخواست نامعتبر است. صفحه را تازه‌سازی و دوباره تلاش کنید.', ['mobile' => $mobileRaw], 419, $returnTo);
            return;
        }

        $mobile = self::normalizeMobile($mobileRaw);
        $passwordValue = $_POST['password'] ?? '';
        $password = is_string($passwordValue) ? $passwordValue : '';
        $keys = $this->throttleKeys($mobile, $mobileRaw);

        try {
            if (AuthRateLimit::isBlocked('login', $keys)) {
                $this->renderAuth('login', 'تعداد تلاش‌های ناموفق زیاد است. لطفاً ۱۵ دقیقه دیگر دوباره تلاش کنید.', ['mobile' => $mobileRaw], 429, $returnTo);
                return;
            }

            $user = $mobile !== null ? User::findActiveCustomerByMobile($mobile) : null;
            $hasPasswordHash = is_string($user['password_hash'] ?? null) && $user['password_hash'] !== '';
            $storedHash = $hasPasswordHash ? (string) $user['password_hash'] : self::DUMMY_PASSWORD_HASH;
            $passwordWithinBounds = strlen($password) <= 72;
            $verified = password_verify(substr($password, 0, 72), $storedHash);
            $valid = $mobile !== null
                && $passwordWithinBounds
                && self::characterLength($password) >= 4
                && $user !== null
                && $hasPasswordHash
                && $verified;

            if (!$valid) {
                AuthRateLimit::recordFailure('login', $keys);
                $blocked = AuthRateLimit::isBlocked('login', $keys);
                $message = $blocked
                    ? 'تعداد تلاش‌های ناموفق زیاد است. لطفاً ۱۵ دقیقه دیگر دوباره تلاش کنید.'
                    : self::GENERIC_LOGIN_ERROR;
                $this->renderAuth('login', $message, ['mobile' => $mobileRaw], $blocked ? 429 : 401, $returnTo);
                return;
            }

            try {
                AuthRateLimit::clear('login', $keys);
                if (password_needs_rehash($storedHash, PASSWORD_DEFAULT)) {
                    User::updatePassword((int) $user['id'], password_hash($password, PASSWORD_DEFAULT));
                }
            } catch (Throwable $maintenanceException) {
                error_log('Customer auth maintenance failed: ' . get_class($maintenanceException));
            }
            $guestCartSessionId = Cart::guestSessionIdForCurrent();
            $guestCartCurrentSessionId = session_id();
            session_regenerate_id(true);
            unset($_SESSION['_csrf_token']);
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['user_session_version'] = (int) $user['session_version'];
            $cartMerged = false;
            try {
                $cartMerged = Cart::mergeGuestInto((int) $user['id'], $guestCartSessionId, $guestCartCurrentSessionId);
            } catch (Throwable $cartException) {
                error_log('Guest cart merge after login failed: ' . get_class($cartException));
                $_SESSION['_pending_guest_cart_session_ids'] = array_values(array_unique(array_filter([$guestCartSessionId, $guestCartCurrentSessionId], 'is_string')));
                $_SESSION['_pending_guest_cart_merge_notice'] = 'ورود انجام شد، اما ادغام سبد مهمان موقتاً انجام نشد؛ اقلام حذف نشده و برای تلاش دوباره نگه داشته شده‌اند.';
            }
            flash_set('success', $cartMerged ? 'با موفقیت وارد حساب کاربری شدید.' : 'وارد شدید؛ سبد مهمان حذف نشده و ادغام آن برای تلاش دوباره محفوظ است.');
            redirect($returnTo);
        } catch (Throwable $exception) {
            error_log('Customer login failed: ' . get_class($exception));
            $this->renderAuth('login', 'ورود موقتاً در دسترس نیست. لطفاً کمی بعد دوباره تلاش کنید.', ['mobile' => $mobileRaw], 503, $returnTo);
        }
    }

    public function logout(): void
    {
        if ($this->sessionUserId() === null) {
            redirect('/auth');
        }
        if (!csrf_verify()) {
            flash_set('error', 'درخواست خروج نامعتبر است. دوباره تلاش کنید.');
            redirect('/auth');
        }

        unset($_SESSION['user_id'], $_SESSION['user_session_version'], $_SESSION['customer_name'], $_SESSION['customer_mobile'], $_SESSION['customer_authenticated']);
        $_SESSION['cart_count'] = 0;
        session_regenerate_id(true);
        unset($_SESSION['_csrf_token']);
        flash_set('success', 'از حساب کاربری خارج شدید.');
        redirect('/auth');
    }

    public function forgot(): void
    {
        if ($this->sessionUserId() !== null) {
            redirect('/auth');
        }
        $this->render('pages/auth-forgot', [
            'title' => 'بازیابی رمز عبور | گیسو بیوتی',
            'oldMobile' => '',
            'resetError' => null,
        ]);
    }

    public function resetPassword(): void
    {
        if ($this->sessionUserId() !== null) {
            redirect('/auth');
        }
        $mobileRaw = $this->inputString($_POST['mobile'] ?? '', 128);
        $oldMobile = $mobileRaw;
        if (!csrf_verify()) {
            $this->render('pages/auth-forgot', [
                'title' => 'بازیابی رمز عبور | گیسو بیوتی',
                'oldMobile' => $oldMobile,
                'resetError' => 'درخواست نامعتبر است. صفحه را تازه‌سازی و دوباره تلاش کنید.',
            ], 419);
            return;
        }

        $mobile = self::normalizeMobile($mobileRaw);
        if ($mobile === null) {
            $this->render('pages/auth-forgot', [
                'title' => 'بازیابی رمز عبور | گیسو بیوتی',
                'oldMobile' => $oldMobile,
                'resetError' => 'شماره موبایل معتبر نیست؛ شماره را به شکل ۰۹xxxxxxxxx وارد کنید.',
            ], 422);
            return;
        }

        $keys = $this->throttleKeys($mobile, $mobileRaw);
        $pin = self::normalizeDigits($this->inputString($_POST['recovery_pin'] ?? '', 32));
        $newPasswordValue = $_POST['new_password'] ?? '';
        $newPassword = is_string($newPasswordValue) ? $newPasswordValue : '';
        $confirmationValue = $_POST['new_password_confirmation'] ?? '';
        $confirmation = is_string($confirmationValue) ? $confirmationValue : '';
        if (self::characterLength($newPassword) < 4 || strlen($newPassword) > 72) {
            $this->render('pages/auth-forgot', [
                'title' => 'بازیابی رمز عبور | گیسو بیوتی',
                'oldMobile' => $oldMobile,
                'resetError' => 'رمز جدید باید حداقل ۴ نویسه و حداکثر ۷۲ بایت باشد.',
            ], 422);
            return;
        }
        if (!hash_equals($newPassword, $confirmation)) {
            $this->render('pages/auth-forgot', [
                'title' => 'بازیابی رمز عبور | گیسو بیوتی',
                'oldMobile' => $oldMobile,
                'resetError' => 'تکرار رمز عبور با رمز جدید یکسان نیست.',
            ], 422);
            return;
        }

        try {
            if (AuthRateLimit::isBlocked('reset', $keys)) {
                $this->render('pages/auth-forgot', [
                    'title' => 'بازیابی رمز عبور | گیسو بیوتی',
                    'oldMobile' => $oldMobile,
                    'resetError' => 'تعداد تلاش‌های ناموفق زیاد است. لطفاً ۱۵ دقیقه دیگر دوباره تلاش کنید.',
                ], 429);
                return;
            }

            $user = User::findActiveCustomerByMobile($mobile);
            $pinHash = is_string($user['recovery_pin_hash'] ?? null) ? (string) $user['recovery_pin_hash'] : self::DUMMY_PASSWORD_HASH;
            $pinFormatValid = preg_match('/^[0-9]{4,6}$/D', $pin) === 1;
            $pinVerified = password_verify($pinFormatValid ? $pin : '0000', $pinHash);
            $validPin = $pinFormatValid && $user !== null && !empty($user['recovery_pin_hash']) && $pinVerified;

            if (!$validPin) {
                AuthRateLimit::recordFailure('reset', $keys);
                $blocked = AuthRateLimit::isBlocked('reset', $keys);
                $this->render('pages/auth-forgot', [
                    'title' => 'بازیابی رمز عبور | گیسو بیوتی',
                    'oldMobile' => $oldMobile,
                    'resetError' => $blocked
                        ? 'تعداد تلاش‌های ناموفق زیاد است. لطفاً ۱۵ دقیقه دیگر دوباره تلاش کنید.'
                        : self::GENERIC_RESET_ERROR,
                ], $blocked ? 429 : 422);
                return;
            }

            User::updatePasswordAndInvalidateSessions((int) $user['id'], password_hash($newPassword, PASSWORD_DEFAULT));
            try {
                AuthRateLimit::clear('reset', $keys);
            } catch (Throwable $maintenanceException) {
                error_log('Customer reset throttle cleanup failed: ' . get_class($maintenanceException));
            }
            flash_set('success', 'رمز عبور با موفقیت تغییر کرد. حالا با رمز جدید وارد شوید.');
            redirect('/auth');
        } catch (Throwable $exception) {
            error_log('Customer password reset failed: ' . get_class($exception));
            $this->render('pages/auth-forgot', [
                'title' => 'بازیابی رمز عبور | گیسو بیوتی',
                'oldMobile' => $oldMobile,
                'resetError' => 'بازیابی رمز عبور موقتاً در دسترس نیست. لطفاً کمی بعد تلاش کنید.',
            ], 503);
        }
    }

    private function renderAuth(string $mode, ?string $error, array $old, int $status, string $returnTo): void
    {
        $this->render('pages/auth', [
            'title' => ($mode === 'register' ? 'ثبت‌نام' : 'ورود') . ' | گیسو بیوتی',
            'accountUser' => null,
            'authMode' => $mode === 'register' ? 'register' : 'login',
            'authError' => $error,
            'oldName' => (string) ($old['name'] ?? ''),
            'oldMobile' => (string) ($old['mobile'] ?? ''),
            'returnTo' => $returnTo,
        ], $status);
    }

    private function sessionUserId(): ?int
    {
        $rawUserId = $_SESSION['user_id'] ?? null;
        if (!is_scalar($rawUserId)) {
            return null;
        }
        $userId = filter_var((string) $rawUserId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $userId === false ? null : (int) $userId;
    }

    /** Accept only local paths; never allow a scheme, host, protocol-relative URL, or header controls. */
    private function safeReturnTo(mixed $rawCandidate): string
    {
        $candidate = is_string($rawCandidate) ? trim($rawCandidate) : '';
        if ($candidate === '' || preg_match('/[\x00-\x1F\x7F]/', $candidate) === 1 || str_contains($candidate, '\\')) {
            return '/';
        }
        $parts = parse_url($candidate);
        if (!is_array($parts) || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return '/';
        }
        $path = (string) ($parts['path'] ?? '');
        if (!str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return '/';
        }
        $basePath = rtrim('/' . trim((string) (parse_url((string) config('app.base_url', ''), PHP_URL_PATH) ?? ''), '/'), '/');
        if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
            $path = substr($path, strlen($basePath)) ?: '/';
        }
        if ($path === '/auth' || str_starts_with($path, '/auth/')) {
            return '/';
        }
        return $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    /** @return array<int, string> Hashed mobile and (when available) IP buckets. */
    private function throttleKeys(?string $mobile, string $rawMobile): array
    {
        $identity = $mobile ?? substr(preg_replace('/[^0-9]/', '', self::normalizeDigits($rawMobile)) ?? '', 0, 32);
        $keys = $identity !== '' ? [AuthRateLimit::fingerprint('mobile', $identity)] : [];
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
            $keys[] = AuthRateLimit::fingerprint('ip', $ip);
        }
        return $keys;
    }

    private function inputString(mixed $value, int $maxBytes): string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return '';
        }
        return substr((string) $value, 0, $maxBytes);
    }

    private static function normalizeMobile(string $value): ?string
    {
        $value = trim(self::normalizeDigits($value));
        $value = preg_replace('/[\s\-()]+/u', '', $value) ?? '';
        if (str_starts_with($value, '+98')) {
            $value = '0' . substr($value, 3);
        } elseif (str_starts_with($value, '0098')) {
            $value = '0' . substr($value, 4);
        } elseif (str_starts_with($value, '98') && strlen($value) === 12) {
            $value = '0' . substr($value, 2);
        }
        return preg_match('/^09[0-9]{9}$/D', $value) === 1 ? $value : null;
    }

    private static function normalizeDigits(string $value): string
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
