<?php

declare(strict_types=1);

/** Customer wishlist pages and POST actions. */
final class WishlistController extends Controller
{
    public function index(): void
    {
        $userId = $this->currentUserId();
        $wishlistItems = $userId === null ? [] : Wishlist::itemsForUser($userId);
        Review::primeSummaries(array_column($wishlistItems, 'id'));
        ProductVariant::primeCardSummaries(array_column($wishlistItems, 'id'));
        $this->render('pages/wishlist', [
            'title' => 'علاقه‌مندی‌های من | گیسو بیوتی',
            'isAuthenticated' => $userId !== null,
            'wishlistItems' => $wishlistItems,
        ]);
    }

    public function toggle(): void
    {
        $returnTo = $this->safeReturnPath();
        $json = $this->wantsJson();
        if (!csrf_verify()) {
            $this->respondToggle($json, 419, ['ok' => false, 'type' => 'error', 'message' => 'درخواست نامعتبر است. لطفاً دوباره تلاش کنید.'], $returnTo);
            return;
        }

        $userId = $this->currentUserId();
        if ($userId === null) {
            $loginUrl = '/auth?return_to=' . rawurlencode($returnTo);
            $this->respondToggle($json, 401, ['ok' => false, 'type' => 'error', 'message' => 'برای استفاده از علاقه‌مندی‌ها ابتدا وارد حساب کاربری شوید.', 'redirect' => url($loginUrl)], $loginUrl);
            return;
        }

        $rawProductId = $_POST['product_id'] ?? null;
        $productId = is_scalar($rawProductId)
            ? filter_var((string) $rawProductId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        if ($productId === false) {
            $this->respondToggle($json, 422, ['ok' => false, 'type' => 'error', 'message' => 'محصول انتخاب‌شده معتبر نیست.'], $returnTo);
            return;
        }

        try {
            $saved = Wishlist::toggle($userId, (int) $productId);
        } catch (RuntimeException $exception) {
            error_log('Wishlist update failed: ' . $exception->getMessage());
            $this->respondToggle($json, 503, ['ok' => false, 'type' => 'error', 'message' => 'علاقه‌مندی‌ها موقتاً در دسترس نیستند. لطفاً کمی بعد دوباره تلاش کنید.'], null);
            return;
        }

        if ($saved === null) {
            $this->respondToggle($json, 404, ['ok' => false, 'type' => 'error', 'message' => 'این محصول در حال حاضر در دسترس نیست.'], $returnTo);
        } else {
            $this->respondToggle($json, 200, [
                'ok' => true,
                'type' => 'success',
                'saved' => $saved,
                'product_id' => (int) $productId,
                'message' => $saved ? 'محصول به علاقه‌مندی‌ها اضافه شد.' : 'محصول از علاقه‌مندی‌ها حذف شد.',
            ], $returnTo);
        }
    }

    private function wantsJson(): bool
    {
        return str_contains(strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')
            || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    }

    /** @param array<string,mixed> $payload */
    private function respondToggle(bool $json, int $status, array $payload, ?string $redirectTo): void
    {
        if ($json) {
            header('Cache-Control: private, no-store, max-age=0');
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            return;
        }
        if ($redirectTo === null) {
            http_response_code($status);
            echo (string) ($payload['message'] ?? '');
            return;
        }
        flash_set((string) ($payload['type'] ?? 'error'), (string) ($payload['message'] ?? ''));
        redirect($redirectTo);
    }

    private function currentUserId(): ?int
    {
        $rawUserId = $_SESSION['user_id'] ?? null;
        if (!is_scalar($rawUserId)) {
            return null;
        }
        $userId = filter_var((string) $rawUserId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $userId === false ? null : (int) $userId;
    }

    /** Restrict post-redirect targets to same-site paths only. */
    private function safeReturnPath(): string
    {
        $rawCandidate = $_POST['return_to'] ?? null;
        $candidate = is_string($rawCandidate) ? trim($rawCandidate) : '';
        if ($candidate === '' || preg_match('/[\x00-\x1F\x7F]/', $candidate) === 1 || str_contains($candidate, '\\')) {
            return '/wishlist';
        }

        $parts = parse_url($candidate);
        if (!is_array($parts) || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return '/wishlist';
        }
        $path = (string) ($parts['path'] ?? '');
        if (!str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return '/wishlist';
        }

        $basePath = rtrim('/' . trim((string) (parse_url((string) config('app.base_url', ''), PHP_URL_PATH) ?? ''), '/'), '/');
        if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
            $path = substr($path, strlen($basePath)) ?: '/';
        }
        if ($path === '') {
            return '/wishlist';
        }

        return $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }
}
