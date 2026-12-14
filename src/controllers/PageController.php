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
        $this->placeholder('درباره گیسو بیوتی', 'معرفی فروشگاه گیسو بیوتی در اهواز و داستان برند در فاز ۵ تکمیل می‌شود.', 'فاز ۵');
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
        $this->placeholder('سوالات متداول', 'پاسخ سوالات پرتکرار خرید، ارسال و مرجوعی در فاز ۵ اضافه می‌شود.', 'فاز ۵');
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
        $this->placeholder('شرایط مرجوعی', 'قوانین مرجوعی و تعویض کالا در فاز ۵ منتشر می‌شود.', 'فاز ۵');
    }

    public function privacyPolicy(): void
    {
        $this->placeholder('حریم خصوصی', 'سیاست حفظ حریم خصوصی کاربران در فاز ۵ منتشر می‌شود.', 'فاز ۵');
    }

}
