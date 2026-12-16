# دستور اجرای فاز ۴D (بخش دوم) — مدیریت کد تخفیف و اعمال در تسویه‌حساب

> **مبنا:** شاخه `main` (پس از ادغام PR #81)
> **هدف:** اضافه کردن مدیریت کامل کدهای تخفیف در پنل ادمین (`/admin/coupons`) و پشتیبانی واقعی و تراکنشی از کد تخفیف در صفحه تسویه‌حساب (`/checkout`) — **بدون هیچ تغییر جدیدی در ساختار دیتابیس**.

---

## قوانین کلی و مرز کار

- فقط روی شاخه مجاز همین نشست کار کن و در پایان یک **Pull Request** به `main` باز کن. **PR را خودت merge نکن.**
- **نیازی به تغییر در `database/schema.sql` یا ساخت migration جدید نیست.**
  - جدول `coupons` هم‌اکنون در دیتابیس وجود دارد (`id`, `code`, `type` ENUM(`'percent'`,`'fixed'`), `value`, `min_order_toman`, `max_uses`, `used_count`, `starts_at`, `ends_at`, `is_active`, `created_at`).
  - جدول `orders` ستون `discount_toman` را دارد.
  - جدول `payments` ستون `meta_json` را دارد؛ هنگام ثبت سفارشِ دارای کد تخفیف، `'coupon_id'` و `'coupon_code'` را داخل همین `meta_json` ذخیره کن (در کنار `'source'`، `'card_number'` و `'card_owner'` فعلی).
- به `deploy/`، `tools/`، `public/uploads/.htaccess` و `/malek` دست نزن.
- **سازگاری کامل با تست‌های قبلی (Phase 4B / 4C / 4D-1 / مرورگر):** اگر در `Order::createFromCart` یا `Checkout::rememberShippingPreview` کلیدهای `coupon_code` و `discount_toman` ارسال نشده بودند، به‌طور پیش‌فرض `''` و `0` در نظر گرفته شوند تا هیچ‌کدام از تست‌های قبلی نشکنند.
- همه مسیرهای ادمین با `$this->privateHeaders()` و `$this->requireAdmin()` محافظت شوند.
- همه تغییرات با `POST` و `admin_csrf_field()` / `admin_csrf_verify()` (در ادمین) و `csrf_field()` / `csrf_verify()` (در تسویه‌حساب)، همه کوئری‌ها با PDO prepared statements و همه خروجی‌ها با `e()` باشند.
- از افزودن کتابخانه یا ابزار build جدید خودداری کن. ظاهر صفحات ادمین با همان استایل `src/views/layouts/admin.php`، فارسی روان، RTL و تمیز روی موبایل (۳۹۰px) باشد.

---

## ۱. مدل `src/models/Coupon.php` (و بارگذاری در `src/bootstrap.php`)

یک کلاس `final class Coupon` بساز و در `src/bootstrap.php` (کنار `AdminManagement.php` / قبل از `Checkout.php` و `Order.php`) `require` کن:

1. **`normalizeCode(string $raw): string`**
   - ارقام فارسی/عربی را با `Checkout::normalizeDigits` به انگلیسی تبدیل کن، `trim` بزن و با `strtoupper` به حروف بزرگ ببر.
   - الگوی معتبر هنگام ذخیره توسط ادمین: `/^[A-Z0-9_-]{3,40}$/D`.
2. **`calculateDiscount(string $type, int $value, int $subtotal): int`**
   - تخفیف **فقط روی `subtotal` اقلام** محاسبه می‌شود (نه روی هزینه ارسال).
   - اگر `$subtotal <= 0` → `0`.
   - اگر `$type === 'fixed'` → `min(max(0, $value), $subtotal)`.
   - اگر `$type === 'percent'` → `$pct = min(100, max(0, $value));` و برای جلوگیری کامل از overflow و خطای اعشاری:
     `intdiv($subtotal, 100) * $pct + intdiv(($subtotal % 100) * $pct, 100)`.
   - در غیر این صورت `0`.
3. **`evaluate(PDO $pdo, string $rawCode, int $subtotal, bool $forUpdate = false): array`**
   - کد را نرمال‌سازی کن. اگر خالی است، `['ok' => false, 'error' => 'کد تخفیف را وارد کنید.']`.
   - برای جلوگیری از اختلاف ساعت PHP و MySQL، وضعیت بازه زمانی را مستقیماً در MySQL با `NOW()` بخوان:
     ```sql
     SELECT id, code, type, value, min_order_toman, max_uses, used_count, starts_at, ends_at, is_active,
            (starts_at IS NOT NULL AND starts_at > NOW()) AS not_started,
            (ends_at IS NOT NULL AND ends_at < NOW()) AS is_expired
     FROM `coupons`
     WHERE `code` = :code
     LIMIT 1
     ```
     (اگر `$forUpdate === true`، در انتهای کوئری `FOR UPDATE` اضافه کن.)
   - بررسی‌ها به ترتیب با پیام فارسی واضح:
     - پیدا نشد یا `(int) $row['is_active'] !== 1` → `'کد تخفیف معتبر یا فعال نیست.'`
     - `(int) $row['not_started'] === 1` → `'زمان استفاده از این کد تخفیف هنوز شروع نشده است.'`
     - `(int) $row['is_expired'] === 1` → `'مهلت استفاده از این کد تخفیف به پایان رسیده است.'`
     - `$row['max_uses'] !== null && (int) $row['used_count'] >= (int) $row['max_uses']` → `'ظرفیت استفاده از این کد تخفیف تکمیل شده است.'`
     - `$subtotal < (int) $row['min_order_toman']` → `'حداقل مبلغ خرید برای این کد ' . toman((int) $row['min_order_toman']) . ' است.'`
   - محاسبه `$discount = self::calculateDiscount((string) $row['type'], (int) $row['value'], $subtotal)`.
   - برگرداندن `['ok' => true, 'coupon' => $row, 'code' => (string) $row['code'], 'discount_toman' => $discount]`.
4. **متدهای مدیریتی برای پنل ادمین:**
   - `all(PDO $pdo): array` — تمام کدها مرتب با `ORDER BY id DESC` (به همراه `(starts_at IS NOT NULL AND starts_at > NOW()) AS not_started, (ends_at IS NOT NULL AND ends_at < NOW()) AS is_expired`).
   - `findById(PDO $pdo, int $id): ?array`
   - `serverNow(PDO $pdo): string` — خروجی `SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i')` برای نمایش زمان فعلی سرور در راهنمای فرم ادمین.
   - `save(PDO $pdo, array $input): int` — ایجاد یا ویرایش با اعتبارسنجی کامل:
     - `code`: نرمال‌سازی و تطابق با `/^[A-Z0-9_-]{3,40}$/D`.
     - `type`: فقط `'percent'` یا `'fixed'`.
     - `value`: عدد صحیح نامنفی؛ برای `'percent'` بین `1` تا `100`؛ برای `'fixed'` بین `1` تا `1000000000`.
     - `min_order_toman`: عدد صحیح بین `0` تا `1000000000` (پیش‌فرض `0`).
     - `max_uses`: خالی → `null` (نامحدود)، در غیر این صورت عدد صحیح بین `1` تا `100000000`. (در ویرایش، اگر `max_uses !== null && max_uses < used_count` پیام خطا بدهد «سقف استفاده نمی‌تواند کمتر از تعداد استفاده فعلی باشد.»)
     - `starts_at` / `ends_at`: خالی → `null`؛ در غیر این صورت پذیرش قالب `Y-m-d\TH:i` یا `Y-m-d\TH:i:s` یا `Y-m-d H:i` یا `Y-m-d H:i:s` و تبدیل به `Y-m-d H:i:s` با بررسی تاریخ واقعی (`DateTimeImmutable::createFromFormat` و `getLastErrors()` بدون هشدار/خطا). اگر هر دو پر بودند و `ends_at < starts_at`، خطای `DomainException` بدهد «تاریخ پایان نمی‌تواند قبل از تاریخ شروع باشد.»
     - `is_active`: `1` یا `0`.
     - در صورت خطای تکراری بودن `code` (`SQLSTATE 23000` / کد `1062`)، `DomainException('این کد تخفیف قبلاً ثبت شده است.')` پرتاب کن.
     - نکته: `used_count` هرگز از فرم قابل ویرایش نباشد.
   - `toggleActive(PDO $pdo, int $id): ?bool` — داخل تراکنش با `FOR UPDATE` وضعیت `is_active` را معکوس کن (اگر نبود `null`).
   - `deleteIfUnused(PDO $pdo, int $id): string` — داخل تراکنش با `SELECT id, used_count FROM coupons WHERE id = :id LIMIT 1 FOR UPDATE`:
     - اگر نبود → `'not_found'`
     - اگر `(int) $row['used_count'] > 0` → `'used'` (حذف نکن!)
     - در غیر این صورت حذف کن و `'deleted'` برگردان.

---

## ۲. پنل مدیریت کدهای تخفیف (`/admin/coupons`)

1. **مسیرها در `public/index.php`** (حتماً `new` قبل از `{id}` و `save` قبل از مسیرهای پارامتردار):
   - `GET /admin/coupons` → `[AdminController::class, 'coupons']`
   - `GET /admin/coupons/new` → `[AdminController::class, 'couponForm']`
   - `GET /admin/coupons/{id}` → `[AdminController::class, 'couponForm']`
   - `POST /admin/coupons/save` → `[AdminController::class, 'saveCoupon']`
   - `POST /admin/coupons/{id}/toggle` → `[AdminController::class, 'toggleCouponActive']`
   - `POST /admin/coupons/{id}/delete` → `[AdminController::class, 'deleteCoupon']`
2. **لینک در `src/views/admin/dashboard.php`:**
   - دکمه «مدیریت کدهای تخفیف» (`/admin/coupons`) را به `admin-nav` اضافه کن.
3. **ویوها:**
   - `src/views/admin/coupons-list.php`:
     - هدر با دکمه‌های «داشبورد» و «کد تخفیف جدید» (`/admin/coupons/new`).
     - نمایش `$_SESSION['_admin_notice']` (و پاک کردن آن).
     - در حالت خالی: «هنوز کد تخفیفی ثبت نشده است.»
     - برای هر کد (به‌صورت کارت مرتب و بدون اسکرول افقی روی موبایل ۳۹۰px):
       - کد (`dir="ltr"`), نوع و مقدار (مثلاً `۱۰٪` یا `۵۰٬۰۰۰ تومان`), حداقل خرید (`toman()` یا «ندارد`), مصرف (`fa_num($used)` از `fa_num($max)` یا «نامحدود`), بازه زمانی (`starts_at` / `ends_at` یا «بدون محدودیت`), وضعیت خوانا (`فعال` / `غیرفعال` / `شروع نشده` / `منقضی شده` / `تکمیل ظرفیت`).
       - دکمه‌ها: «ویرایش»، «فعال‌کردن» / «غیرفعال‌کردن» (`POST .../toggle` با `admin_csrf_field()`), و «حذف» (`POST .../delete` با `admin_csrf_field()` و `confirm`؛ فقط وقتی `used_count === 0` نمایش داده شود).
     - یک راهنمای کوتاه در صفحه: «تعداد دفعات استفاده از کد تخفیف هنگام ثبت سفارش شمارش می‌شود و تخفیف فقط روی مبلغ اقلام (بدون هزینه ارسال) اعمال می‌گردد.»
   - `src/views/admin/coupon-form.php`:
     - فرم ساخت/ویرایش با `admin_csrf_field()` و فیلدهای: `code` (`dir="ltr"`, راهنما: حروف انگلیسی، عدد، `-` و `_`، ۳ تا ۴۰ کاراکتر)، `type` (`percent` = درصدی / `fixed` = مبلغ ثابت به تومان)، `value` (عدد)، `min_order_toman` (عدد، تومان)، `max_uses` (عدد اختیاری؛ خالی = نامحدود)، `starts_at` (`datetime-local` اختیاری)، `ends_at` (`datetime-local` اختیاری)، چک‌باکس `is_active`.
     - نمایش زمان فعلی سرور (`$serverNow`) کنار فیلدهای تاریخ تا ادمین بداند ساعت مبنای سرور چیست.
     - در حالت ویرایش، مقدار `used_count` فعلی را به‌صورت فقط‌خواندنی نشان بده.
     - در `saveCoupon` ارقام فارسی/عربی فیلدهای عددی (`value`, `min_order_toman`, `max_uses`) را با `Checkout::normalizeDigits` نرمال کن و در صورت خطای `DomainException` پیام واضح در `$_SESSION['_admin_notice']` بگذار و به فرم برگرد.
4. **نمایش کد تخفیف در جزئیات سفارش (`src/views/admin/order-detail.php`):**
   - کنار نمایش `تخفیف:` (وقتی `(int) $order['discount_toman'] > 0` است)، اگر `!empty($meta['coupon_code'])` بود، کد را هم نشان بده: `(کد: <span dir="ltr">...</span>)`.

---

## ۳. اعمال کد تخفیف در تسویه‌حساب (`/checkout`)

1. **`src/models/Checkout.php`:**
   - در `rememberShippingPreview`: کلیدهای اختیاری `coupon_code` (رشته، پیش‌فرض `''`) و `discount_toman` (عدد صحیح نامنفی، پیش‌فرض `0`) را هم داخل `quote` ذخیره کن.
   - در `shippingPreviewQuote`: اگر `coupon_code` موجود بود باید `is_string` باشد (پیش‌فرض `''`) و اگر `discount_toman` موجود بود باید `is_int` و `>= 0` باشد (پیش‌فرض `0`).
2. **`src/controllers/CheckoutController.php`:**
   - در `index()` و `oldInput()`: کلید `coupon_code` را هم بخوان و از `$previewAddress['coupon_code'] ?? ''` نگه دار تا با کلیک روی «ویرایش نشانی و محاسبه‌ی دوباره» حفظ شود.
   - در `shippingPreview()`:
     - پس از بررسی آدرس و محاسبه `$shipping`، اگر `trim($address['coupon_code']) !== ''`:
       - با `Coupon::evaluate($pdo, $address['coupon_code'], (int) $summary['subtotal'])` بررسی کن.
       - اگر `ok === false` بود، `$errors['coupon_code'] = $eval['error']` و صفحه `checkout` را با کد `422` و حفظ همه ورودی‌ها (از جمله `coupon_code`) رندر کن.
       - اگر `ok === true` بود، `$couponCode = $eval['code']` و `$discount = (int) $eval['discount_toman']` و `$address['coupon_code'] = $couponCode`.
     - در غیر این صورت `$couponCode = ''` و `$discount = 0`.
     - `rememberShippingPreview` را با `coupon_code` و `discount_toman` صدا بزن.
     - مبلغ نهایی `$checkoutTotal = ((int) $summary['subtotal'] - $discount) + (int) $shipping['cost']` (با چک overflow پیش از جمع).
     - متغیرهای `checkoutDiscount` و `checkoutCouponCode` را به `pages/checkout-confirmation` بده.
3. **`src/models/Order.php` (`createFromCart`):**
   - پس از محاسبه `$subtotal` و `$shipping` و بررسی تطابق `subtotal`، `shipping_method`، `shipping_toman` و `items`:
     - `$expectedCoupon = Coupon::normalizeCode((string) ($expectedQuote['coupon_code'] ?? ''));`
     - `$expectedDiscount = (int) ($expectedQuote['discount_toman'] ?? 0);`
     - اگر `$expectedDiscount < 0` یا (`$expectedCoupon === '' && $expectedDiscount !== 0`) → `throw new OrderQuoteChangedException('Order discount quote mismatch.');`
     - اگر `$expectedCoupon !== ''`:
       - داخل همین تراکنش (و **بعد از** قفل `SettingsOrderLock` و `carts`/`cart_items`/`products` برای حفظ ترتیب قفل‌ها و جلوگیری از deadlock) با `Coupon::evaluate($pdo, $expectedCoupon, $subtotal, true)` کوپن را قفل (`FOR UPDATE`) و دوباره ارزیابی کن.
       - اگر `ok === false` → `throw new DomainException($eval['error']);`
       - اگر `(int) $eval['discount_toman'] !== $expectedDiscount` → `throw new OrderQuoteChangedException('Coupon discount changed after preview.');`
       - `$couponId = (int) $eval['coupon']['id'];` و `$couponCode = (string) $eval['code'];` و `$discount = (int) $eval['discount_toman'];`
       - مصرف را به‌صورت اتمیک افزایش بده:
         ```sql
         UPDATE `coupons`
         SET `used_count` = `used_count` + 1
         WHERE `id` = :id AND (`max_uses` IS NULL OR `used_count` < `max_uses`)
         ```
         اگر `rowCount() !== 1` → `throw new DomainException('ظرفیت استفاده از این کد تخفیف تکمیل شده است.');`
     - در غیر این صورت `$couponId = null; $couponCode = null; $discount = 0;`.
     - `$netSubtotal = $subtotal - $discount;` و `$total = $netSubtotal + $shipping['cost'];` (با چک overflow پیش از جمع).
     - در `INSERT INTO orders` مقدار `discount_toman` را `:discount` (به جای `0`) بگذار.
     - در `INSERT INTO payments` داخل `meta_json`، اگر `$couponCode !== null` بود، `'coupon_id' => $couponId` و `'coupon_code' => $couponCode` را هم اضافه کن.
     - نکته: وضعیت سفارش همچنان `'awaiting_payment'` و وضعیت پرداخت `'unpaid'` بماند (هیچ سفارشی بدون بررسی ادمین به‌صورت خودکار `'paid'` نشود).
4. **ویوهای مشتری:**
   - `src/views/pages/checkout.php`: یک فیلد اختیاری «کد تخفیف <small>(اختیاری)</small>» (`name="coupon_code"`, `dir="ltr"`, `maxlength="40"`, `value` از `$old['coupon_code'] ?? ''`, همراه `$fieldInvalid('coupon_code')` و `$fieldError('coupon_code')`) داخل `checkout-field-grid` اضافه کن.
   - `src/views/pages/checkout-confirmation.php`:
     - اگر `$checkoutDiscount > 0` بود، بین «جمع اقلام» و «هزینه‌ی ارسال» یک ردیف نشان بده:
       `تخفیف (کد: <span dir="ltr">...</span>)` → `− <?= e(toman($checkoutDiscount)) ?>`.
   - `src/views/pages/order-success.php`:
     - اگر `(int) ($order['discount_toman'] ?? 0) > 0` بود، یک سطر کوچک نمایش دهد که چقدر تخفیف در این سفارش اعمال شده است (در هماهنگی با چیدمان فعلی).

---

## ۴. تست‌ها و CI

- فایل تست جدید بساز: `tests/integration/phase4d-coupons.php` و آن را در `.github/workflows/phase4a-tests.yml` اجرا کن. موارد زیر را تست کن:
  1. نرمال‌سازی کد (حروف کوچک، فاصله، ارقام فارسی) و محاسبه دقیق تخفیف درصدی (شامل جلوگیری از overflow و گردشدن به پایین `intdiv`) و مبلغ ثابت (سقف به `subtotal` تا مبلغ منفی نشود).
  2. اعتبارسنجی `Coupon::save` (کد نامعتبر، کد تکراری، درصد > ۱۰۰، `ends_at < starts_at`، و کاهش `max_uses` به کمتر از `used_count`).
  3. بررسی `Coupon::evaluate` برای حالات: غیرفعال، شروع‌نشده (`NOW() + INTERVAL 1 DAY`)، منقضی‌شده (`NOW() - INTERVAL 1 DAY`)، کمتر از حداقل خرید (`min_order_toman`)، و ظرفیت تکمیل‌شده (`used_count >= max_uses`).
  4. ثبت کامل سفارش با `Order::createFromCart` همراه کد تخفیف معتبر: بررسی ذخیره `discount_toman`، محاسبه درست `total_toman = subtotal - discount + shipping`، ثبت `coupon_code` در `payments.meta_json`، افزایش `used_count`، و رد شدن سفارش بعدی هنگام تکمیل ظرفیت (`max_uses = 1`).
  5. بررسی `OrderQuoteChangedException` وقتی `discount_toman` در `expectedQuote` با مقدار واقعی فرق دارد یا بدون `coupon_code` ارسال شده است.
  6. بررسی `deleteIfUnused` (رد شدن وقتی `used_count > 0` و حذف موفق وقتی `used_count === 0`) و `toggleActive`.
  7. پاکسازی کامل تمام رکوردهای تستی در `finally` (و بازگرداندن تنظیمات `sales_enabled`/`card_number`/`card_owner` به حالت قبل).
- مطمئن شو چک **`Phase 4A verification`** روی PR به طور کامل **سبز** است.

---

## گزارش نهایی در PR

در توضیحات PR به صورت کوتاه و فارسی بنویس:
- فهرست فایل‌های اضافه/ویرایش‌شده
- نتیجه تست‌ها و وضعیت چک `Phase 4A verification`
- تأیید اینکه هیچ تغییر جدیدی در دیتابیس لازم نیست.
