# دستور اجرای فاز ۴C — مدیریت سفارش‌ها، موجودی، رسید کارت‌به‌کارت و کلید فروش

> **مبنا:** شاخه `main` (پس از PR #74)
> **هدف:** تکمیل چرخه خرید واقعی فروشگاه (کسر و بازگشت موجودی، آپلود خصوصی رسید کارت‌به‌کارت، پنل مدیریت سفارش‌ها، امکان تغییر شماره کارت با snapshot، و کلید امن باز/بسته‌کردن فروش) با کد ساده، تمیز، امن و سازگار با هاست اشتراکی **DirectAdmin (PHP 8.1+ / MySQL 5.7+ / MariaDB 10.2+)**.

---

## قوانین کلی و مرز کار

- فقط روی شاخه مجاز همین نشست کار کن و در پایان یک **Pull Request** به `main` باز کن. **PR را خودت merge نکن.**
- به هاست زنده، دیتابیس زنده، Cron یا تنظیمات سرور هیچ دسترسی/تغییری نده.
- سیستم پیچیده `deploy/release.php`، `deploy/gate/`، `tools/` و `public/uploads/.htaccess` را **دستکاری نکن** و پیچیدگی جدیدی به دیپلوی اضافه نکن. فقط مطمئن شو تست‌های فعلی آن‌ها همچنان سبز می‌مانند.
- جداسازی کامل نشست و دسترسی سه بخش **مشتری (`/account`)**، **ادمین (`/admin`)** و **مالک (`/malek`)** حفظ شود. به `/malek` قابلیت جدیدی اضافه نشود.
- در همه تغییرات ادمین از `admin_csrf_field()` / `admin_csrf_verify()` و در همه تغییرات مشتری از `csrf_field()` / `csrf_verify()` استفاده کن. هیچ تغییری با `GET` انجام نشود.
- همه پرس‌وجوها با PDO و prepared statements، همه خروجی‌ها با `e()`، و همه صفحات ادمین و رسیدها با هدرهای `private, no-store, noindex` باشند.
- از افزودن کتابخانه یا ابزار build جدید (Node/Composer) برای اجرای سایت خودداری کن.

---

## ۱. تغییر دیتابیس (حداقلی و قابل تکرار)

1. فایل migration جدید بساز:
   `database/migrations/2026_12_16_0001_phase4c_orders.sql`
   - دقیقاً به سبک `database/migrations/2026_12_12_0001_phase4b_inventory_version.sql` (سازگار با MySQL 5.7+ و MariaDB 10.2+، بدون نیاز به `DELIMITER`، قابل اجرای مجدد و بی‌خطر در phpMyAdmin).
   - ستون زیر را (اگر وجود نداشت) به جدول `orders` اضافه کند:
     ```sql
     `stock_state` ENUM('none','deducted','restored') NOT NULL DEFAULT 'none' AFTER `payment_status`
     ```
2. همین ستون `stock_state` را در `database/schema.sql` نیز در تعریف جدول `orders` اضافه کن.
3. از ستون‌های موجود `payments.receipt_image`، `payments.ref_id` و `payments.meta_json` استفاده کن و جدول اضافه نساز.

---

## ۲. کلید امن باز/بسته‌کردن فروش و تنظیمات کارت

1. **`Checkout::salesEnabled(?PDO $currentReadPdo = null): bool`**
   - به جای `return false` ثابت، کلید `sales_enabled` را از جدول `settings` بخواند (اگر `$currentReadPdo` داده شد با `Setting::getForUpdate`).
   - **پیش‌فرض همیشه `false` (بسته) است.** فقط اگر مقدار ذخیره‌شده دقیقاً `true` (boolean) باشد، `true` برگرداند.
2. **`Checkout::cardTransferReady(?PDO $currentReadPdo = null): array`**
   - فقط وقتی `ready => true` برگرداند که **هر دو** شرط برقرار باشند:
     1. `self::salesEnabled($currentReadPdo) === true`
     2. `card_number` دقیقاً ۱۶ رقم و `card_owner` معتبر (بین ۲ تا ۱۲۰ کاراکتر، مطابق `AdminSettings::cardPairConfigured`).
   - وقتی `ready => false` است، `card_number` و `card_owner` را حتماً رشته خالی (`''`) برگرداند تا اطلاعات کارت در حالت بسته لو نرود.
   - `reason` را شفاف برگرداند (مثلاً `'sales_closed'` یا `'card_not_configured'` یا `null`).
3. **`AdminSettings` و `/admin/settings` (`src/views/admin/settings.php`)**
   - کلید `sales_enabled` را به تنظیمات مدیریت‌شده اضافه کن و در فرم `/admin/settings` یک چک‌باکس واضح («فعال‌بودن ثبت سفارش و فروش در فروشگاه») بگذار.
   - اگر ادمین خواست فروش را روشن کند ولی پس از اعمال همین فرم، شماره کارت و نام صاحب کارت معتبر ثبت **نشده** باشد، ذخیره را رد کند و خطای فارسی واضح نمایش دهد («برای فعال‌کردن فروش، ابتدا شماره کارت و نام صاحب کارت را ثبت کنید.»).
   - اگر ادمین اطلاعات کارت را پاک کرد (`card_action = 'replace'` با هر دو فیلد خالی)، `sales_enabled` در همان تراکنش به صورت خودکار `false` شود.
   - متن دکمه‌ها و راهنماها را ساده و فارسی روان کن (مثلاً «ذخیره تنظیمات» به جای «ذخیره اتمی تنظیمات»).
4. **امکان تغییر شماره کارت در آینده (با Snapshot)**
   - در `Order::createFromCart`، بعد از `SettingsOrderLock::acquire($pdo)` و بررسی `Checkout::cardTransferReady($pdo)`، شماره کارت و نام صاحب کارتِ همان لحظه را در `payments.meta_json` ذخیره کن:
     ```json
     {"source":"checkout","card_number":"...","card_owner":"..."}
     ```
   - در `AdminSettings`، به جای مسدودکردن تغییر کارت برای تمام سفارش‌های تاریخ، فقط اگر سفارش کارت‌به‌کارت بازِ قدیمی وجود داشته باشد (`status = 'awaiting_payment'` و `payment_status IN ('unpaid','pending','rejected')`) که در `payments.meta_json` آن هنوز `card_number` ذخیره نشده، تغییر کارت را مسدود کن. برای سفارش‌های جدید (که snapshot دارند)، تغییر شماره کارت آزاد است و فقط روی سفارش‌های بعدی اثر می‌گذارد.
   - در `CheckoutController::success` و `AccountController::orderDetail`، اطلاعات کارت را از snapshot ذخیره شده در `payments.meta_json` **همان سفارش** بخوان (نه از تنظیمات جاری، مگر در سفارش‌های قدیمی بدون snapshot)، و فقط زمانی نمایش بده که `status = 'awaiting_payment'` و `payment_status IN ('unpaid','rejected')` باشد.

---

## ۳. رفع باگ تسویه‌حساب و کسر اتمی موجودی

1. **بررسی فعال‌بودن دسته‌بندی:**
   - در `Checkout::cartSummary()` (در `src/models/Checkout.php`)، علاوه بر `product_is_active === 1`، شرط `category_is_active === 1` را هم بررسی کن (اگر `category_is_active` در ردیف `Cart::items()` صفر است، محصول قابل سفارش نباشد).
   - در `Order::createFromCart()` (در `src/models/Order.php`)، کوئری را با `INNER JOIN categories c ON c.id = p.category_id` بنویس و شرط `c.is_active = 1` را هم مثل `p.is_active = 1` چک کن.
2. **جلوگیری از Deadlock و فروش بیش از موجودی:**
   - در `Order::createFromCart()`، پس از `SettingsOrderLock::acquire($pdo)`، ردیف‌های سبد/محصول را به ترتیب صعودی `ORDER BY ci.product_id ASC FOR UPDATE` قفل کن.
   - پس از چک کردن `expectedQuote` و قبل از commit، برای هر قلم معتبر موجودی را کم کن و نسخه موجودی فاز ۴B را هم بالا ببر:
     ```sql
     UPDATE `products`
     SET `stock` = `stock` - :qty, `inventory_version` = `inventory_version` + 1
     WHERE `id` = :id AND `stock` >= :qty
     ```
   - اگر برای هر قلم `rowCount() !== 1` بود، کل تراکنش rollback شود و یک `DomainException` با پیام فارسی روشن («موجودی یکی از محصولات کافی نیست یا تغییر کرده است.») پرتاب شود.
3. **وضعیت اولیه سفارش و پرداخت:**
   - در `orders`: `status = 'awaiting_payment'`، `payment_status = 'unpaid'`، `stock_state = 'deducted'`.
   - در `payments`: `status = 'initiated'`، `receipt_image = NULL`، و `meta_json` شامل `source`، `card_number` و `card_owner`.
   - در `CheckoutController::placeOrder()`، هنگام خطای `DomainException` پیام کنترل‌شده آن را به کاربر نمایش بده (بدون افشای خطای دیتابیس).

---

## ۴. آپلود و مشاهده خصوصی رسید کارت‌به‌کارت

1. **ذخیره‌سازی خصوصی بیرون از Web Root (`src/models/ReceiptStorage.php`):**
   - با همان سخت‌گیری امنیتی `ProductImageStorage`: بررسی خطای آپلود، حجم حداکثر ۵ مگابایت، بررسی MIME واقعی با `finfo`، بررسی `getimagesizefromstring`، محدودیت ابعاد/پیکسل/حافظه، decode با GD و بازکدگذاری به JPEG تازه با نام تصادفی ۶۴ کاراکتری hex (`[a-f0-9]{64}.jpg`). فقط JPEG، PNG و WebP پذیرفته شوند.
   - مسیر ذخیره‌سازی (هرگز داخل `public/` یا `public_html/` یا `shared/uploads/` نباشد):
     - اگر ثابت `GISOO_SHARED_CONFIG` تعریف شده: `dirname(GISOO_SHARED_CONFIG) . '/receipts'`
     - در غیر این صورت: `dirname(__DIR__, 2) . '/storage/receipts'` (روی DirectAdmin می‌شود `app/storage/receipts/` و روی لوکال `storage/receipts/`).
   - قبل از نوشتن، با `realpath` چک کن که پوشه رسیدها زیر `DOCUMENT_ROOT` نباشد. هنگام ساخت پوشه، در صورت نبودن، یک فایل `.htaccess` محافظ با محتوای `Deny from all` / `<IfModule mod_authz_core.c>Require all denied</IfModule>` درون آن بساز.
   - بررسی کن که `deploy/deploy_pull.php`، `deploy/deploy.sh` و `.github/workflows/deploy-ftp.yml` پوشه `app/storage/` را پاک نکنند (در صورت نیاز فقط تست حفظ آن را اضافه کن).
   - `ReceiptStorage` را در `src/bootstrap.php` require کن.
2. **آپلود رسید توسط مشتری:**
   - مسیر: `POST /account/orders/{id}/receipt` (با `csrf_verify()`، بررسی لاگین و مالکیت سفارش).
   - فقط مجاز برای سفارش‌هایی با `status = 'awaiting_payment'` و `payment_status IN ('unpaid', 'rejected')`.
   - اگر `payment_status === 'pending'` بود، با پیام «رسید شما قبلاً ارسال شده و در انتظار بررسی است.» برگردان.
   - فیلدها:
     - `receipt` (فایل تصویر، اجباری)
     - `tracking_code` (شماره پیگیری یا ۴ رقم آخر کارت، اختیاری، حداکثر ۶۴ کاراکتر، نرمال‌سازی ارقام فارسی/عربی، ذخیره در `payments.ref_id`).
   - داخل تراکنش (`SELECT ... FOR UPDATE` روی `orders` و `payments`):
     - `payments.receipt_image = <filename>`
     - `payments.status = 'pending'`
     - `payments.ref_id = <tracking_code or NULL>`
     - در `payments.meta_json`: `receipt_uploaded_at` ثبت شود و `reject_reason` قبلی حذف شود (با حفظ `card_number` و `card_owner`!).
     - `orders.payment_status = 'pending'`
     - فایل جدید اگر تراکنش شکست خورد حذف شود؛ فایل رسید قبلی (اگر وجود داشت و نام معتبر ۶۴hex.jpg داشت) فقط پس از commit حذف شود.
   - در هر دو صفحه `src/views/pages/order-success.php` و `src/views/pages/account-order-detail.php`:
     - وقتی `status = 'awaiting_payment'` و `payment_status IN ('unpaid', 'rejected')`: نمایش کارت snapshotشده + فرم آپلود رسید (و در حالت `rejected`، نمایش دلیل رد رسید از `meta_json['reject_reason']`).
     - وقتی `payment_status = 'pending'` و رسید وجود دارد: پیام «رسید شما ارسال شده و در انتظار تأیید فروشگاه است» + لینک/پیش‌نمایش تصویر از `/account/orders/{id}/receipt`.
     - وقتی `payment_status = 'paid'`: پیام «پرداخت تأیید شده است».
     - در `src/views/pages/account-orders.php` و `account-order-detail.php` برچسب `unpaid` به «در انتظار ارسال رسید» و `pending` به «رسید ارسال‌شده · در انتظار بررسی» واضح شود.
3. **مشاهده رسید (فقط با احراز هویت):**
   - `GET /account/orders/{id}/receipt` → فقط برای صاحب سفارش (مهمان یا کاربر دیگر → 404).
   - `GET /admin/orders/{id}/receipt` → فقط برای ادمین (`requireAdmin()`).
   - اعتبارسنجی نام فایل با `\A[a-f0-9]{64}\.jpg\z` و چک `realpath` داخل پوشه رسیدها.
   - پاک‌کردن بافر خروجی باز قبل از ارسال فایل (`while (ob_get_level() > 0) { ob_end_clean(); }`) تا تصویر خراب نشود.
   - هدرها:
     - `Content-Type: image/jpeg`
     - `Content-Length: <size>`
     - `Cache-Control: private, no-store, max-age=0`
     - `X-Content-Type-Options: nosniff`
     - `X-Robots-Tag: noindex, nofollow`
     - `Content-Disposition: inline; filename="receipt.jpg"`

---

## ۵. پنل مدیریت سفارش‌ها (`/admin/orders`)

1. **مسیرها (در `public/index.php`):**
   - `GET /admin/orders` — لیست سفارش‌ها
   - `GET /admin/orders/{id}` — جزئیات سفارش
   - `GET /admin/orders/{id}/receipt` — نمایش تصویر رسید
   - `POST /admin/orders/{id}/payment` — تأیید یا رد پرداخت
   - `POST /admin/orders/{id}/status` — تغییر وضعیت سفارش
2. **لیست سفارش‌ها (`src/views/admin/orders-list.php`):**
   - صفحه‌بندی ۲۰ تایی، مرتب‌شده از جدید به قدیم (`created_at DESC, id DESC`).
   - فیلتر وضعیت با query string (`filter`):
     - `all` (همه)
     - `review` (منتظر بررسی رسید: `status = 'awaiting_payment' AND payment_status = 'pending'`)
     - `awaiting_payment` (در انتظار ارسال رسید: `status = 'awaiting_payment' AND payment_status IN ('unpaid','rejected')`)
     - `processing` (در حال آماده‌سازی)
     - `shipped` (ارسال‌شده)
     - `completed` (تکمیل‌شده)
     - `cancelled` (لغو یا مرجوع‌شده: `status IN ('cancelled','refunded')`)
   - جستجو (`q`) بر اساس کد سفارش (`order_no`)، موبایل یا نام گیرنده (با prepared statement).
   - نمایش: کد سفارش، نام و موبایل، مبلغ کل، وضعیت سفارش، وضعیت پرداخت، نشانگر «دارای رسید»، تاریخ ثبت، لینک «مشاهده».
3. **جزئیات سفارش (`src/views/admin/order-detail.php`):**
   - نمایش snapshot کامل و **غیرقابل ویرایش** (گیرنده، موبایل، استان/شهر/آدرس/کد پستی، یادداشت مشتری، روش ارسال، اقلام با تعداد و قیمت واحد و جمع خط، جمع کل/تخفیف/ارسال/مبلغ نهایی، کارت snapshotشده، تاریخچه وضعیت).
   - نمایش وضعیت موجودی انبار (`کم شده از انبار` / `برگردانده شده به انبار` / `ثبت نشده`).
   - نمایش بخش پرداخت و رسید: اگر رسید آپلود شده، شماره پیگیری (در صورت وجود) و تصویر رسید از `/admin/orders/{id}/receipt` با لینک باز کردن در تب جدید.
   - اگر `status = 'awaiting_payment'` و `payment_status = 'pending'`: نمایش دو فرم/دکمه برای **تأیید پرداخت** و **رد رسید (با فیلد اختیاری دلیل رد، حداکثر ۳۰۰ کاراکتر)**.
   - نمایش فرم تغییر وضعیت سفارش که **فقط** وضعیت‌های مجاز بعدی را نشان می‌دهد (اگر سفارش در وضعیت نهایی `cancelled` یا `refunded` است، فرم نمایش داده نشود).
4. **منطق تأیید/رد پرداخت (`POST /admin/orders/{id}/payment`):**
   - داخل تراکنش با `SELECT ... FOR UPDATE`:
     - `action = 'approve'`: فقط از `status = 'awaiting_payment'` و `payment_status = 'pending'` → `orders.status = 'processing'`، `orders.payment_status = 'paid'`، `payments.status = 'paid'`، ثبت `reviewed_at` در `meta_json`.
     - `action = 'reject'`: فقط از `status = 'awaiting_payment'` و `payment_status = 'pending'` → `orders.status = 'awaiting_payment'`، `orders.payment_status = 'rejected'`، `payments.status = 'rejected'`، ثبت `reject_reason` و `reviewed_at` در `meta_json`.
     - در غیر این صورت: هیچ تغییری نده و با پیام فارسی واضح redirect کن.
5. **منطق تغییر وضعیت و بازگشت موجودی (`POST /admin/orders/{id}/status`):**
   - انتقال‌های مجاز:
     - `pending` → `awaiting_payment`, `cancelled`
     - `awaiting_payment` → `cancelled`
     - `processing` → `shipped`, `completed`, `cancelled`, `refunded`
     - `shipped` → `completed`, `refunded`
     - `completed` → `refunded`
     - `cancelled` / `refunded` → هیچ انتقالی مجاز نیست (وضعیت نهایی).
   - داخل تراکنش با `SELECT ... FOR UPDATE`:
     - اگر وضعیت جدید `cancelled` یا `refunded` بود و `orders.stock_state === 'deducted'` بود:
       - اقلام `order_items` را با `product_id IS NOT NULL` به ترتیب صعودی `product_id` قفل کن و برای هر قلم:
         ```sql
         UPDATE `products`
         SET `stock` = `stock` + :qty, `inventory_version` = `inventory_version` + 1
         WHERE `id` = :id
         ```
       - سپس `orders.stock_state = 'restored'` کن.
     - اگر وضعیت جدید `refunded` و `orders.payment_status === 'paid'` بود، `orders.payment_status = 'refunded'` و `payments.status = 'refunded'` شود.
     - توجه: اگر درخواست هم‌زمان یا تکراری ارسال شود، به خاطر `FOR UPDATE` و شرط `stock_state === 'deducted'`، موجودی **حداکثر یک بار** برمی‌گردد.
6. **به‌روزرسانی داشبورد ادمین (`src/views/admin/dashboard.php`):**
   - وضعیت واقعی فروش را نشان بده («فروش فعال است» یا «فروش فعلاً بسته است») و متن قدیمیِ «در این نسخه همیشه بسته است» را حذف کن.
   - دکمه «مدیریت سفارش‌ها» (`/admin/orders`) را اضافه کن و در صورت وجود سفارش منتظر بررسی رسید، تعداد آن را کنارش نشان بده.
   - تمام صفحه‌های جدید ادمین روی موبایل (عرض ۳۹۰px) بدون شکستگی و اسکرول افقی اضافی باشند.

---

## ۶. تست‌ها و CI

1. فایل تست جدید بساز: `tests/integration/phase4c-orders.php` و آن را به `.github/workflows/phase4a-tests.yml` اضافه کن تا در CI اجرا شود. موارد زیر را تست کن:
   - اجرای اولین‌بار و دوباره `2026_12_16_0001_phase4c_orders.sql` بدون خطا (idempotent).
   - بسته بودن پیش‌فرض `Checkout::salesEnabled()` حتی بعد از ثبت شماره کارت، و لو نرفتن شماره کارت در حالت بسته.
   - رد شدن فعال‌سازی فروش بدون کارت، و باز شدن آن با کارت + `sales_enabled = true`.
   - خاموش شدن خودکار `sales_enabled` هنگام پاک‌کردن کارت.
   - رد شدن محصولی که دسته‌اش غیرفعال است در `Checkout::cartSummary()` و `Order::createFromCart()`.
   - کسر اتمی موجودی، افزایش `inventory_version`، و ثبت `stock_state = 'deducted'` هنگام ثبت سفارش.
   - تست رقابت هم‌زمان (مثلاً موجودی ۱ و دو سفارش هم‌زمان با `pcntl_fork` → دقیقاً یکی موفق شود و موجودی منفی نشود).
   - ذخیره snapshot کارت در `payments.meta_json` و امکان تغییر شماره کارت در `AdminSettings` پس از ثبت سفارش جدید (در حالی که snapshot سفارش قبلی تغییر نکند).
   - آپلود و اعتبارسنجی رسید (قبول تصویر معتبر و رد فایل غیرتصویری)، ذخیره خارج از `public/`، و بررسی دسترسی (`ReceiptStorage`).
   - تأیید پرداخت (`processing`/`paid`)، رد پرداخت (`awaiting_payment`/`rejected` + دلیل)، و رد شدن تغییر وضعیت‌های غیرمجاز.
   - بازگشت موجودی دقیقاً **یک بار** هنگام لغو/مرجوع (درخواست تکراری موجودی را دو برابر نکند).
2. `tests/integration/phase4a-lock.php` را طوری به‌روزرسانی کن که با رفتار جدید `sales_enabled` (پیش‌فرض بسته، قابل فعال‌سازی در `settings`) سازگار باشد و همچنان سبز شود.
3. اگر `tests/browser/admin-cart-session.cjs` یا `tests/integration/phase4a-cart-session.php` به متن یا وضعیت قدیمی فروش وابسته بود، به‌روزرسانی کن.
4. مطمئن شو تمام تست‌های PHP، MySQL و مرورگر در CI (و `gate-catalog-smoke` و `deploy-tests`) بدون خطا پاس می‌شوند.

---

## گزارش نهایی در PR

در توضیحات PR به صورت کوتاه و فارسی بنویس:
- فهرست فایل‌های اضافه/ویرایش‌شده
- فایل SQL جدید که باید در phpMyAdmin اجرا شود (`2026_12_16_0001_phase4c_orders.sql`)
- نتیجه تست‌ها و وضعیت CI
- هر نکته یا محدودیت باقی‌مانده (اگر وجود داشت)
