<?php

declare(strict_types=1);

/** Customer checkout and the private order confirmation page. */
final class CheckoutController extends Controller
{
    private const PROVINCES = [
        'آذربایجان شرقی','آذربایجان غربی','اردبیل','اصفهان','البرز','ایلام','بوشهر','تهران','چهارمحال و بختیاری',
        'خراسان جنوبی','خراسان رضوی','خراسان شمالی','خوزستان','زنجان','سمنان','سیستان و بلوچستان','فارس','قزوین',
        'قم','کردستان','کرمان','کرمانشاه','کهگیلویه و بویراحمد','گلستان','گیلان','لرستان','مازندران','مرکزی',
        'هرمزگان','همدان','یزد',
    ];

    public function index(): void
    {
        $userId = $this->sessionUserId();
        if ($userId === null) {
            redirect('/auth?return_to=%2Fcheckout');
        }
        try {
            if (Database::connection() === null) {
                throw new RuntimeException('Checkout database unavailable.');
            }
            $user = User::findActiveCustomerById($userId);
            if ($user === null) {
                redirect('/auth?return_to=%2Fcheckout');
            }
            $summary = Checkout::cartSummary();
            $old = [
                'recipient_name' => (string) ($user['name'] ?? ''),
                'recipient_mobile' => (string) ($user['mobile'] ?? ''),
                'province' => $this->inputString($_GET['province'] ?? '', 100),
                'city' => $this->inputString($_GET['city'] ?? '', 100),
                'postal_code' => '', 'address_line' => '', 'note' => '',
            ];
            $old['province'] = $this->normalizeProvince($old['province']);
            if ($old['province'] === 'خوزستان' && $old['city'] === '') {
                $old['city'] = 'اهواز';
            }
            $this->renderCheckout($summary, Checkout::cardTransferReady(), $old, [], 200);
        } catch (Throwable $exception) {
            error_log('Checkout page failed: ' . get_class($exception));
            $this->renderUnavailable();
        }
    }

    public function placeOrder(): void
    {
        if (!is_string($_POST['_token'] ?? null) || !csrf_verify()) {
            flash_set('error', 'درخواست نامعتبر است. لطفاً دوباره تلاش کنید.');
            redirect('/checkout');
        }
        $userId = $this->sessionUserId();
        if ($userId === null) {
            redirect('/auth?return_to=%2Fcheckout');
        }
        try {
            if (Database::connection() === null) {
                throw new RuntimeException('Checkout database unavailable.');
            }
            if (!Checkout::cardTransferReady()['ready']) {
                flash_set('error', 'پرداخت هنوز فعال نشده است.');
                redirect('/checkout');
            }
            $user = User::findActiveCustomerById($userId);
            if ($user === null) {
                redirect('/auth?return_to=%2Fcheckout');
            }
            $summary = Checkout::cartSummary();
            if ($summary['items'] === []) {
                $this->renderCheckout($summary, Checkout::cardTransferReady(), $this->oldInput($user), ['_form' => 'سبد خرید خالی است یا محصولات آن قابل سفارش نیستند.'], 422);
                return;
            }

            $address = $this->oldInput($user);
            $errors = $this->validateAddress($address);
            if ($errors !== []) {
                $this->renderCheckout($summary, Checkout::cardTransferReady(), $address, $errors, 422);
                return;
            }

            $created = Order::createFromCart($userId, $address);
            redirect('/order/success/' . rawurlencode($created['order_no']));
        } catch (DomainException) {
            flash_set('error', 'سبد خرید تغییر کرده است یا محصولات آن دیگر قابل سفارش نیستند. لطفاً سبد را بررسی کنید.');
            redirect('/checkout');
        } catch (Throwable $exception) {
            error_log('Order placement failed: ' . get_class($exception));
            $this->renderUnavailable();
        }
    }

    public function success(string $orderNo): void
    {
        $userId = $this->sessionUserId();
        if ($userId === null) {
            $this->render('pages/404', ['title' => 'صفحه پیدا نشد'], 404);
            return;
        }
        try {
            $order = Order::findByOrderNoForUser($orderNo, $userId);
            if ($order === null) {
                $this->render('pages/404', ['title' => 'صفحه پیدا نشد'], 404);
                return;
            }
            $this->render('pages/order-success', [
                'title' => 'سفارش ثبت شد | گیسو بیوتی',
                'order' => $order,
                'cardTransfer' => Checkout::cardTransferReady(),
                'canonicalUrl' => null,
                'ogUrl' => false,
                'metaRobots' => 'noindex, nofollow',
            ]);
        } catch (Throwable $exception) {
            error_log('Order confirmation lookup failed: ' . get_class($exception));
            $this->renderUnavailable();
        }
    }

    /** @param array<string,mixed> $summary @param array<string,mixed> $cardTransfer @param array<string,string> $old @param array<string,string> $errors */
    private function renderCheckout(array $summary, array $cardTransfer, array $old, array $errors, int $status): void
    {
        $shipping = null;
        if (trim($old['province'] ?? '') !== '' && trim($old['city'] ?? '') !== '') {
            try {
                $shipping = Checkout::shippingFor($old['province'], $old['city']);
            } catch (Throwable $exception) {
                $errors['_form'] = 'محاسبه‌ی هزینه‌ی ارسال موقتاً در دسترس نیست.';
            }
        }
        $this->render('pages/checkout', [
            'title' => 'تسویه‌حساب | گیسو بیوتی',
            'metaDescription' => 'ثبت سفارش و تکمیل خرید از گیسو بیوتی؛ اطلاعات گیرنده، روش ارسال و پرداخت کارت‌به‌کارت.',
            'canonicalUrl' => url('/checkout'),
            'checkoutSummary' => $summary,
            'cardTransfer' => $cardTransfer,
            'checkoutOld' => $old,
            'checkoutErrors' => $errors,
            'checkoutShipping' => $shipping,
            'checkoutProvinces' => self::PROVINCES,
        ], $status);
    }

    /** @param array<string,mixed> $user @return array<string,string> */
    private function oldInput(array $user): array
    {
        $fields = ['recipient_name' => 800, 'recipient_mobile' => 128, 'province' => 500, 'city' => 500,
            'postal_code' => 128, 'address_line' => 2500, 'note' => 2500];
        $old = [];
        foreach ($fields as $field => $limit) {
            $default = match ($field) {
                'recipient_name' => (string) ($user['name'] ?? ''),
                'recipient_mobile' => (string) ($user['mobile'] ?? ''),
                'city' => (string) ($_POST['province'] ?? '') === 'خوزستان' ? 'اهواز' : '',
                default => '',
            };
            $old[$field] = $this->inputString($_POST[$field] ?? $default, $limit);
        }
        $old['province'] = $this->normalizeProvince($old['province']);
        return $old;
    }

    /** @param array<string,string> $address @return array<string,string> */
    private function validateAddress(array &$address): array
    {
        $errors = [];
        foreach ($address as $key => $value) {
            $address[$key] = trim($value);
            if (preg_match('//u', $address[$key]) !== 1 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $address[$key]) === 1) {
                $errors[$key] = 'این فیلد شامل نویسه‌ی نامعتبر است.';
            }
        }
        $limits = [
            'recipient_name' => [2, 160, 'نام گیرنده باید بین ۲ تا ۱۶۰ نویسه باشد.'],
            'province' => [2, 100, 'استان را انتخاب کنید.'],
            'city' => [2, 100, 'نام شهر باید بین ۲ تا ۱۰۰ نویسه باشد.'],
            'address_line' => [10, 500, 'آدرس باید بین ۱۰ تا ۵۰۰ نویسه باشد.'],
        ];
        foreach ($limits as $field => [$min, $max, $message]) {
            $length = Checkout::length($address[$field] ?? '');
            if ($length < $min || $length > $max) {
                $errors[$field] = $message;
            }
        }
        $address['province'] = $this->normalizeProvince($address['province'] ?? '');
        if (!in_array($address['province'], self::PROVINCES, true)) {
            $errors['province'] = 'استان معتبر را انتخاب کنید.';
        }
        if (Checkout::length($address['note'] ?? '') > 500) {
            $errors['note'] = 'یادداشت حداکثر می‌تواند ۵۰۰ نویسه باشد.';
        }
        $mobile = Checkout::normalizeMobile($address['recipient_mobile'] ?? '');
        if ($mobile === null) {
            $errors['recipient_mobile'] = 'شماره موبایل معتبر نیست؛ مانند ۰۹۱۲۳۴۵۶۷۸۹ وارد کنید.';
        } else {
            $address['recipient_mobile'] = $mobile;
        }
        $postal = Checkout::normalizeDigits($address['postal_code'] ?? '');
        $postal = preg_replace('/[\s\-]+/u', '', $postal) ?? '';
        if ($postal !== '' && preg_match('/^[0-9]{10}$/D', $postal) !== 1) {
            $errors['postal_code'] = 'کد پستی باید دقیقاً ۱۰ رقم باشد.';
        }
        $address['postal_code'] = $postal;
        return $errors;
    }

    private function normalizeProvince(string $province): string
    {
        $province = trim($province);
        return preg_replace('/^استان\s*/u', '', $province) ?? $province;
    }

    private function inputString(mixed $value, int $maxBytes): string
    {
        return is_string($value) || is_numeric($value) ? substr((string) $value, 0, $maxBytes) : '';
    }

    private function sessionUserId(): ?int
    {
        $value = $_SESSION['user_id'] ?? null;
        if (!is_scalar($value)) {
            return null;
        }
        $id = filter_var((string) $value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : (int) $id;
    }

    private function renderUnavailable(): void
    {
        http_response_code(503);
        header('X-Robots-Tag: noindex, nofollow');
        require __DIR__ . '/../views/pages/service-unavailable.php';
    }
}
