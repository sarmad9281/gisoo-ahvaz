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
        header('Cache-Control: private, no-store, max-age=0');
        $userId=$this->sessionUserId(); if ($userId===null) redirect('/auth?return_to=%2Fcheckout');
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('Database unavailable');
            $user=User::findActiveCustomerById($userId); if (!$user) redirect('/auth?return_to=%2Fcheckout');
            $summary=Checkout::cartSummary(); $card=Checkout::cardTransferReady();
            $preview=Checkout::currentShippingPreview($userId); $step=1;
            if (($_GET['step']??'')==='2' && $card['ready'] && $summary['items']!==[] && $preview) {
                $q=$preview['quote']; $valid=Checkout::itemSnapshotsMatch($q['items'],$summary['items']) && $q['subtotal']===(int)$summary['subtotal'];
                if ($valid && $q['coupon_code']!=='') { $coupon=Coupon::evaluate($pdo,$q['coupon_code'],(int)$summary['subtotal']); $valid=$coupon['ok'] && (int)$coupon['discount_toman']===$q['discount_toman']; }
                if ($valid) $step=2;
                else { Checkout::clearShippingPreview($userId); $preview=null; flash_set('error','سبد خرید یا مبلغ سفارش تغییر کرده است؛ لطفاً نشانی را دوباره تأیید کنید.'); }
            }
            $previewAddress=$step===1 ? Checkout::clearShippingPreview($userId) : $preview['address'];
            $saved=$card['ready'] ? Address::forUser($userId) : [];
            $default=$previewAddress===null && $card['ready'] ? Address::defaultForUser($userId) : null;
            $old=[
                'recipient_name'=>(string)($previewAddress['recipient_name']??$default['receiver_name']??$user['name']??''),
                'recipient_mobile'=>(string)($previewAddress['recipient_mobile']??$default['receiver_mobile']??$user['mobile']??''),
                'province'=>(string)($previewAddress['province']??$default['province']??''), 'city'=>(string)($previewAddress['city']??$default['city']??''),
                'postal_code'=>(string)($previewAddress['postal_code']??$default['postal_code']??''), 'address_line'=>(string)($previewAddress['address_line']??$default['address_line']??''),
                'note'=>(string)($previewAddress['note']??''), 'coupon_code'=>(string)($previewAddress['coupon_code']??''),
            ];
            $this->renderCheckout($summary,$card,$old,[],200,$step,$preview,$saved);
        } catch (Throwable $exception) { $this->logFailure('Checkout page failed',$exception); $this->renderUnavailable(); }
    }

    private function wantsJson(): bool { return str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT']??'')),'application/json') || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH']??''))==='xmlhttprequest'; }
    private function jsonResponse(array $data,int $status=200): void { http_response_code($status); header('Content-Type: application/json; charset=utf-8'); echo json_encode($data,JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); }

    public function shippingPreview(): void
    {
        header('Cache-Control: private, no-store, max-age=0'); $json=$this->wantsJson();
        if (!is_string($_POST['_token']??null) || !csrf_verify()) { if ($json) { $this->jsonResponse(['ok'=>false,'errors'=>['_form'=>'درخواست نامعتبر است.']],422); return; } flash_set('error','درخواست نامعتبر است.'); redirect('/checkout'); }
        $userId=$this->sessionUserId(); if ($userId===null) { if ($json) { $this->jsonResponse(['ok'=>false,'redirect'=>url('/auth?return_to=%2Fcheckout')],401); return; } redirect('/auth?return_to=%2Fcheckout'); }
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('Database unavailable');
            Checkout::clearShippingPreview($userId); $card=Checkout::cardTransferReady(); $user=User::findActiveCustomerById($userId);
            if (!$user) { if ($json) { $this->jsonResponse(['ok'=>false,'redirect'=>url('/auth?return_to=%2Fcheckout')],401); return; } redirect('/auth?return_to=%2Fcheckout'); }
            $summary=Checkout::cartSummary(); $address=$this->oldInput($user); $errors=$this->validateAddress($address);
            if (!$card['ready']) $errors['_form']='پرداخت هنوز فعال نشده است.';
            if (!$summary['items']) $errors['_form']='سبد خرید خالی است یا محصولات آن قابل سفارش نیستند.';
            $couponCode=''; $discount=0;
            if (trim($address['coupon_code'])!=='') { $coupon=Coupon::evaluate($pdo,$address['coupon_code'],(int)$summary['subtotal']); if (!$coupon['ok']) $errors['coupon_code']=$coupon['error']; else { $couponCode=$coupon['code']; $discount=(int)$coupon['discount_toman']; $address['coupon_code']=$couponCode; } }
            if ($errors) { if ($json) $this->jsonResponse(['ok'=>false,'errors'=>$errors],422); else $this->renderCheckout($summary,$card,$address,$errors,422,1,null,$card['ready'] ? Address::forUser($userId) : []); return; }
            $shipping=Checkout::shippingFor($address['province'],$address['city']); $subtotal=(int)$summary['subtotal'];
            if ($subtotal-$discount>PHP_INT_MAX-$shipping['cost']) throw new RuntimeException('Amount overflow');
            $token=Checkout::rememberShippingPreview($userId,$address,['subtotal'=>$subtotal,'shipping_method'=>$shipping['method'],'shipping_toman'=>$shipping['cost'],'coupon_code'=>$couponCode,'discount_toman'=>$discount,'items'=>Checkout::cartItemSnapshot($summary['items'])]);
            if (!$json) redirect('/checkout?step=2');
            $this->jsonResponse(['ok'=>true,'preview_token'=>$token,'address'=>$address,'shipping'=>$shipping,'subtotal'=>$subtotal,'discount'=>$discount,'coupon_code'=>$couponCode,'total'=>$subtotal-$discount+$shipping['cost'],'card'=>['number'=>$card['card_number'],'owner'=>$card['card_owner']]]);
        } catch (Throwable $exception) { $this->logFailure('Checkout shipping preview failed',$exception); if ($json) $this->jsonResponse(['ok'=>false,'errors'=>['_form'=>'سرویس موقتاً در دسترس نیست. لطفاً دوباره تلاش کنید.']],503); else $this->renderUnavailable(); }
    }

    public function previewCoupon(): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        if (!is_string($_POST['_token']??null) || !csrf_verify()) { $this->jsonResponse(['ok'=>false,'error'=>'درخواست نامعتبر است.'],422); return; }
        $userId=$this->sessionUserId(); if (!$userId) { $this->jsonResponse(['ok'=>false,'redirect'=>url('/auth?return_to=%2Fcheckout')],401); return; }
        try {
            $pdo=Database::connection(); if (!$pdo) throw new RuntimeException('Database unavailable');
            if (!User::findActiveCustomerById($userId)) { $this->jsonResponse(['ok'=>false,'redirect'=>url('/auth?return_to=%2Fcheckout')],401); return; }
            $summary=Checkout::cartSummary(); if (!Checkout::cardTransferReady()['ready'] || !$summary['items']) { $this->jsonResponse(['ok'=>false,'error'=>'پرداخت یا سبد خرید در دسترس نیست.'],422); return; }
            $code=$_POST['coupon_code']??''; if (!is_string($code)) { $this->jsonResponse(['ok'=>false,'error'=>'کد تخفیف معتبر نیست.'],422); return; }
            if (trim($code)==='') { $this->jsonResponse(['ok'=>true,'cleared'=>true,'code'=>'','discount'=>0]); return; }
            $result=Coupon::evaluate($pdo,$code,(int)$summary['subtotal'],false);
            if (!$result['ok']) { $this->jsonResponse(['ok'=>false,'error'=>$result['error']],422); return; }
            $this->jsonResponse(['ok'=>true,'cleared'=>false,'code'=>$result['code'],'discount'=>(int)$result['discount_toman']]);
        } catch (Throwable $exception) { $this->logFailure('Coupon preview failed',$exception); $this->jsonResponse(['ok'=>false,'error'=>'سرویس موقتاً در دسترس نیست.'],503); }
    }

    public function placeOrder(): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        if ((int)($_SERVER['CONTENT_LENGTH']??0)>ReceiptStorage::MAX_UPLOAD_BYTES+262_144 && $_POST===[] && $_FILES===[]) { flash_set('error','حجم تصویر رسید باید حداکثر ۱.۵ مگابایت باشد.'); redirect('/checkout?step=2'); }
        if (!is_string($_POST['_token']??null) || !csrf_verify()) { flash_set('error','درخواست نامعتبر است. لطفاً دوباره تلاش کنید.'); redirect('/checkout'); }
        $userId=$this->sessionUserId(); if (!$userId) redirect('/auth?return_to=%2Fcheckout');
        $receiptFilename=null;
        try {
            if (!Database::connection()) throw new RuntimeException('Database unavailable');
            if (!Checkout::cardTransferReady()['ready']) { Checkout::clearShippingPreview($userId); flash_set('error','پرداخت هنوز فعال نشده است.'); redirect('/checkout'); }
            $token=$_POST['preview_token']??null; $address=Checkout::shippingPreviewAddress($token,$userId); $quote=Checkout::shippingPreviewQuote($token,$userId);
            if (!$address || !$quote) { flash_set('error','پیش‌نمایش نشانی منقضی یا نامعتبر است؛ دوباره آن را بررسی کنید.'); redirect('/checkout'); }
            if (!User::findActiveCustomerById($userId)) { Checkout::clearShippingPreview($userId); redirect('/auth?return_to=%2Fcheckout'); }
            $summary=Checkout::cartSummary(); if (!$summary['items']) { Checkout::clearShippingPreview($userId); flash_set('error','سبد خرید خالی است.'); redirect('/checkout'); }
            if ($this->validateAddress($address)) { Checkout::clearShippingPreview($userId); flash_set('error','نشانی معتبر نیست؛ لطفاً دوباره تأیید کنید.'); redirect('/checkout'); }
            $tracking=Checkout::normalizeTrackingCode($_POST['tracking_code']??null);
            $file=$_FILES['receipt']??null;
            if (!is_array($file) || ($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE) throw new DomainException('برای ثبت سفارش، ابتدا تصویر رسید واریز را انتخاب کنید.');
            if (in_array($file['error']??null,[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true) || ($file['size']??0)>ReceiptStorage::MAX_UPLOAD_BYTES) throw new DomainException('حجم تصویر رسید باید حداکثر ۱.۵ مگابایت باشد.');
            if (($file['error']??null)!==UPLOAD_ERR_OK || !is_string($file['tmp_name']??null) || !is_uploaded_file($file['tmp_name'])) throw new DomainException('بارگذاری تصویر رسید کامل نشد؛ لطفاً دوباره انتخاب کنید.');
            try { $receiptFilename=ReceiptStorage::encodeUploadedTemp($file['tmp_name']); } catch (RuntimeException $e) { throw new DomainException($e->getMessage(),0,$e); }
            $created=Order::createFromCart($userId,$address,$quote,$receiptFilename,$tracking); $receiptFilename=null;
            Checkout::clearShippingPreview($userId); flash_set('success','سفارش و رسید شما با موفقیت ثبت شد! پس از بررسی فروشگاه، آماده‌سازی شروع می‌شود.'); redirect('/order/success/'.rawurlencode($created['order_no']));
        } catch (OrderQuoteChangedException $exception) { if ($receiptFilename!==null) try { ReceiptStorage::deleteFile($receiptFilename); } catch (Throwable) {} Checkout::clearShippingPreview($userId); flash_set('error','مبلغ یا اقلام سفارش تغییر کرده است؛ لطفاً دوباره بررسی و تأیید کنید.'); redirect('/checkout'); }
        catch (DomainException $exception) { if ($receiptFilename!==null) try { ReceiptStorage::deleteFile($receiptFilename); } catch (Throwable) {} flash_set('error',$exception->getMessage()); redirect('/checkout?step=2'); }
        catch (Throwable $exception) { if ($receiptFilename!==null) try { ReceiptStorage::deleteFile($receiptFilename); } catch (Throwable) {} $this->logFailure('Order placement failed',$exception); $this->renderUnavailable(); }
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
    private function renderCheckout(array $summary, array $cardTransfer, array $old, array $errors, int $status, int $step = 1, ?array $preview = null, array $savedAddresses = []): void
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
            'checkoutStep' => $step, 'checkoutPreview' => $preview, 'savedAddresses' => $savedAddresses,
            'shippingCosts' => ['ahvaz' => Checkout::shippingFor('خوزستان', 'اهواز')['cost'], 'post' => Checkout::shippingFor('تهران', 'تهران')['cost']],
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
