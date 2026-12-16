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
            $previewAddress = Checkout::clearShippingPreview($userId);
            $user = User::findActiveCustomerById($userId);
            if ($user === null) {
                redirect('/auth?return_to=%2Fcheckout');
            }
            $summary = Checkout::cartSummary();
            $cardTransfer = Checkout::cardTransferReady();
            $savedAddress = $cardTransfer['ready'] && $previewAddress === null
                ? Address::defaultForUser($userId)
                : null;
            $old = [
                'recipient_name' => (string) ($previewAddress['recipient_name'] ?? $savedAddress['receiver_name'] ?? $user['name'] ?? ''),
                'recipient_mobile' => (string) ($previewAddress['recipient_mobile'] ?? $savedAddress['receiver_mobile'] ?? $user['mobile'] ?? ''),
                'province' => (string) ($previewAddress['province'] ?? $savedAddress['province'] ?? ''),
                'city' => (string) ($previewAddress['city'] ?? $savedAddress['city'] ?? ''),
                'postal_code' => (string) ($previewAddress['postal_code'] ?? $savedAddress['postal_code'] ?? ''),
                'address_line' => (string) ($previewAddress['address_line'] ?? $savedAddress['address_line'] ?? ''),
                'note' => (string) ($previewAddress['note'] ?? ''),
                'coupon_code' => (string) ($previewAddress['coupon_code'] ?? ''),
            ];
            $this->renderCheckout($summary, $cardTransfer, $old, [], 200);
        } catch (Throwable $exception) {
            $this->logFailure('Checkout page failed', $exception);
            $this->renderUnavailable();
        }
    }

    public function shippingPreview(): void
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
            Checkout::clearShippingPreview($userId);
            if (!Checkout::cardTransferReady()['ready']) {
                flash_set('error', 'پرداخت هنوز فعال نشده است.');
                redirect('/checkout');
            }
            $user = User::findActiveCustomerById($userId);
            if ($user === null) {
                redirect('/auth?return_to=%2Fcheckout');
            }
            $summary = Checkout::cartSummary();
            $address = $this->oldInput($user);
            if ($summary['items'] === []) {
                $this->renderCheckout($summary, Checkout::cardTransferReady(), $address, ['_form' => 'سبد خرید خالی است یا محصولات آن قابل سفارش نیستند.'], 422);
                return;
            }

            $errors = $this->validateAddress($address);
            if ($errors !== []) {
                $this->renderCheckout($summary, Checkout::cardTransferReady(), $address, $errors, 422);
                return;
            }
            $shipping = Checkout::shippingFor($address['province'], $address['city']);
            $couponCode = ''; $discount = 0;
            if (trim($address['coupon_code']) !== '') {
                $evaluated = Coupon::evaluate(Database::connection(), $address['coupon_code'], (int)$summary['subtotal']);
                if (!$evaluated['ok']) {
                    $this->renderCheckout($summary, Checkout::cardTransferReady(), $address, ['coupon_code'=>$evaluated['error']], 422);
                    return;
                }
                $couponCode = $evaluated['code']; $discount = (int)$evaluated['discount_toman']; $address['coupon_code'] = $couponCode;
            }
            $netSubtotal = (int)$summary['subtotal'] - $discount;
            if ($netSubtotal > PHP_INT_MAX - $shipping['cost']) throw new RuntimeException('Checkout amount overflow.');
            $previewToken = Checkout::rememberShippingPreview($userId, $address, [
                'subtotal' => (int) $summary['subtotal'],
                'shipping_method' => $shipping['method'],
                'shipping_toman' => $shipping['cost'],
                'coupon_code' => $couponCode, 'discount_toman' => $discount,
                'items' => Checkout::cartItemSnapshot($summary['items']),
            ]);
            header('Cache-Control: no-store, private');
            $this->render('pages/checkout-confirmation', [
                'title' => 'بازبینی سفارش | گیسو بیوتی',
                'metaDescription' => 'بازبینی مبلغ و اطلاعات سفارش پیش از ثبت نهایی.',
                'canonicalUrl' => url('/checkout'),
                'metaRobots' => 'noindex, nofollow',
                'checkoutSummary' => $summary,
                'checkoutAddress' => $address,
                'checkoutShipping' => $shipping,
                'checkoutTotal' => $netSubtotal + $shipping['cost'],
                'checkoutDiscount' => $discount, 'checkoutCouponCode' => $couponCode,
                'checkoutPreviewToken' => $previewToken,
                'cardTransfer' => Checkout::cardTransferReady(),
            ]);
        } catch (Throwable $exception) {
            $this->logFailure('Checkout shipping preview failed', $exception);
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
                Checkout::clearShippingPreview($userId);
                flash_set('error', 'پرداخت هنوز فعال نشده است.');
                redirect('/checkout');
            }
            $previewToken = $_POST['preview_token'] ?? null;
            $address = Checkout::shippingPreviewAddress($previewToken, $userId);
            $quote = Checkout::shippingPreviewQuote($previewToken, $userId);
            if ($address === null || $quote === null) {
                flash_set('error', 'پیش‌نمایش نشانی منقضی یا نامعتبر است؛ دوباره آن را بررسی کنید.');
                redirect('/checkout');
            }
            $user = User::findActiveCustomerById($userId);
            if ($user === null) {
                Checkout::clearShippingPreview($userId);
                redirect('/auth?return_to=%2Fcheckout');
            }
            $summary = Checkout::cartSummary();
            if ($summary['items'] === []) {
                Checkout::clearShippingPreview($userId);
                flash_set('error', 'سبد خرید خالی است یا محصولات آن دیگر قابل سفارش نیستند.');
                redirect('/checkout');
            }

            $errors = $this->validateAddress($address);
            if ($errors !== []) {
                Checkout::clearShippingPreview($userId);
                $this->renderCheckout($summary, Checkout::cardTransferReady(), $address, $errors, 422);
                return;
            }

            $created = Order::createFromCart($userId, $address, $quote);
            Checkout::clearShippingPreview($userId);
            redirect('/order/success/' . rawurlencode($created['order_no']));
        } catch (OrderQuoteChangedException) {
            flash_set('error', 'مبلغ یا روش ارسال تغییر کرده است؛ لطفاً نشانی را دوباره بررسی و تأیید کنید.');
            redirect('/checkout');
        } catch (DomainException $exception) {
            flash_set('error', $exception->getMessage());
            redirect('/checkout');
        } catch (Throwable $exception) {
            $this->logFailure('Order placement failed', $exception);
            $this->renderUnavailable();
        }
    }

    public function success(string $orderNo): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Robots-Tag: noindex, nofollow');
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
            $card = Order::cardDisplayInfo($order);
            header('Cache-Control: private, no-store, max-age=0');
            header('X-Robots-Tag: noindex, nofollow');
            $this->render('pages/order-success', [
                'title' => 'سفارش ثبت شد | گیسو بیوتی',
                'order' => $order,
                'cardTransfer' => $card,
                'canonicalUrl' => null,
                'ogUrl' => false,
                'metaRobots' => 'noindex, nofollow',
            ]);
        } catch (Throwable $exception) {
            $this->logFailure('Order confirmation lookup failed', $exception);
            $this->renderUnavailable();
        }
    }

    /** @param array<string,mixed> $summary @param array<string,mixed> $cardTransfer @param array<string,string> $old @param array<string,string> $errors */
    private function renderCheckout(array $summary, array $cardTransfer, array $old, array $errors, int $status): void
    {
        $this->render('pages/checkout', [
            'title' => 'تسویه‌حساب | گیسو بیوتی',
            'metaDescription' => 'ثبت سفارش و تکمیل خرید از گیسو بیوتی؛ اطلاعات گیرنده، روش ارسال و پرداخت کارت‌به‌کارت.',
            'canonicalUrl' => url('/checkout'),
            'checkoutSummary' => $summary,
            'cardTransfer' => $cardTransfer,
            'checkoutOld' => $old,
            'checkoutErrors' => $errors,
            'checkoutProvinces' => self::PROVINCES,
        ], $status);
    }

    /** @param array<string,mixed> $user @return array<string,string> */
    private function oldInput(array $user): array
    {
        $fields = ['recipient_name' => 800, 'recipient_mobile' => 128, 'province' => 500, 'city' => 500,
            'postal_code' => 128, 'address_line' => 2500, 'note' => 2500, 'coupon_code' => 160];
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
        if ($postal === '' || preg_match('/^[0-9]{10}$/D', $postal) !== 1) {
            $errors['postal_code'] = 'کد پستی الزامی است و باید دقیقاً ۱۰ رقم باشد.';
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

    private function logFailure(string $context, Throwable $exception): void
    {
        $sql = '';
        if ($exception instanceof PDOException && is_array($exception->errorInfo)) {
            $sql = ' [' . (string) ($exception->errorInfo[0] ?? '') . '/' . (string) ($exception->errorInfo[1] ?? '') . ']';
        }
        error_log($context . ': ' . get_class($exception) . $sql . ' at ' . basename($exception->getFile()) . ':' . $exception->getLine());
    }

    private function renderUnavailable(): void
    {
        http_response_code(503);
        header('X-Robots-Tag: noindex, nofollow');
        require __DIR__ . '/../views/pages/service-unavailable.php';
    }
}
