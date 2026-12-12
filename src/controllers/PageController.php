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
     * افزودن به سبد — در فاز ۰ فقط placeholder است (فاز ۲ کامل می‌شود).
     * فرم دکمه «افزودن به سبد» به اینجا POST می‌شود.
     */
    public function cartAdd(): void
    {
        if (!csrf_verify()) {
            flash_set('error', 'درخواست نامعتبر است. لطفاً دوباره تلاش کنید.');
            redirect('/');
        }

        flash_set('success', 'سبد خرید در فاز ۲ فعال می‌شود؛ محصول انتخاب شد.');
        redirect('/');
    }
}
