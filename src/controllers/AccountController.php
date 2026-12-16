<?php

declare(strict_types=1);

/** Private customer account, addresses and owner-scoped order history. */
final class AccountController extends Controller
{
    private bool $customerLookupUnavailable = false;

    private const PROVINCES = [
        'آذربایجان شرقی','آذربایجان غربی','اردبیل','اصفهان','البرز','ایلام','بوشهر','تهران','چهارمحال و بختیاری',
        'خراسان جنوبی','خراسان رضوی','خراسان شمالی','خوزستان','زنجان','سمنان','سیستان و بلوچستان','فارس','قزوین',
        'قم','کردستان','کرمان','کرمانشاه','کهگیلویه و بویراحمد','گلستان','گیلان','لرستان','مازندران','مرکزی',
        'هرمزگان','همدان','یزد',
    ];

    public function dashboard(): void
    {
        $user = $this->requireCustomer('/account');
        if ($user === null) return;
        try {
            $orders = Order::pageForUser((int) $user['id'], 1);
            $addresses = Address::forUser((int) $user['id']);
            $this->renderPrivate('pages/account-dashboard', [
                'title' => 'حساب کاربری | گیسو بیوتی', 'accountUser' => $user,
                'recentOrders' => array_slice($orders['items'], 0, 3), 'orderCount' => $orders['total'], 'addressCount' => count($addresses),
            ]);
        } catch (Throwable $exception) {
            $this->unavailable($exception, 'Account dashboard lookup failed.');
        }
    }

    public function profile(): void
    {
        $user = $this->requireCustomer('/account/profile');
        if ($user === null) return;
        $this->renderPrivate('pages/account-profile', [
            'title' => 'پروفایل من | گیسو بیوتی', 'accountUser' => $user,
            'profileName' => (string) ($user['name'] ?? ''), 'profileError' => null,
        ]);
    }

    public function saveProfile(): void
    {
        $user = $this->requireCustomer('/account/profile');
        if ($user === null) return;
        if (!csrf_verify()) {
            $this->renderPrivate('pages/account-profile', [
                'title' => 'پروفایل من | گیسو بیوتی', 'accountUser' => $user,
                'profileName' => $this->input('name', 800), 'profileError' => 'درخواست نامعتبر است؛ صفحه را تازه‌سازی و دوباره تلاش کنید.',
            ], 419);
            return;
        }
        $rawName = $this->input('name', 800);
        $name = trim($rawName);
        if (!$this->validText($rawName) || Checkout::length($name) < 2 || Checkout::length($name) > 160) {
            $this->renderPrivate('pages/account-profile', [
                'title' => 'پروفایل من | گیسو بیوتی', 'accountUser' => $user, 'profileName' => $name,
                'profileError' => 'نام باید بین ۲ تا ۱۶۰ نویسه معتبر باشد و نویسه کنترلی نداشته باشد.',
            ], 422);
            return;
        }
        try {
            if (!User::updateCustomerName((int) $user['id'], $name)) {
                $this->notFound();
                return;
            }
            flash_set('success', 'نام پروفایل با موفقیت ذخیره شد.');
            redirect('/account/profile');
        } catch (Throwable $exception) {
            $this->unavailable($exception, 'Customer profile update failed.');
        }
    }

    public function addresses(): void
    {
        $user = $this->requireCustomer('/account/addresses');
        if ($user === null) return;
        try {
            $this->renderPrivate('pages/account-addresses', [
                'title' => 'نشانی‌های من | گیسو بیوتی', 'accountUser' => $user,
                'addresses' => Address::forUser((int) $user['id']), 'addressForm' => $this->emptyAddress(),
                'addressErrors' => [], 'editingAddress' => null, 'provinces' => self::PROVINCES,
            ]);
        } catch (Throwable $exception) {
            $this->unavailable($exception, 'Customer addresses lookup failed.');
        }
    }

    public function editAddress(string $rawId): void
    {
        $user = $this->requireCustomer('/account/addresses/' . rawurlencode($rawId) . '/edit');
        if ($user === null) return;
        $id = $this->positiveId($rawId);
        try {
            $address = $id === null ? null : Address::findForUser($id, (int) $user['id']);
            if ($address === null) {
                $this->notFound();
                return;
            }
            $this->renderPrivate('pages/account-addresses', [
                'title' => 'ویرایش نشانی | گیسو بیوتی', 'accountUser' => $user,
                'addresses' => Address::forUser((int) $user['id']), 'addressForm' => $this->addressData($address),
                'addressErrors' => [], 'editingAddress' => $address, 'provinces' => self::PROVINCES,
            ]);
        } catch (Throwable $exception) {
            $this->unavailable($exception, 'Customer address edit lookup failed.');
        }
    }

    public function createAddress(): void
    {
        $user = $this->requireCustomer('/account/addresses');
        if ($user === null) return;
        if (!csrf_verify()) {
            $this->renderAddressFormError($user, $this->emptyAddress(), ['_form' => 'درخواست نامعتبر است؛ صفحه را تازه‌سازی کنید.'], 419);
            return;
        }
        $data = $this->submittedAddress();
        $errors = $this->validateAddress($data);
        if ($errors !== []) {
            $this->renderAddressFormError($user, $data, $errors, 422);
            return;
        }
        try {
            if (Address::createForUser((int) $user['id'], $data) < 1) {
                $this->notFound();
                return;
            }
            flash_set('success', 'نشانی جدید ذخیره شد.');
            redirect('/account/addresses');
        } catch (Throwable $exception) {
            $this->unavailable($exception, 'Customer address creation failed.');
        }
    }

    public function updateAddress(string $rawId): void
    {
        $user = $this->requireCustomer('/account/addresses');
        if ($user === null) return;
        $id = $this->positiveId($rawId);
        if ($id === null) {
            $this->notFound();
            return;
        }
        try {
            $owned = Address::findForUser($id, (int) $user['id']);
            if ($owned === null) {
                $this->notFound();
                return;
            }
            if (!csrf_verify()) {
                $this->renderAddressFormError($user, $this->addressData($owned), ['_form' => 'درخواست نامعتبر است؛ صفحه را تازه‌سازی کنید.'], 419, $owned);
                return;
            }
            $data = $this->submittedAddress();
            $errors = $this->validateAddress($data);
            if ($errors !== []) {
                $this->renderAddressFormError($user, $data, $errors, 422, $owned);
                return;
            }
            if (!Address::updateForUser($id, (int) $user['id'], $data)) {
                $this->notFound();
                return;
            }
            flash_set('success', 'نشانی ویرایش شد.');
            redirect('/account/addresses');
        } catch (Throwable $exception) {
            $this->unavailable($exception, 'Customer address update failed.');
        }
    }

    public function deleteAddress(string $rawId): void
    {
        $user = $this->requireCustomer('/account/addresses');
        if ($user === null) return;
        $id = $this->positiveId($rawId);
        if ($id === null) {
            $this->notFound();
            return;
        }
        if (!csrf_verify()) {
            flash_set('error', 'درخواست نامعتبر است؛ نشانی حذف نشد.');
            redirect('/account/addresses');
        }
        try {
            if (!Address::deleteForUser($id, (int) $user['id'])) {
                $this->notFound();
                return;
            }
            flash_set('success', 'نشانی حذف شد.');
            redirect('/account/addresses');
        } catch (Throwable $exception) {
            $this->unavailable($exception, 'Customer address deletion failed.');
        }
    }

    public function setDefaultAddress(string $rawId): void
    {
        $user = $this->requireCustomer('/account/addresses');
        if ($user === null) return;
        $id = $this->positiveId($rawId);
        if ($id === null) {
            $this->notFound();
            return;
        }
        if (!csrf_verify()) {
            flash_set('error', 'درخواست نامعتبر است؛ نشانی پیش‌فرض تغییر نکرد.');
            redirect('/account/addresses');
        }
        try {
            if (!Address::setDefaultForUser($id, (int) $user['id'])) {
                $this->notFound();
                return;
            }
            flash_set('success', 'نشانی پیش‌فرض تغییر کرد.');
            redirect('/account/addresses');
        } catch (Throwable $exception) {
            $this->unavailable($exception, 'Customer default address update failed.');
        }
    }

    public function orders(): void
    {
        $user = $this->requireCustomer('/account/orders');
        if ($user === null) return;
        $rawPage = $_GET['page'] ?? 1;
        $page = is_scalar($rawPage) ? filter_var((string) $rawPage, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        $page = $page === false ? 1 : min((int) $page, 1000000);
        try {
            $result = Order::pageForUser((int) $user['id'], $page);
            $this->renderPrivate('pages/account-orders', [
                'title' => 'سفارش‌های من | گیسو بیوتی', 'accountUser' => $user, 'orderPage' => $result,
            ]);
        } catch (Throwable $exception) {
            $this->unavailable($exception, 'Customer order history lookup failed.');
        }
    }

    public function orderDetail(string $rawId): void
    {
        $user = $this->requireCustomer('/account/orders/' . rawurlencode($rawId));
        if ($user === null) return;
        $id = $this->positiveId($rawId);
        try {
            $order = $id === null ? null : Order::findByIdForUser($id, (int) $user['id']);
            if ($order === null) {
                $this->notFound();
                return;
            }
            $this->renderPrivate('pages/account-order-detail', [
                'title' => 'جزئیات سفارش ' . (string) $order['order_no'] . ' | گیسو بیوتی',
                'accountUser' => $user, 'order' => $order, 'cardTransfer' => Order::cardDisplayInfo($order),
            ]);
        } catch (Throwable $exception) {
            $this->unavailable($exception, 'Customer order detail lookup failed.');
        }
    }

    public function uploadReceipt(string $rawId): void
    {
        $user = $this->requireCustomer('/account/orders/' . rawurlencode($rawId));
        if ($user === null) return;
        $id = $this->positiveId($rawId);
        if ($id === null) { $this->notFound(); return; }
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > ReceiptStorage::MAX_UPLOAD_BYTES + 262_144 && $_POST === [] && $_FILES === []) { flash_set('error', 'حجم تصویر رسید باید حداکثر ۱.۵ مگابایت باشد.'); redirect('/account/orders/' . $id); }
        if (!csrf_verify()) { flash_set('error', 'درخواست نامعتبر است.'); redirect('/account/orders/' . $id); }
        $filename = null;
        try {
            $order = Order::findByIdForUser($id, (int)$user['id']);
            if (!$order) { $this->notFound(); return; }
            if ($order['payment_status'] === 'pending') throw new DomainException('رسید شما قبلاً ارسال شده و در انتظار بررسی فروشگاه است.');
            if ($order['status'] !== 'awaiting_payment' || !in_array($order['payment_status'], ['unpaid','rejected'], true)) throw new DomainException('امکان ارسال رسید برای این سفارش وجود ندارد.');
            $tracking = $_POST['tracking_code'] ?? '';
            if (!is_string($tracking) || preg_match('//u', $tracking) !== 1 || preg_match('/[\x00-\x1F\x7F]/u', $tracking) || Checkout::length($tracking) > 64) throw new DomainException('شماره پیگیری معتبر نیست.');
            $tracking = trim(Checkout::normalizeDigits($tracking));
            $file = $_FILES['receipt'] ?? null;
            if (is_array($file) && (in_array($file['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($file['size'] ?? 0) > ReceiptStorage::MAX_UPLOAD_BYTES)) throw new DomainException('حجم تصویر رسید باید حداکثر ۱.۵ مگابایت باشد.');
            if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) throw new DomainException('لطفاً یک تصویر رسید معتبر (حداکثر ۱.۵ مگابایت) انتخاب کنید.');
            try { $filename = ReceiptStorage::encodeUploadedTemp($file['tmp_name']); } catch (RuntimeException $e) { throw new DomainException($e->getMessage(), 0, $e); }
            OrderManagement::uploadReceipt($id, (int)$user['id'], $filename, $tracking === '' ? null : $tracking);
            $filename = null;
            flash_set('success', 'رسید با موفقیت ارسال شد و پس از بررسی فروشگاه، وضعیت سفارش به‌روز می‌شود.');
            redirect('/account/orders/' . $id);
        } catch (DomainException $e) {
            if ($filename !== null) ReceiptStorage::deleteFile($filename);
            flash_set('error', $e->getMessage()); redirect('/account/orders/' . $id);
        } catch (Throwable $e) {
            if ($filename !== null) ReceiptStorage::deleteFile($filename);
            error_log('Receipt upload failed: ' . get_class($e));
            flash_set('error', 'ثبت رسید انجام نشد؛ تصویر معتبر انتخاب کنید و دوباره تلاش کنید.'); redirect('/account/orders/' . $id);
        }
    }

    public function receipt(string $rawId): void
    {
        $user = $this->customer(); $id = $this->positiveId($rawId);
        if (!$user || !$id) { $this->notFound(); return; }
        try {
            $order = Order::findByIdForUser($id, (int)$user['id']);
            $name = $order['payment_receipt_image'] ?? null;
            $path = is_string($name) ? ReceiptStorage::resolvePath($name) : null;
            if (!$path) { $this->notFound(); return; }
            ReceiptStorage::send($path);
        } catch (Throwable $e) { $this->unavailable($e, 'Receipt lookup failed.'); }
    }

    public function track(): void
    {
        if ($this->customer() === null) {
            if (!$this->customerLookupUnavailable) redirect('/auth?return_to=%2Forder%2Ftrack');
            return;
        }
        redirect('/account/orders');
    }

    private function requireCustomer(string $returnTo): ?array
    {
        $user = $this->customer();
        if ($user === null && !$this->customerLookupUnavailable) {
            redirect('/auth?return_to=' . rawurlencode($returnTo));
        }
        return $user;
    }

    /** Return only an active customer whose current session version is valid. */
    private function customer(): ?array
    {
        $id = $this->positiveId($_SESSION['user_id'] ?? null);
        if ($id === null) return null;
        try {
            $user = User::findActiveCustomerById($id);
        } catch (Throwable $exception) {
            $this->customerLookupUnavailable = true;
            $this->unavailable($exception, 'Customer session validation failed.');
            return null;
        }
        $version = filter_var($_SESSION['user_session_version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($user === null || $version === false || (int) $user['session_version'] !== (int) $version) {
            unset($_SESSION['user_id'], $_SESSION['user_session_version'], $_SESSION['customer_name'], $_SESSION['customer_mobile'], $_SESSION['customer_authenticated']);
            return null;
        }
        return $user;
    }

    private function renderAddressFormError(array $user, array $data, array $errors, int $status, ?array $editing = null): void
    {
        try {
            $this->renderPrivate('pages/account-addresses', [
                'title' => $editing === null ? 'نشانی‌های من | گیسو بیوتی' : 'ویرایش نشانی | گیسو بیوتی',
                'accountUser' => $user, 'addresses' => Address::forUser((int) $user['id']),
                'addressForm' => $data, 'addressErrors' => $errors, 'editingAddress' => $editing,
                'provinces' => self::PROVINCES,
            ], $status);
        } catch (Throwable $exception) {
            $this->unavailable($exception, 'Customer address form rendering failed.');
        }
    }

    /** @return array<string,string> */
    private function submittedAddress(): array
    {
        $data = [];
        foreach (['receiver_name' => 800, 'receiver_mobile' => 128, 'province' => 500, 'city' => 500,
            'district' => 600, 'postal_code' => 128, 'address_line' => 2500] as $key => $limit) {
            $data[$key] = $this->input($key, $limit);
        }
        return $data;
    }

    /** @return array<string,string> */
    private function emptyAddress(): array
    {
        return ['receiver_name' => '', 'receiver_mobile' => '', 'province' => '', 'city' => '', 'district' => '', 'postal_code' => '', 'address_line' => ''];
    }

    /** @param array<string,mixed> $address @return array<string,string> */
    private function addressData(array $address): array
    {
        $data = [];
        foreach ($this->emptyAddress() as $key => $_) $data[$key] = (string) ($address[$key] ?? '');
        return $data;
    }

    /** @param array<string,string> $data @return array<string,string> */
    private function validateAddress(array &$data): array
    {
        $errors = [];
        foreach ($data as $key => $value) {
            if (!$this->validText($value)) {
                $errors[$key] = 'این فیلد شامل نویسه‌ی نامعتبر است.';
                continue;
            }
            $data[$key] = trim($value);
        }
        $limits = [
            'receiver_name' => [2, 160, 'نام گیرنده باید بین ۲ تا ۱۶۰ نویسه باشد.'],
            'city' => [2, 100, 'نام شهر باید بین ۲ تا ۱۰۰ نویسه باشد.'],
            'address_line' => [10, 500, 'نشانی باید بین ۱۰ تا ۵۰۰ نویسه باشد.'],
        ];
        foreach ($limits as $key => [$min, $max, $message]) {
            $length = Checkout::length($data[$key]);
            if ($length < $min || $length > $max) $errors[$key] = $message;
        }
        if (!in_array($data['province'], self::PROVINCES, true) || Checkout::length($data['province']) > 100) {
            $errors['province'] = 'استان معتبر را انتخاب کنید.';
        }
        if (Checkout::length($data['district']) > 120) $errors['district'] = 'محله حداکثر می‌تواند ۱۲۰ نویسه باشد.';
        $mobile = Checkout::normalizeMobile($data['receiver_mobile']);
        if ($mobile === null) $errors['receiver_mobile'] = 'شماره موبایل گیرنده معتبر نیست.';
        else $data['receiver_mobile'] = $mobile;
        $postal = preg_replace('/[\s\-]+/u', '', Checkout::normalizeDigits($data['postal_code'])) ?? '';
        if ($postal === '' || preg_match('/^[0-9]{10}$/D', $postal) !== 1) $errors['postal_code'] = 'کد پستی الزامی است و باید دقیقاً ۱۰ رقم باشد.';
        $data['postal_code'] = $postal;
        return $errors;
    }

    private function validText(string $value): bool
    {
        return preg_match('//u', $value) === 1 && preg_match('/[\x00-\x1F\x7F]/u', $value) !== 1;
    }

    private function positiveId(mixed $value): ?int
    {
        if (!is_scalar($value)) return null;
        $id = filter_var((string) $value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : (int) $id;
    }

    private function input(string $key, int $maxBytes): string
    {
        $value = $_POST[$key] ?? '';
        return is_string($value) ? substr($value, 0, $maxBytes) : '';
    }

    private function renderPrivate(string $view, array $data, int $status = 200): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex, nofollow');
        $data['metaRobots'] = 'noindex, nofollow';
        $data['canonicalUrl'] = null;
        $data['ogUrl'] = false;
        $this->render($view, $data, $status);
    }

    private function notFound(): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Robots-Tag: noindex, nofollow');
        $this->render('pages/404', ['title' => 'صفحه پیدا نشد', 'metaRobots' => 'noindex, nofollow', 'canonicalUrl' => null, 'ogUrl' => false], 404);
    }

    private function unavailable(Throwable $exception, string $context): void
    {
        error_log($context . ' (' . get_class($exception) . ')');
        http_response_code(503);
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Robots-Tag: noindex, nofollow');
        require __DIR__ . '/../views/pages/service-unavailable.php';
    }
}
