<?php

/**
 * نمونه کانفیگ — گیسو بیوتی (فاز ۰)
 *
 * برای اجرای لوکال/هاست:
 *   ۱) این فایل را با نام config/config.local.php کپی کنید.
 *   ۲) اطلاعات دیتابیس خود را وارد کنید.
 *   ۳) فایل config.local.php را هرگز کامیت نکنید (در .gitignore هست).
 *
 * اگر config.local.php وجود نداشته باشد، همین مقادیر پیش‌فرض استفاده می‌شوند
 * و سایت با داده نمونه (SampleData) بدون نیاز به MySQL هم رندر می‌شود.
 */

return [
    'app' => [
        'name'     => 'گیسو بیوتی',
        'tagline'  => 'فروشگاه آرایشی، بهداشتی، عطر و اکسسوری',
        'base_url' => '', // خالی = آدرس نسبی (پیشنهاد برای cPanel)
        'debug'    => true,
        'timezone' => 'Asia/Tehran',
    ],

    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'gisoo_beauty',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],

    // دسترسی مدیر فروشگاه /admin — فقط در config.local.php تنظیم شود.
    // username و خروجی password_hash()؛ این مقادیر در نمونه خالی‌اند و پیش‌فرض ورود ندارند.
    'admin' => [
        'username' => '',
        'password_hash' => '',
    ],

    // دسترسی مالک پنل /malek — فقط در config.local.php با مقادیر واقعی تنظیم شود.
    // در صورت تنظیم password_hash، آن مقدار بر password ساده اولویت دارد.
    'owner' => [
        'username'     => '',
        'password'     => '',
        'password_hash'=> '', // خروجی password_hash()؛ اختیاری، ولی ترجیحاً استفاده شود.
    ],

    // پرچم‌های قابلیت (Feature Flags) — طبق PROJECT_SPEC بخش ۸
    'features' => [
        'zarinpal'      => false, // تا Merchant ID آماده نشود خاموش
        'card_transfer' => true,  // کارت‌به‌کارت + آپلود رسید
        'sms'           => false, // زیرساخت آماده، فعلاً خاموش
    ],

    // هزینه‌های ارسال (تومان) — قابل ویرایش در پنل ادمین فاز ۴
    'shipping' => [
        'ahvaz_cost' => 100000, // پیک اهواز
        'post_cost'  => 195000, // سایر شهرها: پست
    ],
];
