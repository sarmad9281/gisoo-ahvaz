# کارهای باقی‌مانده ۲A — گام‌به‌گام

این فایل فقط چک‌لیست عملیاتی است. مشخصات محصول در `docs/AUTH_SPEC.md` و prompt اصلاحی در `docs/prompts/phase-2a-auth-fixes.md` است.

## ۱) کدنویس: دو اصلاح ۲A
Prompt: `docs/prompts/phase-2a-auth-fixes.md`

1. `pattern` موبایل در `src/views/pages/auth.php` (دو فیلد) و `src/views/pages/auth-forgot.php` (یک فیلد):
   `[0-9۰-۹٠-٩+()\s-]{10,20}` ← نامعتبر در مرورگرهای جدید؛ جایگزین تأییدشده:
   `[0-9۰-۹٠-٩+\(\)\s\-]{10,20}`
2. در `AuthController::resetPassword()` بعد از موفقیت، نشست‌های قبلی همان کاربر باطل شوند (مثلاً `users.session_version` + بررسی هنگام خواندن `$_SESSION['user_id']`). نشست مالک دست نخورد.
3. migration و `database/schema.sql` به‌روزرسانی و idempotent بمانند.
4. گزارش: `git diff --check`، `php -l` یا `php-parser`، تست pattern در مرورگر/Node و تست باطل‌شدن نشست در دو کانتکست.

## ۲) مالک محصول: دسترسی‌ها و تصمیم‌ها
- [ ] دیتابیس و کاربر دیتابیس روی هاست آماده است (`gisooahv_gisoo_shop`).
- [ ] `app/config/config.local.php` روی هاست هست و `app.debug = false` دارد.
- [ ] نام کاربری/گذرواژه مالک در `config.local.php` تنظیم است (ترجیحاً `owner.password_hash`).
- [ ] cron pull فعال است (دستور در بخش ۴) — وضعیت فعلی `*` یا `*/10` باید مشخص شود.
- [ ] تأیید می‌کنید migration جدید auth روی دیتابیس هاست قبل از استفاده از `/auth` اجرا شود.

## ۳) وضعیت بررسی PM (انجام شد — 2026-12-14)
- کامیت `862926b` روی PHP 8.2.20 + MySQL 5.7.29 + Chromium 143 تست شد.
- هر دو fix تأیید شد؛ migration هم روی schema قدیمی و هم نصب تازه idempotent است.
- PR #37 باز است و آماده ادغام — **منتظر اجرای migration روی هاست**.
- **ترتیب الزامی:** ۱) migration روی دیتابیس هاست ← ۲) ادغام PR #37 ← ۳) تست دود.
- اگر کد قبل از migration deploy شود، ثبت‌نام ۵۰۳ می‌دهد (این حالت در تست بازتولید شد).

## ۴) Deploy روی هاست (cron/server-side pull)
دستور cron (از توضیح داخل `deploy/deploy_pull.php`):
```
*/10 * * * * /usr/local/bin/php /home/gisooahv/domains/gisooahvaz.ir/app/deploy_pull.php >/dev/null 2>&1
```
- مسیر PHP ممکن است `/usr/local/bin/php` نباشد؛ در DirectAdmin مسیر واقعی را از `php -v` یا پنل بردارید.
- فایل bootstrap (`deploy/deploy_bootstrap.php`) نسخه تازه `deploy_pull.php` را می‌گیرد و اجرا می‌کند.
- بعد از deploy، `https://gisooahvaz.ir/deploy-status.json` باید `status: ok` با version جدید بدهد.

## ۵) Migration روی دیتابیس هاست (قبل از استفاده از auth)
از phpMyAdmin، دیتابیس `gisooahv_gisoo_shop` را انتخاب کنید و فایل `database/migrations/2026_12_14_0001_auth_phase2a.sql` را Import کنید. سپس فایل اصلاحی کدنویس (که ممکن است ستون اضافه کند) را هم یک‌بار اجرا کنید. اجرای دوباره هر دو بی‌خطر است.

## ۶) تست دود روی هاست (بعد از deploy + migration)
- `/` و `/category/perfume` باز شوند.
- `/auth` باز شود؛ ثبت‌نام با شماره تست، خروج، ورود.
- `/auth/forgot` با PIN درست رمز عوض شود؛ در مرورگر دیگر نشست قبلی خارج شده باشد.
- `/malek/login` و site-lock سالم بماند.
- در کنسول مرورگر `/auth` هیچ خطای `Pattern attribute ... is not a valid regular expression` نباشد.
