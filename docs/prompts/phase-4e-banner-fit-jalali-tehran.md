# دستور اجرای اصلاح بنرها، تقویم کامل شمسی، وقت تهران و انتخاب‌گر تاریخ چرخان (شبیه تایمر سامسونگ)

> **مبنا:** شاخه `main` (پس از ادغام PR #85)
> **هدف:** انجام دقیق سه اصلاح فوری خواسته‌شده توسط کارفرما — **بدون تغییر در ظاهر کلی بقیه صفحات سایت و پنل، و بدون تغییر در ساختار دیتابیس (`schema.sql`)**:
> 1. **نمایش کامل و فیت عکس بنرها** بدون برش (در صفحه اصلی و پیش‌نمایش پنل ادمین).
> 2. **تنظیم یکپارچه کل سایت روی منطقه زمانی تهران (`Asia/Tehran` / `+03:30`) و تبدیل تمام تاریخ‌ها و ساعت‌های نمایشی و ورودی در کل سایت (ویترین، حساب مشتری، فوتر، شماره سفارش و کل پنل ادمین) به تاریخ شمسی (جلالی).**
> 3. **جایگزینی تمام `<input type="datetime-local">`ها با یک انتخاب‌گر تاریخ و ساعت شمسی غیرتایپی با ظاهر چرخان (Wheel Picker شبیه تایمر گوشی سامسونگ One UI)** — سبک، آفلاین و بدون هیچ کتابخانه خارجی یا CDN.

---

## قوانین کلی و مرز کار

- فقط روی شاخه مجاز همین نشست کار کن و در پایان یک **Pull Request** به `main` باز کن. **PR را خودت merge نکن.**
- **نیازی به تغییر در `database/schema.sql` یا ساخت migration جدید نیست.** ستون‌های `DATETIME` / `TIMESTAMP` در MySQL همچنان استاندارد میلادی ذخیره می‌شوند (به وقت تهران `+03:30`) و تمام تبدیل‌های نمایشی و ورودی در لایه برنامه انجام می‌شود.
- **به ظاهر کلی، رنگ‌بندی و چیدمان بقیه بخش‌های فروشگاه و پنل دست نزن** (فقط بخش بنر و انتخاب‌گر تاریخ چرخان).
- به `deploy/`، `tools/`، `public/uploads/.htaccess` و `/malek` دست نزن.
- از افزودن کتابخانه خارجی یا CDN یا ابزار build خودداری کن (فقط PHP، HTML، CSS و Vanilla JS).
- **سازگاری کامل با تست‌های قبلی:** تست‌های `phase4c-checkout.php` و `phase4d-coupons.php` فایل `src/helpers.php` را `require` نمی‌کنند؛ همچنین برخی تست‌ها ممکن است تاریخ میلادی مانند `2026-12-19T10:00` بفرستند. جزئیات سازگاری در بند ۲ آمده است.
- هیچ خروجی HTML بدون `e()` نباشد و هیچ URL/فایل خارجی در JS/CSS اضافه نشود.

---

## ۱. نمایش کامل و فیت عکس بنرها (بدون برش)

1. **`src/views/partials/home-banner.php`:**
   - `object-fit: cover` و `max-height: 400px` قبلی را حذف کن (چون باعث برش بالا و پایین عکس بنرها می‌شد).
   - عکس بنر باید **به‌طور کامل و بدون هیچ برشی** در دسکتاپ و موبایل فیت شود:
     - روی کادر بیرونی بنر: `overflow: hidden; border-radius: 20px; background: #fff3f7; padding: clamp(10px, 2vw, 18px); max-width: 100%;`
     - روی کادر تصویر (اگر `$safeBannerLink !== null` بود، تصویر هم درون لینک `<a>` به `url($safeBannerLink)` باشد): `display: block; width: 100%; max-width: 100%; overflow: hidden; border-radius: 14px;`
     - روی `<img>`:
       `display: block; width: 100%; max-width: 100%; height: auto; max-height: min(75vh, 720px); object-fit: contain; margin: 0 auto; border-radius: 14px;`
       *(به این ترتیب بنرهای افقی ۱۰۰٪ عرض سایت را لب‌به‌لب پر می‌کنند و حتی تصاویر مربعی یا بلند هم بدون کوچک‌ترین برش و بدون سرریز افقی کامل دیده می‌شوند.)*
     - صفت `alt` تصویر برابر `<?= e($banner['title'] ?? '') ?>` باشد.
   - اگر `title` غیرخالی بود با `<h2>`، اگر `subtitle` غیرخالی بود با `<p>` و اگر `$safeBannerLink !== null` بود دکمه `مشاهده` با `class="home-cta"` نمایش داده شود.
2. **پیش‌نمایش بنرها در پنل ادمین:**
   - در `src/views/admin/homepage.php`: در تب `banners`، تصویر بندانگشتی را به جای `width:120px;height:80px;object-fit:cover` با `display:block;width:100%;max-width:280px;height:auto;max-height:140px;object-fit:contain;border-radius:10px;background:#fff8fa;border:1px solid #f2dce5` نمایش بده تا در پنل هم بریده نشود. (در تب `highlights` می‌توانید همان بندانگشتی مربعی تمیز را نگه دارید.)
   - در `src/views/admin/homepage-banner-form.php`: پیش‌نمایش تصویر فعلی را با `display:block;width:100%;max-width:480px;height:auto;max-height:240px;object-fit:contain;border-radius:12px;background:#fff8fa;border:1px solid #f2dce5;margin:8px 0` نمایش بده و یک راهنمای کوتاه (`admin-hint`) بنویس: «تصویر بنر به صورت کامل و بدون برش نمایش داده می‌شود. برای زیباترین نمایش روی دسکتاپ و موبایل، تصویر افقی (مثلاً نسبت ۳ به ۱ یا ۱۶ به ۶) پیشنهاد می‌شود.»

---

## ۲. وقت تهران (`+03:30`) و کلاس مستقل `src/models/Jalali.php`

### الف) منطقه زمانی تهران در کل سیستم
1. **`src/config.php`:** مطمئن شو اگر `app.timezone` خالی یا نامعتبر بود، با fallback امن به `date_default_timezone_set('Asia/Tehran')` تنظیم شود. (مقدار پیش‌فرض در `config.example.php` از قبل `'Asia/Tehran'` است.)
2. **`src/db.php`:** بلافاصله پس از ساخت `self::$pdo = new PDO(...)`، اگر `str_starts_with($dsn, 'mysql:')` بود، دستور زیر را اجرا کن:
   ```php
   self::$pdo->exec("SET time_zone = '+03:30'");
   ```
   *(ایران تغییر ساعت تابستانی ندارد و `+03:30` روی همه هاست‌های اشتراکی حتی بدون جدول `mysql.time_zone_name` کار می‌کند. برای `sqlite:` اجرا نشود.)*
3. **`src/models/OrderManagement.php`:** برای `receipt_uploaded_at` و `reviewed_at` داخل `meta_json` به جای `gmdate('c')` از `(new DateTimeImmutable('now', new DateTimeZone('+03:30')))->format('c')` استفاده کن.
4. **`src/models/Order.php` (`generateOrderNo`):** برای شماره سفارش جدید به جای `gmdate('Ymd')` از تاریخ شمسی امروز به وقت تهران (`Jalali::todayYmd()`) استفاده کن (مثلاً `GS-14050925-A1B2C3D4`). در بالای `Order.php` یا قبل از استفاده، `if (!class_exists('Jalali', false)) require_once __DIR__ . '/Jalali.php';` قرار بده تا تست‌های قدیمی ایزوله نشکنند.

### ب) کلاس مستقل `src/models/Jalali.php` (بدون `ext-intl` و بدون وابستگی به `helpers.php`)
این کلاس را بساز و در `src/bootstrap.php` (قبل از `helpers.php` و همه مدل‌ها) `require_once` کن. همچنین در `src/helpers.php`، `src/models/Coupon.php` و `src/models/HomepageAdmin.php` یک `require_once` محافظت‌شده (`if (!class_exists('Jalali', false))`) به آن اضافه کن تا تست‌های ایزوله (`phase4d-coupons.php` و...) هم بدون تغییر اجرا شوند.

- **الگوریتم دقیق Borkowski (`jalaali-js`) با `intdiv` (نه `/`) و آرایه رسمی `BREAKS`:**
  `[-61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178]`
  *(دقت: حتماً از `intdiv($a, $b)` و `$a - intdiv($a, $b) * $b` استفاده کن تا در اعداد منفی دقیقاً مثل `jalaali-js` با برش به سمت صفر عمل کند و سال کبیسه **۱۴۰۳** و **۱۴۰۸** درست محاسبه شود.)*
- **ثابت‌های فارسی:**
  - نام ماه‌ها (`1..12`): فروردین، اردیبهشت، خرداد، تیر، مرداد، شهریور، مهر، آبان، آذر، دی، بهمن، اسفند
  - نام روزهای هفته (`0=یکشنبه` تا `6=شنبه` مطابق `date('w')`): یکشنبه، دوشنبه، سه‌شنبه، چهارشنبه، پنجشنبه، جمعه، شنبه
- **متدهای عمومی (`public static`):**
  1. `toJalali(int $gy, int $gm, int $gd): array` → `[$jy, $jm, $jd]`
  2. `toGregorian(int $jy, int $jm, int $jd): array` → `[$gy, $gm, $gd]`
  3. `isLeap(int $jy): bool` → بررسی کبیسه واقعی با `jalCal($jy)['leap'] === 0` (برای ۱۴۰۳ و ۱۴۰۸ `true`، برای ۱۴۰۴ و ۱۴۰۵ `false`).
  4. `monthLength(int $jy, int $jm): int` → `1..6` → `31`، `7..11` → `30`، `12` → `isLeap ? 30 : 29`.
  5. `isValid(int $jy, int $jm, int $jd): bool` → بررسی `$jy >= 1200 && $jy <= 1600 && $jm >= 1 && $jm <= 12 && $jd >= 1 && $jd <= monthLength($jy, $jm)`.
  6. `toEnglishDigits(string $s): string` و `toPersianDigits(string|int $s): string`.
  7. `tehranNow(): DateTimeImmutable` → `new DateTimeImmutable('now', new DateTimeZone('+03:30'))`.
  8. `todayYmd(): string` → مثلاً `'14050925'` به وقت تهران.
  9. `currentYear(): int` → مثلاً `1405` به وقت تهران.
  10. `nowInputValue(): string` → مثلاً `'1405/09/25 22:47'` (ارقام انگلیسی برای `data-now` و JS).
  11. `toInputValue(?string $gregorian): string` → تبدیل `Y-m-d H:i:s` (یا `Y-m-d H:i`) به `'1405/09/25 22:47'` (ارقام انگلیسی)؛ در صورت `null`/خالی/نامعتبر `''`.
  12. `formatDate(?string $gregorian, bool $withMonthName = false): string` → اگر `$withMonthName === false`: `'۱۴۰۵/۰۹/۲۵'`؛ اگر `true`: `'۲۵ آذر ۱۴۰۵'`. (در صورت خالی `''`.)
  13. `formatDateTime(?string $gregorian, bool $withWeekday = false, bool $withMonthName = true): string`:
      - مثال با `$withWeekday = false, $withMonthName = true`: `'۲۵ آذر ۱۴۰۵ · ۲۲:۴۷'`
      - مثال با `$withWeekday = true, $withMonthName = true`: `'چهارشنبه ۲۵ آذر ۱۴۰۵ · ۲۲:۴۷'`
      - مثال با `$withMonthName = false`: `'۱۴۰۵/۰۹/۲۵ · ۲۲:۴۷'`
      - اگر رشته شامل پسوند timezone ISO-8601 (مثل `Z` یا `+03:30`) بود، ابتدا به `+03:30` تبدیل و بعد فرمت کن؛ اگر بدون timezone بود (مثل `DATETIME` دیتابیس) آن را به وقت تهران (`+03:30`) بخوان.
  14. `parseDateTime(mixed $raw): ?string`:
      - `null` یا `''` یا فقط فاصله → `null`.
      - غیر از `string` یا شامل `"\0"` → `DomainException('تاریخ و ساعت واردشده معتبر نیست.')`.
      - تبدیل ارقام فارسی/عربی به انگلیسی و `trim`.
      - **پشتیبانی از ورودی شمسی** (سال `1300..1599`): فرمت `YYYY/MM/DD HH:MM` یا `YYYY-MM-DD HH:MM` (با ثانیه اختیاری `:SS` و جداکننده فاصله یا `T`). اگر نامعتبر بود (مثلاً `1404/12/30` یا `1405/07/31` یا ساعت `24:00` یا دقیقه `60`) → `DomainException`. در صورت اعتبار، تبدیل به میلادی با `toGregorian` و خروجی `'Y-m-d H:i:s'`.
      - **سازگاری با ورودی میلادی** (سال `1900..2200`): برای اینکه تست‌های خودکار قبلی (`phase4d-coupons.php` و `phase4d-homepage.php`) بدون خطا ادامه دهند، دقیقاً با `DateTimeImmutable::createFromFormat` (با `!` و چک `getLastErrors()` و تطابق دقیق فرمت) فرمت‌های `Y-m-d\TH:i`، `Y-m-d\TH:i:s`، `Y-m-d H:i`، `Y-m-d H:i:s` را هم بپذیر و `'Y-m-d H:i:s'` برگردان (تاریخ‌های جعلی مثل `2026-02-30` همچنان رد شوند!).
      - هر چیز دیگر → `DomainException('تاریخ و ساعت واردشده معتبر نیست.')`.

### ج) توابع کمکی کوتاه در `src/helpers.php`
در `src/helpers.php` (کنار `fa_num` و `toman`) اضافه کن:
- `fa_date(?string $value, bool $withMonthName = false): string`
- `fa_datetime(?string $value, bool $withWeekday = false, bool $withMonthName = true): string`
- `fa_year(): string` (سال شمسی جاری با ارقام فارسی، مثلاً `۱۴۰۵`)

### د) به‌روزرسانی `Coupon.php` و `HomepageAdmin.php` و `AdminController.php`
- `Coupon::date()` و `HomepageAdmin::parseDateTime()` هر دو مستقیماً از `Jalali::parseDateTime($raw)` استفاده کنند (تا هم تاریخ شمسی فرم‌ها و هم تاریخ‌های تست‌های قبلی دقیق پشتیبانی شوند).
- `Coupon::serverNow($pdo)` و `HomepageAdmin::serverNow($pdo)`: زمان `NOW()` دیتابیس را بخوانند و با `Jalali::formatDateTime($now, true, true)` به شمسی فارسی برگردانند (و در ویو کنارش بنویسند `به وقت تهران`).

---

## ۳. تبدیل تمام تاریخ‌های نمایشی در کل سایت به شمسی

تمام موارد زیر را به‌روزرسانی کن تا **هیچ تاریخ میلادی در هیچ صفحه‌ای از سایت یا پنل ادمین** دیده نشود (و از `dir="ltr"` روی تاریخ‌های شمسی فارسی خودداری کن تا چپ‌به‌راستِ اشتباه نشوند):

1. `src/views/partials/footer.php` (خط ۸۱): `© <?= e(fa_year()) ?> گیسو بیوتی — تمامی حقوق محفوظ است.` (به جای `date('Y')`).
2. `src/views/pages/account-dashboard.php` (خط ۲۵): `fa_datetime($order['created_at'])` (یا `fa_date` — `fa_datetime` با نام ماه یا `fa_datetime(..., false, false)` خوانا و کامل است).
3. `src/views/pages/account-orders.php` (خط ۱۷): `fa_datetime($order['created_at'])`.
4. `src/views/pages/account-order-detail.php` (خط ۱۱): `fa_datetime($order['created_at'])`.
5. `src/views/admin/orders-list.php` (خط ۳۲): `fa_datetime($order['created_at'])`.
6. `src/views/admin/order-detail.php` (خط ۱۵): `<strong>تاریخ:</strong> <?= e(fa_datetime($order['created_at'], true, true)) ?>`.
7. `src/views/admin/users-list.php` (خط ۸): `عضویت: <?= e(fa_datetime($user['created_at'])) ?>`.
8. `src/views/admin/coupons-list.php` (خط ۱۳): `شروع: <?= e($coupon['starts_at'] ? fa_datetime($coupon['starts_at']) : 'بدون محدودیت') ?> · پایان: <?= e($coupon['ends_at'] ? fa_datetime($coupon['ends_at']) : 'بدون محدودیت') ?>`.
9. `src/views/admin/homepage.php`:
   - در تب `banners` (اگر `starts_at` یا `ends_at` غیرخالی است) و در تب `deals`، بازه زمانی را با `fa_datetime` نمایش بده (`شروع: ... · پایان: ...`).
10. همچنین `src/views/` را دوباره grep کن و اگر هر جای دیگری تاریخ/ساعت میلادی چاپ می‌شد، آن را هم با `fa_date` / `fa_datetime` شمسی کن.
11. *(نکته: در `src/views/pages/product.php` و `product-card.php` که `strtotime($product['created_at'])` صرفاً برای تشخیص برچسب «جدید» در ۳۰ روز گذشته استفاده می‌شود و چیزی چاپ نمی‌کند، نیازی به تغییر نیست چون PHP و MySQL هر دو روی `+03:30` هستند.)*

---

## ۴. انتخاب‌گر تاریخ و ساعت شمسی چرخان (شبیه تایمر گوشی سامسونگ One UI)

تمام `<input type="datetime-local">`ها را در ۳ فرم زیر حذف کن و با یک **فیلد انتخاب تاریخ و ساعت چرخان شمسی (غیرتایپی)** جایگزین کن:
- `src/views/admin/coupon-form.php` (`starts_at` و `ends_at` — هر دو اختیاری)
- `src/views/admin/homepage-banner-form.php` (`starts_at` و `ends_at` — هر دو اختیاری)
- `src/views/admin/homepage-deal-form.php` (`starts_at` و `ends_at` — هر دو اجباری `required`)

### الف) ساختار فایل‌ها
1. `src/views/partials/jalali-picker-field.php` — پارشیال قابل استفاده مجدد برای هر فیلد تاریخ/ساعت (ورودی‌ها: `$pickerName`, `$pickerLabel`, `$pickerValue` (مقدار میلادی از DB یا `null`), `$pickerRequired` (bool), `$pickerPairWith` (اختیاری، مثلاً `'starts_at'` برای `ends_at`)).
   - یک `<input type="hidden" name="<?= e($pickerName) ?>" value="<?= e(Jalali::toInputValue($pickerValue)) ?>" data-jwp-value<?= $pickerRequired ? ' data-jwp-required="1"' : '' ?><?= $pickerPairWith ? ' data-jwp-after="' . e($pickerPairWith) . '"' : '' ?>>`.
   - یک `<button type="button" class="admin-input jwp-trigger" data-jwp-trigger data-jwp-label="<?= e($pickerLabel) ?>" data-jwp-now="<?= e(Jalali::nowInputValue()) ?>" aria-haspopup="dialog">` که:
     - مقدار نمایشی فارسی را نشان می‌دهد (مثلاً `چهارشنبه ۲۵ آذر ۱۴۰۵ · ۲۲:۴۷` یا در حالت خالی `انتخاب تاریخ و ساعت` با کلاس `jwp-placeholder`).
     - یک آیکون کوچک تقویم SVG داخلش دارد.
     - **هیچ فیلد متنی قابل تایپ ندارد** تا روی گوشی کیبورد باز نشود و انتخاب فقط با لمس/چرخاندن باشد.
   - برای فیلدهای اختیاری (`!$pickerRequired`)، وقتی مقدار پر است یک دکمه کوچک `<button type="button" class="jwp-clear-inline" data-jwp-clear aria-label="پاک کردن">×</button>` کنار دکمه (داخل wrapper `.jwp-field`) نمایش داده شود.
   - یک `<p class="admin-error jwp-error" data-jwp-error hidden role="alert"></p>` برای خطای خالی‌ماندن فیلد اجباری هنگام ثبت فرم.
2. `public/assets/css/jalali-wheel-picker.css` و `public/assets/js/jalali-wheel-picker.js` — در `src/views/layouts/admin.php` با `asset()` بارگذاری شوند (اسکریپت با `defer`).

### ب) طراحی و حس‌وحال دقیق شبیه تایمر/ساعت گوشی سامسونگ (One UI)
- **پس‌زمینه (Backdrop):** تمام‌صفحه، `rgba(24, 16, 20, 0.45)` با `backdrop-filter: blur(4px)`. کلیک روی پس‌زمینه یا زدن `Escape` پنجره را می‌بندد.
- **پنجره (`.jwp-dialog`):**
  - روی موبایل (`@media (max-width: 600px)`): **Bottom Sheet** چسبیده به پایین صفحه، عرض `100%`، `border-radius: 28px 28px 0 0`، همراه یک دستگیره (handle bar) کوچک وسط بالا و فاصله امن `padding-bottom: max(18px, env(safe-area-inset-bottom))`.
  - روی دسکتاپ: **Modal** وسط صفحه، `width: min(440px, calc(100% - 24px))`، `border-radius: 28px`، سایه نرم.
  - پس‌زمینه سفید تمیز (`#fff`) و رنگ‌بندی هماهنگ با پنل (`#35242c` متن، `#df4b85` رنگ تاکیدی، `#f8edf1` نوار انتخاب وسط).
  - در تمام اندازه‌ها (از جمله عرض `390px`) **هیچ اسکرول افقی** نداشته باشد.
- **هدر پنجره:**
  - عنوان فیلد (مثلاً «زمان شروع») + تگ کوچک «به وقت تهران».
  - نمایش زنده و بزرگ‌تر تاریخ و ساعت انتخاب‌شده فعلی (مثلاً `چهارشنبه ۲۵ آذر ۱۴۰۵ — ۲۲:۴۷`) که همزمان با چرخاندن چرخ‌ها به‌روز می‌شود.
- **چرخ‌های چرخان (Scroll-Snap Wheel Drums):**
  - ارتفاع هر ردیف: `44px` یا `48px` (ثابت و یکسان در CSS و JS).
  - ارتفاع نمای هر چرخ: `5 × itemHeight` (مثلاً `220px` تا `240px`) با `padding-block: 2 × itemHeight` تا اولین و آخرین گزینه دقیقاً وسط بنشینند.
  - `overflow-y: auto; scroll-snap-type: y mandatory; -webkit-overflow-scrolling: touch; scrollbar-width: none;` (و مخفی کردن `::-webkit-scrollbar`).
  - هر گزینه: `scroll-snap-align: center; scroll-snap-stop: normal;`.
  - **نوار برجسته وسط (Selection Highlight):** یک `div` با `pointer-events: none`، گوشه‌های گرد (`border-radius: 14px`)، ارتفاع برابر یک ردیف، دقیقاً پشت وسط چرخ‌ها (`background: #f8edf1`).
  - **افکت محوشوندگی بالا و پایین (Fade):** با `mask-image` و `-webkit-mask-image` (گرادیان شفاف به مشکی در وسط و دوباره شفاف) و کلاس‌های `.is-active` (پررنگ، درشت‌تر، رنگ `#35242c` یا `#b82e66`) و `.is-near` (کمی کم‌رنگ‌تر) و بقیه (محوتر و کوچک‌تر) — **دقیقاً حس تایمر گوشی سامسونگ!**
  - **بخش ۱ — ساعت و دقیقه (بالا، مثل تایمر سامسونگ):**
    - این گروه `dir="ltr"` باشد تا **ساعت** سمت چپ و **دقیقه** سمت راست باشد.
    - برچسب‌های کوچک بالای هر ستون: `ساعت` و `دقیقه`.
    - اعداد فارسی دو رقمی درشت (`۰۰` تا `۲۳` و `۰۰` تا `۵۹`) با یک علامت **`:`** درشت و پررنگ دقیقاً وسط دو ستون در ردیف انتخاب‌شده!
  - **بخش ۲ — تاریخ شمسی (پایین، با برچسب‌های `روز`، `ماه`، `سال`):**
    - در جهت `rtl` (روز سمت راست ← ماه وسط ← سال سمت چپ).
    - **سال:** `۱۴۰۳` تا `۱۴۱۵` (اگر مقدار فعلی خارج از این بازه بود، خودکار تا آن سال گسترش یابد).
    - **ماه:** نام کامل فارسی (`فروردین` تا `اسفند`).
    - **روز:** `۰۱` تا `۲۹`/`۳۰`/`۳۱` — با تغییر سال یا ماه، تعداد روزها با همان الگوریتم دقیق Borkowski (`isLeap`) در JS فوراً به‌روز شود و اگر روز انتخابی بیش از سقف جدید بود (مثلاً ۳۱ به ۳۰ یا ۳۰ اسفند ۱۴۰۳ به ۲۹ اسفند ۱۴۰۴)، خودکار روی آخرین روز مجاز تنظیم شود.
  - **تعامل‌پذیری (موبایل + دسکتاپ + کیبورد):**
    - اسکرول لمسی روی گوشی (با debounce کوتاه ~60–80ms برای قفل شدن دقیق روی ردیف نزدیک و آپدیت `.is-active` و خلاصه بالا).
    - چرخ ماوس روی دسکتاپ: هر تیک `wheel` (یا با پشتیبانی trackpad) یک ردیف نرم بالا/پایین برود و از اسکرول صفحه پشت جلوگیری کند.
    - کلیک روی هر ردیف داخل چرخ: آن ردیف با `scrollTo({ top, behavior: 'smooth' })` به وسط بیاید و انتخاب شود.
    - کلیدهای `ArrowUp` / `ArrowDown` هنگام فوکوس روی هر چرخ.
    - هنگام باز شدن پنجره، اسکرول `body` قفل شود و پس از بستن آزاد شود.
  - **مقدار اولیه هنگام باز کردن:**
    - اگر فیلد مقدار دارد → دقیقاً روی همان تاریخ و ساعت باز شود.
    - اگر خالی است و `data-jwp-after` دارد و فیلد مرجع (`starts_at`) در همان فرم مقدار دارد → روی مقدار فیلد مرجع باز شود (تا انتخاب پایان خیلی سریع‌تر باشد).
    - در غیر این صورت → روی زمان فعلی تهران باز شود (محاسبه از `data-jwp-now` یا `Date.now() + 3.5 * 3600 * 1000`).
- **دکمه‌های پایین پنجره:**
  - ردیف کمکی یا کنار هم بدون سرریز در `390px`: «اکنون» (انتقال چرخ‌ها به زمان حال تهران)، «پاک کردن» (فقط برای فیلد اختیاری)، «انصراف»، و دکمه اصلی **«تأیید»**.
  - با کلیک روی «تأیید»: مقدار `YYYY/MM/DD HH:MM` (ارقام انگلیسی) در `input[type="hidden"]` ذخیره، متن خوانای فارسی روی دکمه نمایش و خطای احتمالی پاک و پنجره بسته شود.
- **الزام فیلد در سابمیت فرم:**
  - هنگام `submit` فرم، اگر فیلد `data-jwp-required="1"` مقدار خالی داشت، `e.preventDefault()` بزن، متن خطا `لطفاً زمان را انتخاب کنید.` را نمایش بده و پنجره پیکر همان فیلد را باز کن.
- **نکته روی `coupon-form.php`، `homepage-banner-form.php` و `homepage-deal-form.php`:**
  - متن «زمان فعلی سرور: ...» را به «زمان فعلی (به وقت تهران): `<?= e($serverNow) ?>`» تغییر بده (بدون `dir="ltr"`، و با همان مقدار شمسی فارسی از سرور).

---

## ۵. تست‌ها و CI

1. فایل تست جدید بساز: **`tests/integration/phase4e-jalali-banners.php`** و آن را در `.github/workflows/phase4a-tests.yml` اجرا کن:
   - تست تبدیل دوطرفه (`toJalali` و `toGregorian`) و `isLeap` برای سال‌های ۱۴۰۳ (کبیسه)، ۱۴۰۴، ۱۴۰۵، ۱۴۰۸ (کبیسه):
     - `2024-03-20` ↔ `1403/01/01`
     - `2025-03-20` ↔ `1403/12/30`
     - `2025-03-21` ↔ `1404/01/01`
     - `2026-03-20` ↔ `1404/12/29`
     - `2026-03-21` ↔ `1405/01/01`
     - `2026-12-16` ↔ `1405/09/25`
     - `2029-03-20` ↔ `1408/01/01`
     - `2030-03-20` ↔ `1408/12/30`
   - تست `Jalali::parseDateTime`:
     - پذیرش `1405/09/25 22:47` → `2026-12-16 22:47:00`
     - پذیرش `۱۴۰۵-۰۹-۲۵ ۲۲:۴۷:۳۰` → `2026-12-16 22:47:30`
     - پذیرش سازگاری میلادی `2026-12-19T10:00` → `2026-12-19 10:00:00`
     - رد کردن `1404/12/30 10:00`، `1405/07/31 10:00`، `1405/13/01 10:00`، `1405/09/25 25:00`، `2026-02-30` و null-byte.
   - تست `Jalali::formatDateTime('2026-12-16 22:47:00')` (شامل `۱۴۰۵` و `۲۵` و `آذر` و `۲۲:۴۷` و بدون `2026`).
   - تست ذخیره `Coupon::save` و `HomepageAdmin::saveDeal` با تاریخ‌های شمسی و تأیید ذخیره میلادی معادل در DB (و پاکسازی در `finally`).
   - تست اتصال MySQL از طریق `Database::connection()` (یا بررسی کد `SELECT @@session.time_zone === '+03:30'`).
   - تست رندر `src/views/partials/home-banner.php`: وجود `object-fit: contain` (یا `object-fit:contain`) و عدم وجود `object-fit: cover` / `object-fit:cover`.
2. در **`tests/browser/admin-cart-session.cjs`**:
   - یک چک کوتاه در `/admin/coupons/new` (در عرض موبایل `390×844`) اضافه کن:
     - اطمینان از نبود `<input type="datetime-local">`
     - کلیک روی `[data-jwp-trigger]` اول ← اطمینان از باز شدن `.jwp-dialog` و نبود اسکرول افقی
     - کلیک روی دکمه تأیید داخل پیکر ← اطمینان از پر شدن `input[name="starts_at"]` با الگوی شمسی (`/^14\d\d\/\d\d\/\d\d \d\d:\d\d$/`)
     - کلیک روی دکمه پاک کردن ← اطمینان از خالی شدن مجدد `input[name="starts_at"]`.
   - اطمینان از اینکه همه تست‌های قبلی (از جمله ساخت کوپن `browser-۱۲`، تست‌های فاز ۴B/۴C/۴D) و چک **`Phase 4A verification`** روی PR کاملاً **سبز** هستند.

---

## گزارش نهایی در PR

در توضیحات PR به صورت کوتاه و فارسی بنویس:
- فهرست فایل‌های اضافه/ویرایش‌شده
- نتیجه تست‌ها و وضعیت چک `Phase 4A verification`
- تأیید اینکه هیچ تغییر جدیدی در دیتابیس یا `public/uploads/.htaccess` انجام نشده است.
