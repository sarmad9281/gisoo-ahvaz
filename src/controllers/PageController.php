<?php

declare(strict_types=1);

/**
 * کنترلر صفحات ثابت/placeholder — گیسو بیوتی
 *
 * صفحات ثابتِ باقی‌مانده در فازهای بعدی کامل می‌شوند؛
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

    public function checkout(): void
    {
        $this->placeholder('تسویه‌حساب', 'چک‌اوت چندمرحله‌ای با پرداخت زرین‌پال و کارت‌به‌کارت در فاز ۲ ساخته می‌شود.', 'فاز ۲');
    }

    public function orderTrack(): void
    {
        $this->placeholder('پیگیری سفارش', 'پیگیری سفارش با کد سفارش و شماره موبایل در فاز ۳ ساخته می‌شود.', 'فاز ۳');
    }

    public function about(): void
    {
        $this->render('pages/about', [
            'title' => 'درباره ما | گیسو بیوتی',
            'metaDescription' => 'درباره گیسو بیوتی؛ فروشگاه اینترنتی محصولات آرایشی، بهداشتی، عطر و اکسسوری در اهواز با ضمانت اصالت کالا و ارسال سریع.',
            'canonicalUrl' => url('/about'),
        ]);
    }

    public function contact(): void
    {
        $this->render('pages/contact', [
            'title' => 'تماس با ما | گیسو بیوتی',
            'metaDescription' => 'راه‌های ارتباط با پشتیبانی گیسو بیوتی؛ مشاوره‌ی خرید، پیگیری سفارش و پاسخ به پرسش‌ها.',
            'canonicalUrl' => url('/contact'),
            'channels' => Support::channels(),
        ]);
    }

    public function faq(): void
    {
        $this->render('pages/faq', [
            'title' => 'سوالات متداول | گیسو بیوتی',
            'metaDescription' => 'پاسخ پرسش‌های پرتکرار خرید از گیسو بیوتی؛ ارسال، هزینه‌ی ارسال، اصالت کالا، سبد خرید، حساب کاربری و مرجوعی.',
            'canonicalUrl' => url('/faq'),
        ]);
    }

    public function shippingPolicy(): void
    {
        $this->render('pages/shipping-policy', [
            'title' => 'ارسال و تحویل | گیسو بیوتی',
            'canonicalUrl' => url('/policy/shipping'),
        ]);
    }

    public function returnsPolicy(): void
    {
        $this->render('pages/returns-policy', [
            'title' => 'شرایط مرجوعی و تعویض | گیسو بیوتی',
            'metaDescription' => 'شرایط مرجوعی و تعویض کالا در گیسو بیوتی؛ مهلت ۷ روزه، شرایط پذیرش کالا، کالای معیوب و نحوه‌ی ثبت درخواست.',
            'canonicalUrl' => url('/policy/returns'),
        ]);
    }

    public function privacyPolicy(): void
    {
        $this->render('pages/privacy-policy', [
            'title' => 'حریم خصوصی | گیسو بیوتی',
            'metaDescription' => 'سیاست حفظ حریم خصوصی گیسو بیوتی؛ اطلاعاتی که ذخیره می‌شود، کوکی‌ها، اشتراک‌گذاری و حقوق کاربران.',
            'canonicalUrl' => url('/policy/privacy'),
        ]);
    }

}
