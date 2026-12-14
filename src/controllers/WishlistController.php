<?php

declare(strict_types=1);

/** Customer wishlist pages and POST actions. */
final class WishlistController extends Controller
{
    public function index(): void
    {
        $userId = $this->currentUserId();
        $this->render('pages/wishlist', [
            'title' => 'علاقه‌مندی‌های من | گیسو بیوتی',
            'isAuthenticated' => $userId !== null,
            'wishlistItems' => $userId === null ? [] : Wishlist::itemsForUser($userId),
        ]);
    }

    public function toggle(): void
    {
        $returnTo = $this->safeReturnPath();
        if (!csrf_verify()) {
            flash_set('error', 'درخواست نامعتبر است. لطفاً دوباره تلاش کنید.');
            redirect($returnTo);
        }

        $userId = $this->currentUserId();
        if ($userId === null) {
            flash_set('error', 'برای استفاده از علاقه‌مندی‌ها ابتدا وارد حساب کاربری شوید.');
            redirect('/auth?return_to=' . rawurlencode($returnTo));
        }

        $rawProductId = $_POST['product_id'] ?? null;
        $productId = is_scalar($rawProductId)
            ? filter_var((string) $rawProductId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        if ($productId === false) {
            flash_set('error', 'محصول انتخاب‌شده معتبر نیست.');
            redirect($returnTo);
        }

        try {
            $saved = Wishlist::toggle($userId, (int) $productId);
        } catch (RuntimeException $exception) {
            error_log('Wishlist update failed: ' . $exception->getMessage());
            http_response_code(503);
            echo 'علاقه‌مندی‌ها موقتاً در دسترس نیستند. لطفاً کمی بعد دوباره تلاش کنید.';
            return;
        }

        if ($saved === null) {
            flash_set('error', 'این محصول در حال حاضر در دسترس نیست.');
        } else {
            flash_set('success', $saved ? 'محصول به علاقه‌مندی‌ها اضافه شد.' : 'محصول از علاقه‌مندی‌ها حذف شد.');
        }
        redirect($returnTo);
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
