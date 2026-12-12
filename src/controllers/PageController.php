<?php

declare(strict_types=1);

/**
 * کنترلر صفحات ثابت/placeholder — گیسو بیوتی
 *
 * صفحات کامل این مسیرها در فازهای بعدی ساخته می‌شوند؛
 * فعلاً با همان لی‌اوت اصلی و پیام «فاز بعد» نمایش داده می‌شوند.
 */

final class PageController extends Controller
{
    private function placeholder(string $title, string $description, string $phase): void
    {
        $this->render('pages/placeholder', [
            'title'       => $title . ' | گیسو بیوتی',
            'pageTitle'   => $title,
            'description' => $description,
            'phase'       => $phase,
        ]);
    }

    public function cart(): void
    {
        $this->placeholder('سبد خرید', 'صفحه سبد خرید با امکان افزودن، حذف و تغییر تعداد در فاز ۲ ساخته می‌شود.', 'فاز ۲');
    }

    public function checkout(): void
    {
        $this->placeholder('تسویه‌حساب', 'چک‌اوت چندمرحله‌ای با پرداخت زرین‌پال و کارت‌به‌کارت در فاز ۲ ساخته می‌شود.', 'فاز ۲');
    }

    public function auth(): void
    {
        $this->placeholder('ورود / ثبت‌نام', 'ورود با شماره موبایل و کد یک‌بارمصرف (OTP) در فاز ۳ ساخته می‌شود.', 'فاز ۳');
    }

    public function orderTrack(): void
    {
        $this->placeholder('پیگیری سفارش', 'پیگیری سفارش با کد سفارش و شماره موبایل در فاز ۳ ساخته می‌شود.', 'فاز ۳');
    }

    public function about(): void
    {
        $this->placeholder('درباره گیسو بیوتی', 'معرفی فروشگاه گیسو بیوتی در اهواز و داستان برند در فاز ۵ تکمیل می‌شود.', 'فاز ۵');
    }

    public function contact(): void
    {
        $this->placeholder('تماس با ما', 'فرم تماس و اطلاعات ارتباطی کامل در فاز ۵ اضافه می‌شود.', 'فاز ۵');
    }

    public function faq(): void
    {
        $this->placeholder('سوالات متداول', 'پاسخ سوالات پرتکرار خرید، ارسال و مرجوعی در فاز ۵ اضافه می‌شود.', 'فاز ۵');
    }

    public function shippingPolicy(): void
    {
        $this->placeholder('ارسال و تحویل', 'جزئیات ارسال داخل اهواز (اسنپ/پیک) و سایر شهرها (پست) در فاز ۵ منتشر می‌شود.', 'فاز ۵');
    }

    public function returnsPolicy(): void
    {
        $this->placeholder('شرایط مرجوعی', 'قوانین مرجوعی و تعویض کالا در فاز ۵ منتشر می‌شود.', 'فاز ۵');
    }

    public function privacyPolicy(): void
    {
        $this->placeholder('حریم خصوصی', 'سیاست حفظ حریم خصوصی کاربران در فاز ۵ منتشر می‌شود.', 'فاز ۵');
    }

    /**
     * مقصد برگشت را فقط از یک URL نسبی داخلی یا Referer هم‌میزبان می‌پذیرد.
     */
    private function safeRefererPath(): string
    {
        $fallback = '/cart';
        $referer = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        if ($referer === '' || preg_match('/[\x00-\x1F\x7F]/', $referer) === 1 || str_contains($referer, '\\')) {
            return $fallback;
        }

        $parts = parse_url($referer);
        if (!is_array($parts) || empty($parts['path']) || !str_starts_with((string) $parts['path'], '/') || str_starts_with((string) $parts['path'], '//')) {
            return $fallback;
        }

        if (isset($parts['host'])) {
            if (isset($parts['user']) || isset($parts['pass'])) {
                return $fallback;
            }
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = strtolower(rtrim((string) $parts['host'], '.'));
            $currentHost = (string) ($_SERVER['HTTP_HOST'] ?? '');
            $currentParts = parse_url('http://' . $currentHost);
            $currentName = is_array($currentParts) ? strtolower(rtrim((string) ($currentParts['host'] ?? ''), '.')) : '';
            $currentPort = is_array($currentParts) ? ($currentParts['port'] ?? null) : null;
            if (!in_array($scheme, ['http', 'https'], true) || $host === '' || $host !== $currentName || ($parts['port'] ?? null) !== $currentPort) {
                return $fallback;
            }
        } elseif (isset($parts['scheme']) || isset($parts['port'])) {
            return $fallback;
        }

        $path = (string) $parts['path'];
        $basePath = (string) (parse_url((string) config('app.base_url', ''), PHP_URL_PATH) ?? '');
        $basePath = rtrim('/' . trim($basePath, '/'), '/');
        if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
            $path = substr($path, strlen($basePath));
            $path = $path === '' ? '/' : $path;
        }

        return $path;
    }

    /**
     * افزودن به سبد — در فاز ۰ فقط placeholder است (فاز ۲ کامل می‌شود).
     * فرم دکمه «افزودن به سبد» به اینجا POST می‌شود.
     */
    public function cartAdd(): void
    {
        $returnPath = $this->safeRefererPath();
        if (!csrf_verify()) {
            flash_set('error', 'درخواست نامعتبر است. لطفاً دوباره تلاش کنید.');
            redirect($returnPath);
        }

        $rawProductId = $_POST['product_id'] ?? null;
        $rawQuantity = $_POST['quantity'] ?? 1;
        $productId = is_scalar($rawProductId)
            ? filter_var((string) $rawProductId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        $quantity = is_scalar($rawQuantity)
            ? filter_var((string) $rawQuantity, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99]])
            : false;
        if ($productId === false || $quantity === false) {
            flash_set('error', 'اطلاعات محصول یا تعداد معتبر نیست.');
            redirect($returnPath);
        }

        flash_set('success', 'سبد خرید در فاز ۲ فعال می‌شود؛ محصول انتخاب شد.');
        redirect($returnPath);
    }
}
