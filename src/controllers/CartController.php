<?php

declare(strict_types=1);

/** Guest and customer cart page/actions. */
final class CartController extends Controller
{
    public function index(): void
    {
        Cart::pruneStaleGuestCarts();
        try {
            $items = Cart::items();
            $count = Cart::countForCurrentKey();
            $subtotal = 0;
            foreach ($items as $item) {
                if (!empty($item['is_catalog_visible']) && (int) ($item['stock'] ?? 0) > 0) {
                    $billableQuantity = min((int) $item['quantity'], (int) $item['stock']);
                    $subtotal += (int) $item['current_price'] * $billableQuantity;
                }
            }
            $this->render('pages/cart', [
                'title' => 'سبد خرید | گیسو بیوتی',
                'cartItems' => $items,
                'cartCount' => $count,
                'cartSubtotal' => $subtotal,
                'cartNotice' => is_string($_SESSION['_pending_guest_cart_merge_notice'] ?? null)
                    ? $_SESSION['_pending_guest_cart_merge_notice'] : null,
            ]);
        } catch (Throwable $exception) {
            error_log('Cart page failed: ' . get_class($exception));
            $this->renderUnavailable();
        }
    }

    public function add(): void
    {
        $returnTo = $this->safeReturnPath($_POST['return_to'] ?? null);
        if (!csrf_verify()) {
            $this->respondMutation(false, 'error', 'درخواست نامعتبر است. لطفاً دوباره تلاش کنید.', $returnTo, 419);
            return;
        }

        $rawVariant = $_POST['variant_id'] ?? null;
        $variantId = $rawVariant === null || $rawVariant === '' ? null : $this->validatedInt($rawVariant, 1, PHP_INT_MAX);
        if ($variantId === false) {
            $this->respondMutation(false, 'error', 'گزینه انتخاب‌شده معتبر نیست.', $returnTo, 422);
            return;
        }
        $productId = $this->validatedInt($_POST['product_id'] ?? null, 1, PHP_INT_MAX);
        $rawQuantity = $_POST['quantity'] ?? 1;
        $quantity = $this->validatedInt($rawQuantity, 1, 99);
        if ($productId === false) {
            $this->respondMutation(false, 'error', 'محصول در دسترس نیست.', $returnTo, 422);
            return;
        }
        if ($quantity === false) {
            $this->respondMutation(false, 'error', 'تعداد انتخاب‌شده معتبر نیست.', $returnTo, 422);
            return;
        }

        try {
            $result = Cart::add($productId, $quantity, $variantId);
            $ok = !empty($result['ok']);
            $this->respondMutation(
                $ok,
                $ok ? 'success' : 'error',
                (string) ($result['message'] ?? 'سبد خرید به‌روزرسانی نشد.'),
                $returnTo,
                $ok ? 200 : 422,
                [
                    'product_id' => $productId,
                    'variant_id' => (int) ($result['variant_id'] ?? 0),
                    'quantity' => (int) ($result['quantity'] ?? 0),
                    'stock' => (int) ($result['stock'] ?? 0),
                    'limited' => !empty($result['limited']),
                ]
            );
        } catch (Throwable $exception) {
            error_log('Cart add failed: ' . get_class($exception));
            $this->respondMutation(false, 'error', 'افزودن محصول موقتاً انجام نشد. لطفاً دوباره تلاش کنید.', $returnTo, 503);
        }
    }

    public function setQuantity(): void
    {
        $returnTo = $this->safeReturnPath($_POST['return_to'] ?? null);
        if (!csrf_verify()) {
            $this->respondMutation(false, 'error', 'درخواست نامعتبر است. لطفاً دوباره تلاش کنید.', $returnTo, 419);
            return;
        }

        $rawVariant = $_POST['variant_id'] ?? null;
        $variantId = $rawVariant === null || $rawVariant === '' ? null : $this->validatedInt($rawVariant, 1, PHP_INT_MAX);
        if ($variantId === false) {
            $this->respondMutation(false, 'error', 'گزینه انتخاب‌شده معتبر نیست.', $returnTo, 422);
            return;
        }
        $productId = $this->validatedInt($_POST['product_id'] ?? null, 1, PHP_INT_MAX);
        $quantity = $this->validatedInt($_POST['quantity'] ?? null, 0, 99);
        if ($productId === false) {
            $this->respondMutation(false, 'error', 'محصول در دسترس نیست.', $returnTo, 422);
            return;
        }
        if ($quantity === false) {
            $this->respondMutation(false, 'error', 'تعداد انتخاب‌شده معتبر نیست.', $returnTo, 422);
            return;
        }

        try {
            $result = Cart::setProductQuantity($productId, $quantity, $variantId);
            $ok = !empty($result['ok']);
            $this->respondMutation(
                $ok,
                $ok ? 'success' : 'error',
                (string) ($result['message'] ?? 'تعداد کالا به‌روزرسانی نشد.'),
                $returnTo,
                $ok ? 200 : 422,
                [
                    'product_id' => $productId,
                    'variant_id' => (int) ($result['variant_id'] ?? 0),
                    'quantity' => (int) ($result['quantity'] ?? 0),
                    'stock' => (int) ($result['stock'] ?? 0),
                    'limited' => !empty($result['limited']),
                ]
            );
        } catch (Throwable $exception) {
            error_log('Cart setQuantity failed: ' . get_class($exception));
            $this->respondMutation(false, 'error', 'به‌روزرسانی تعداد موقتاً انجام نشد. لطفاً دوباره تلاش کنید.', $returnTo, 503);
        }
    }

    public function update(): void
    {
        $returnTo = $this->safeReturnPath($_POST['return_to'] ?? null);
        if (!csrf_verify()) {
            flash_set('error', 'درخواست نامعتبر است. لطفاً دوباره تلاش کنید.');
            redirect($returnTo);
        }

        $itemId = $this->validatedInt($_POST['item_id'] ?? null, 1, PHP_INT_MAX);
        $quantity = $this->validatedInt($_POST['quantity'] ?? null, 1, 99);
        if ($itemId === false || $quantity === false) {
            flash_set('error', 'شناسه قلم یا تعداد معتبر نیست.');
            redirect($returnTo);
        }

        try {
            $result = Cart::updateQuantity($itemId, $quantity);
            flash_set($result['ok'] ? 'success' : 'error', (string) ($result['message'] ?? 'تعداد کالا به‌روزرسانی نشد.'));
        } catch (Throwable $exception) {
            error_log('Cart quantity update failed: ' . get_class($exception));
            flash_set('error', 'به‌روزرسانی تعداد موقتاً انجام نشد. لطفاً دوباره تلاش کنید.');
        }
        redirect($returnTo);
    }

    public function remove(): void
    {
        $returnTo = $this->safeReturnPath($_POST['return_to'] ?? null);
        if (!csrf_verify()) {
            flash_set('error', 'درخواست نامعتبر است. لطفاً دوباره تلاش کنید.');
            redirect($returnTo);
        }
        $itemId = $this->validatedInt($_POST['item_id'] ?? null, 1, PHP_INT_MAX);
        if ($itemId === false) {
            flash_set('error', 'شناسه قلم معتبر نیست.');
            redirect($returnTo);
        }

        try {
            if (Database::connection() === null) {
                flash_set('error', 'سبد خرید موقتاً در دسترس نیست. لطفاً کمی بعد دوباره تلاش کنید.');
            } elseif (Cart::remove($itemId)) {
                flash_set('success', 'محصول از سبد خرید حذف شد.');
            } else {
                flash_set('error', 'این قلم در سبد فعلی پیدا نشد.');
            }
        } catch (Throwable $exception) {
            error_log('Cart item removal failed: ' . get_class($exception));
            flash_set('error', 'حذف محصول موقتاً انجام نشد. لطفاً دوباره تلاش کنید.');
        }
        redirect($returnTo);
    }

    public function clear(): void
    {
        $returnTo = $this->safeReturnPath($_POST['return_to'] ?? null);
        if (!csrf_verify()) {
            flash_set('error', 'درخواست نامعتبر است. لطفاً دوباره تلاش کنید.');
            redirect($returnTo);
        }

        try {
            if (Database::connection() === null) {
                flash_set('error', 'سبد خرید موقتاً در دسترس نیست. لطفاً کمی بعد دوباره تلاش کنید.');
            } else {
                Cart::clear();
                flash_set('success', 'سبد خرید خالی شد.');
            }
        } catch (Throwable $exception) {
            error_log('Cart clearing failed: ' . get_class($exception));
            flash_set('error', 'خالی‌کردن سبد موقتاً انجام نشد. لطفاً دوباره تلاش کنید.');
        }
        redirect($returnTo);
    }

    private function validatedInt(mixed $value, int $min, int $max): int|false
    {
        if (!is_scalar($value)) {
            return false;
        }
        $validated = filter_var((string) $value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        return $validated === false ? false : (int) $validated;
    }

    /** Accept only same-site paths; otherwise use /cart. */
    private function safeReturnPath(mixed $rawCandidate): string
    {
        $candidate = is_string($rawCandidate) ? trim($rawCandidate) : '';
        if ($candidate === '' || preg_match('/[\x00-\x1F\x7F]/', $candidate) === 1 || str_contains($candidate, '\\')) {
            return '/cart';
        }
        $parts = parse_url($candidate);
        if (!is_array($parts) || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return '/cart';
        }
        $path = (string) ($parts['path'] ?? '');
        if (!str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return '/cart';
        }
        $basePath = rtrim('/' . trim((string) (parse_url((string) config('app.base_url', ''), PHP_URL_PATH) ?? ''), '/'), '/');
        if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
            $path = substr($path, strlen($basePath)) ?: '/';
        }
        if ($path === '') {
            return '/cart';
        }
        return $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    private function wantsJson(): bool
    {
        return str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')
            || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    }

    /** @param array<string,mixed> $extra */
    private function respondMutation(bool $ok, string $type, string $message, string $returnTo, int $status, array $extra = []): void
    {
        if (!$this->wantsJson()) {
            flash_set($type, $message);
            redirect($returnTo);
        }
        $count = null;
        try {
            $count = Cart::countForCurrentKey();
        } catch (Throwable) {
            $count = null;
        }
        header('Cache-Control: private, no-store, max-age=0');
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array_merge([
            'ok' => $ok,
            'type' => $type,
            'message' => $message,
            'count' => $count,
        ], $extra), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function renderUnavailable(): void
    {
        http_response_code(503);
        require __DIR__ . '/../views/pages/service-unavailable.php';
    }
}
