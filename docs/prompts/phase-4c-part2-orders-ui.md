# دستور اجرای فاز ۴C (بخش دوم) — رسید خصوصی کارت‌به‌کارت، پنل سفارش‌ها و بازگشت موجودی

> **مبنا:** شاخه `main` پس از ادغام PR #76 (کلید فروش، snapshot کارت، ستون `orders.stock_state` و کسر اتمی موجودی قبلاً ادغام شده‌اند).
> **هدف:** تکمیل دو بخش باقی‌مانده از فاز ۴C:
> 1. آپلود و مشاهده **خصوصی** رسید کارت‌به‌کارت توسط مشتری و ادمین
> 2. **پنل مدیریت سفارش‌ها** (`/admin/orders`) با تأیید/رد پرداخت، تغییر وضعیت سفارش و **بازگشت یک‌باره موجودی** هنگام لغو/مرجوع.

---

## قوانین کلی و مرز کار

- فقط روی شاخه مجاز همین نشست کار کن و در پایان یک **Pull Request** به `main` باز کن. **PR را خودت merge نکن.**
- **نیازی به تغییر جدید در `database/schema.sql` یا migration جدید نیست.** ستون `orders.stock_state` و ستون‌های `payments.receipt_image`، `payments.ref_id` و `payments.meta_json` همین الان در دیتابیس وجود دارند.
- به هاست زنده، `deploy/`، `tools/`، `public/uploads/.htaccess` و `/malek` دست نزن.
- جداسازی کامل نشست **مشتری (`/account`)**، **ادمین (`/admin`)** و **مالک (`/malek`)** حفظ شود.
- همه تغییرات ادمین با `admin_csrf_field()` / `admin_csrf_verify()` و همه تغییرات مشتری با `csrf_field()` / `csrf_verify()` انجام شوند. هیچ تغییری با `GET` مجاز نیست.
- همه پرس‌وجوها با PDO و prepared statements، همه خروجی‌ها با `e()`، و همه صفحه‌های سفارش/ادمین و تصویر رسید با هدرهای `Cache-Control: private, no-store, max-age=0` و `X-Robots-Tag: noindex, nofollow` باشند.
- از افزودن کتابخانه یا ابزار build جدید خودداری کن.

---

## ۱. ذخیره‌سازی خصوصی رسیدها (`src/models/ReceiptStorage.php`)

- فایل جدید `src/models/ReceiptStorage.php` را بساز و در `src/bootstrap.php` require کن.
- برای اعتبارسنجی و پاک‌سازی تصویر، دقیقاً همان سطح امنیت `ProductImageStorage` را رعایت کن:
  - بررسی خطای آپلود PHP و حجم فایل (۱ بایت تا حداکثر ۵ مگابایت / `5_242_880`).
  - بررسی MIME واقعی با `finfo` و `getimagesizefromstring` — فقط `image/jpeg`، `image/png` و `image/webp`.
  - بررسی سقف ابعاد (`8000px` هر ضلع، `24_000_000` پیکسل) و حافظه در دسترس.
  - بازکدگذاری به JPEG تازه با GD (پس‌زمینه سفید برای PNG/WebP، حداکثر ضلع `4000px`، کاهش کیفیت تا سقف ۵ مگابایت) و ذخیره با نام تصادفی ۶۴ کاراکتری hex (`[a-f0-9]{64}.jpg`).
  - در صورت نبود GD/finfo یا خطای ذخیره‌سازی، fail-closed با پیام فارسی واضح.
- **مسیر ذخیره‌سازی (حتماً بیرون از web root و بیرون از `shared/uploads`):**
  - اگر ثابت `GISOO_SHARED_CONFIG` تعریف شده: `dirname((string) GISOO_SHARED_CONFIG) . '/receipts'`
  - در غیر این صورت: `dirname(__DIR__, 2) . '/storage/receipts'` (روی DirectAdmin می‌شود `app/storage/receipts/` و در لوکال `storage/receipts/` که در `.gitignore` است).
  - با `realpath` بررسی کن مسیر نهایی زیر `DOCUMENT_ROOT` (در صورت تنظیم بودن) نباشد.
  - اگر پوشه وجود نداشت با `0755` (یا `0750`) بساز و در صورت نبود فایل `.htaccess` داخل آن، این محتوای محافظ را بنویس:
    ```apache
    <IfModule mod_authz_core.c>
        Require all denied
    </IfModule>
    <IfModule !mod_authz_core.c>
        Order allow,deny
        Deny from all
    </IfModule>
    ```
- متدهای پیشنهادی:
  - `storageDirectory(): string`
  - `isValidFilename(string $name): bool` (regex `\A[a-f0-9]{64}\.jpg\z`)
  - `encodeUploadedTemp(string $temporaryPath): string` (فقط نام فایل مثل `<64hex>.jpg` را برگرداند)
  - `resolvePath(string $filename): ?string` (چک `isValidFilename` + `realpath` داخل `storageDirectory()` + `is_file`)
  - `deleteFile(string $filename): void` (فقط اگر `isValidFilename` معتبر باشد)

---

## ۲. آپلود و مشاهده رسید توسط مشتری (`/account` و `/order/success`)

1. **یکپارچه‌سازی خواندن پرداخت در `Order.php`:**
   - یک متد کمکی مثل `Order::attachLatestPayment(PDO $pdo, array &$order)` یا مشابه اضافه کن تا در هر دو `Order::findByOrderNoForUser` و `Order::findByIdForUser` (و متد جدید `Order::findByIdForAdmin`) اطلاعات آخرین پرداخت `card_transfer` را در فیلدهای مشخص (مثل `payment_id`, `payment_record_status`, `payment_receipt_image`, `payment_ref_id`, `payment_meta_json`) برگرداند.
   - یک متد کمکی `Order::cardDisplayInfo(array $order): array` اضافه کن (برای جلوگیری از تکرار بین `CheckoutController::success` و `AccountController::orderDetail`) که فقط وقتی `status === 'awaiting_payment'` و `payment_status` یکی از `['unpaid', 'rejected']` است، از snapshot `payment_meta_json` (و برای سفارش‌های قدیمی بدون `card_number` از `Setting::get`) کارت معتبر را برگرداند.
2. **مسیر آپلود رسید:** `POST /account/orders/{id}/receipt` (در `public/index.php` و `AccountController::uploadReceipt`)
   - بررسی لاگین مشتری (`$this->requireCustomer`) و معتبر بودن `$id` و `csrf_verify()`.
   - بررسی `$_FILES['receipt']` (اگر خالی یا دچار خطا بود با پیام فارسی واضح برگردان).
   - دریافت `tracking_code` اختیاری (شماره پیگیری یا ۴ رقم آخر کارت، حداکثر ۶۴ کاراکتر، نرمال‌سازی ارقام فارسی/عربی، بدون کاراکتر کنترلی، در صورت خالی بودن `null`).
   - ابتدا چک کن سفارش متعلق به همین کاربر است و قابل دریافت رسید است (`status === 'awaiting_payment'` و `payment_status IN ('unpaid', 'rejected')`):
     - اگر سفارش وجود نداشت یا مال کاربر دیگری بود → 404 (قبل از نوشتن فایل!).
     - اگر `payment_status === 'pending'` بود → flash پیام «رسید شما قبلاً ارسال شده و در انتظار بررسی فروشگاه است.» و redirect.
     - اگر وضعیت دیگری بود → flash خطا و redirect.
   - تصویر را با `ReceiptStorage::encodeUploadedTemp(...)` ذخیره کن.
   - داخل تراکنش با `SELECT ... FOR UPDATE` روی `orders` (با شرط `id` و `user_id`) و آخرین ردیف `payments`:
     - دوباره وضعیت (`status === 'awaiting_payment'` و `payment_status IN ('unpaid', 'rejected')`) را چک کن.
     - نام فایل قبلی `payments.receipt_image` را یادداشت کن.
     - `meta_json` را decode کن (با حفظ `card_number`, `card_owner`, `source`)، `receipt_uploaded_at` (ISO-8601 UTC) اضافه کن و `reject_reason` قبلی را حذف کن.
     - اگر ردیف `payments` با `gateway = 'card_transfer'` موجود بود آپدیت کن (`receipt_image`, `status = 'pending'`, `ref_id`, `meta_json`)؛ وگرنه یک ردیف جدید `payments` درج کن.
     - `orders.payment_status = 'pending'` را آپدیت کن.
     - اگر تراکنش شکست خورد یا rollback شد، فایل جدید را با `ReceiptStorage::deleteFile()` پاک کن.
     - پس از `commit()` موفق، اگر فایل قبلی وجود داشت و با فایل جدید متفاوت بود، آن را پاک کن.
   - پس از موفقیت، flash پیام «رسید با موفقیت ارسال شد و پس از بررسی فروشگاه، وضعیت سفارش به‌روز می‌شود.» و redirect به `/account/orders/{id}` (یا اگر `return_to` دقیقاً `/order/success/<order_no>` همان سفارش بود به همان صفحه؛ از open redirect جلوگیری کن).
3. **مسیر مشاهده رسید مشتری:** `GET /account/orders/{id}/receipt` (در `AccountController::receipt`)
   - اگر کاربر لاگین نبود یا سفارش متعلق به او نبود یا رسید نداشت یا فایل موجود نبود → **404** (بدون لو دادن وجود سفارش!).
   - بافر خروجی باز را پاک کن (`while (ob_get_level() > 0) { ob_end_clean(); }`).
   - هدرها:
     - `Content-Type: image/jpeg`
     - `Content-Length: <filesize>`
     - `Cache-Control: private, no-store, max-age=0`
     - `X-Content-Type-Options: nosniff`
     - `X-Robots-Tag: noindex, nofollow`
     - `Content-Disposition: inline; filename="receipt.jpg"`
   - خروجی فایل با `readfile($path)`.
4. **به‌روزرسانی ویوهای مشتری:**
   - در هر دو `src/views/pages/order-success.php` و `src/views/pages/account-order-detail.php`:
     - در حالت `status === 'awaiting_payment'` و `payment_status IN ('unpaid', 'rejected')`:
       - نمایش اطلاعات کارت (`card_number` و `card_owner`) و مبلغ قابل واریز.
       - اگر `payment_status === 'rejected'` بود، نمایش پیام هشدار «رسید قبلی تأیید نشد؛ لطفاً تصویر رسید معتبر را دوباره ارسال کنید.» و نمایش `reject_reason` (در صورت وجود).
       - نمایش فرم آپلود رسید (`enctype="multipart/form-data"`, `csrf_field()`, `input type="file" name="receipt" accept="image/jpeg,image/png,image/webp" required`, `input name="tracking_code"` اختیاری، دکمه «ارسال رسید پرداخت»).
     - در حالت `payment_status === 'pending'`: پیام «رسید شما ارسال شده و در انتظار تأیید فروشگاه است.» + نمایش تصویر/لینک مشاهده رسید (`/account/orders/{id}/receipt`) در صورت وجود فایل، و نمایش کد پیگیری (در صورت ثبت).
     - در حالت `payment_status === 'paid'`: پیام «پرداخت شما تأیید شده است.»
     - در `order-success.php` دکمه «مشاهده جزئیات سفارش و پیگیری» (`/account/orders/{id}`) هم باشد.
   - در `src/views/pages/account-order-detail.php` و `src/views/pages/account-orders.php`:
     - برچسب وضعیت پرداخت واضح باشد: `unpaid` → «در انتظار ارسال رسید»، `pending` → «رسید ارسال‌شده · در انتظار بررسی»، `paid` → «پرداخت‌شده»، `rejected` → «رسید ردشده»، `refunded` → «بازپرداخت‌شده».
     - در `account-orders.php` وضعیت پرداخت را هم کنار وضعیت سفارش (یا وقتی `awaiting_payment` است) نشان بده تا مشتری ببیند رسید فرستاده یا نه.
   - مطمئن شو پیام‌های `flash_get('success')` / `flash_get('error')` در `account-order-detail.php` و `order-success.php` (یا `layouts/main.php`) نمایش داده می‌شوند و استایل فرم روی موبایل (۳۹۰px) مرتب است.

---

## ۳. پنل مدیریت سفارش‌ها (`/admin/orders`)

1. **مسیرها در `public/index.php`:**
   - `GET /admin/orders` → `[AdminController::class, 'orders']`
   - `GET /admin/orders/{id}` → `[AdminController::class, 'orderDetail']`
   - `GET /admin/orders/{id}/receipt` → `[AdminController::class, 'orderReceipt']`
   - `POST /admin/orders/{id}/payment` → `[AdminController::class, 'reviewOrderPayment']`
   - `POST /admin/orders/{id}/status` → `[AdminController::class, 'updateOrderStatus']`
   *(همه مسیرها در ابتدای کار `$this->requireAdmin()` را صدا بزنند.)*
2. **لیست سفارش‌ها (`GET /admin/orders` + `src/views/admin/orders-list.php`):**
   - صفحه‌بندی ۲۰ تایی (`page`)، مرتب‌شده از جدید به قدیم (`created_at DESC, id DESC`).
   - فیلتر (`filter`) با دکمه/لینک‌های واضح:
     - `all` — همه
     - `review` — منتظر بررسی رسید (`status = 'awaiting_payment' AND payment_status = 'pending'`)
     - `awaiting_payment` — در انتظار ارسال رسید (`status = 'awaiting_payment' AND payment_status IN ('unpaid','rejected')`)
     - `processing` — در حال آماده‌سازی
     - `shipped` — ارسال‌شده
     - `completed` — تکمیل‌شده
     - `cancelled` — لغو / مرجوع‌شده (`status IN ('cancelled','refunded')`)
   - جستجو (`q`) روی `order_no`، `recipient_mobile` یا `recipient_name` (با prepared statement و escape کاراکترهای wildcard `%` و `_`).
   - در هر ردیف/کارت: کد سفارش، نام و موبایل گیرنده، مبلغ کل، وضعیت سفارش، وضعیت پرداخت، نشانگر «دارای رسید» (اگر `receipt_image` دارد)، تاریخ ثبت، و دکمه «مشاهده جزئیات».
   - روی موبایل (۳۹۰px) بدون اسکرول افقی زشت باشد (کارت یا جدول ریسپانسیو).
3. **جزئیات سفارش (`GET /admin/orders/{id}` + `src/views/admin/order-detail.php`):**
   - نمایش اطلاعات کامل و **غیرقابل ویرایش** (snapshot): کد سفارش، تاریخ، وضعیت سفارش، وضعیت پرداخت، وضعیت موجودی (`کم شده از انبار` / `برگردانده شده به انبار` / `ثبت نشده`)، نام و موبایل گیرنده، استان/شهر/آدرس/کد پستی، یادداشت مشتری، روش ارسال، اقلام (نام، تعداد، قیمت واحد، جمع)، جمع اقلام، تخفیف (در صورت > 0)، هزینه ارسال، مبلغ کل، و کارت snapshotشده در `meta_json`.
   - بخش پرداخت و رسید:
     - نمایش شماره پیگیری (`ref_id`) در صورت وجود.
     - اگر رسید دارد: پیش‌نمایش تصویر از `/admin/orders/{id}/receipt` با لینک «باز کردن تصویر کامل» (`target="_blank" rel="noopener"`).
     - اگر `reject_reason` قبلی ثبت شده: نمایش آن.
     - اگر `status === 'awaiting_payment'` و `payment_status === 'pending'`:
       - فرم **تأیید پرداخت** (`POST /admin/orders/{id}/payment`, `action = 'approve'`).
       - فرم **رد رسید** (`POST /admin/orders/{id}/payment`, `action = 'reject'`, فیلد اختیاری `reject_reason` حداکثر ۳۰۰ کاراکتر).
   - بخش تغییر وضعیت سفارش:
     - فقط انتقال‌های مجاز بعدی را در `<select>` (یا دکمه‌ها) نشان بده. اگر وضعیت فعلی `cancelled` یا `refunded` است، بنویس «این سفارش در وضعیت نهایی است و قابل تغییر نیست.»
     - برای گزینه‌های `cancelled` و `refunded` در توضیح فرم بنویس «در صورت کم‌شدن موجودی هنگام ثبت، موجودی کالاها به انبار برگردانده می‌شود.»
4. **مشاهده رسید ادمین (`GET /admin/orders/{id}/receipt`):**
   - پس از `requireAdmin()`، با همان منطق پاک‌کردن بافر و هدرهای امن (بدون لو دادن مسیر دیسک) تصویر را سرو کند؛ در صورت نبود سفارش یا فایل → 404.
5. **تأیید یا رد پرداخت (`POST /admin/orders/{id}/payment` + متد در `Order.php`):**
   - بررسی `requireAdmin()` و `admin_csrf_verify()`.
   - داخل تراکنش با `SELECT ... FOR UPDATE` روی `orders` و آخرین ردیف `payments`:
     - `approve`: فقط از `status === 'awaiting_payment'` و `payment_status === 'pending'` → `orders.status = 'processing'`، `orders.payment_status = 'paid'`، `payments.status = 'paid'`، ثبت `reviewed_at` در `meta_json`.
     - `reject`: فقط از `status === 'awaiting_payment'` و `payment_status === 'pending'` → `orders.status = 'awaiting_payment'`، `orders.payment_status = 'rejected'`، `payments.status = 'rejected'`، ثبت `reject_reason` (trimشده، حداکثر ۳۰۰ کاراکتر، بدون کاراکتر کنترلی) و `reviewed_at` در `meta_json`. (در رد رسید، موجودی **برگردانده نمی‌شود** تا مشتری بتواند رسید جدید بفرستد.)
     - در غیر این صورت: هیچ تغییری نده و با پیام واضح («این سفارش در وضعیت منتظر بررسی پرداخت نیست.») برگردان.
6. **تغییر وضعیت سفارش و بازگشت اتمی موجودی (`POST /admin/orders/{id}/status` + متد در `Order.php`):**
   - بررسی `requireAdmin()` و `admin_csrf_verify()`.
   - نقشه انتقال‌های مجاز:
     - `pending` → `['awaiting_payment', 'cancelled']`
     - `awaiting_payment` → `['cancelled']`
     - `processing` → `['shipped', 'completed', 'cancelled', 'refunded']`
     - `shipped` → `['completed', 'refunded']`
     - `completed` → `['refunded']`
     - `cancelled` / `refunded` → `[]`
   - داخل تراکنش با `SELECT ... FOR UPDATE` روی `orders`:
     - اگر انتقال غیرمجاز بود: rollback و پیام فارسی واضح.
     - اگر `newStatus` یکی از `['cancelled', 'refunded']` بود و `orders.stock_state === 'deducted'` بود:
       - ردیف‌های `order_items` با `product_id IS NOT NULL` را به ترتیب `ORDER BY product_id ASC` بخوان (در صورت تکرار احتمالی `product_id` تعدادها را جمع کن).
       - برای هر کالا:
         ```sql
         UPDATE `products`
         SET `stock` = `stock` + :qty, `inventory_version` = `inventory_version` + 1
         WHERE `id` = :id
         ```
       - `orders.stock_state = 'restored'` کن.
     - اگر `newStatus === 'refunded'` و `orders.payment_status === 'paid'` بود، `orders.payment_status = 'refunded'` و آخرین ردیف `payments` را هم `status = 'refunded'` کن.
     - `orders.status = :new_status` را ذخیره کن.
7. **داشبورد ادمین (`src/views/admin/dashboard.php`):**
   - دکمه «مدیریت سفارش‌ها» (`/admin/orders`) را به منوی اصلی داشبورد اضافه کن.
   - تعداد سفارش‌های منتظر بررسی رسید (`status = 'awaiting_payment' AND payment_status = 'pending'`) را بخوان و اگر بیشتر از ۰ بود، کنار دکمه (یا در کارت وضعیت) نمایش بده (مثلاً `مدیریت سفارش‌ها (۲ منتظر بررسی)`).

---

## ۴. تست‌ها و CI

- فایل تست جدید بساز: `tests/integration/phase4c-receipts-admin.php` و آن را در `.github/workflows/phase4a-tests.yml` اجرا کن. موارد زیر را تست کن:
  1. `ReceiptStorage`: پذیرش تصویر PNG/JPEG معتبر و بازکدگذاری به JPEG با نام ۶۴ کاراکتری hex بیرون از `public/`؛ رد فایل غیرتصویری (مثلاً فایل متنی/PHP)؛ رد نام فایل نامعتبر در `resolvePath` (`../`, `a.php`).
  2. ثبت رسید توسط مشتری: تغییر `payment_status` از `unpaid` به `pending` و ذخیره `ref_id` و `receipt_uploaded_at` با حفظ `card_number`/`card_owner`؛ رد آپلود مجدد در حالت `pending`؛ رد آپلود برای سفارش کاربر دیگر.
  3. رد رسید توسط ادمین (`reject` با دلیل): تغییر به `rejected`، **عدم بازگشت موجودی**، و امکان آپلود رسید جدید توسط مشتری (و حذف دلیل قبلی و فایل رسید قبلی).
  4. تأیید پرداخت (`approve`): تغییر به `processing` و `paid`؛ رد درخواست `approve` تکراری.
  5. تغییر وضعیت‌های مجاز و غیرمجاز (مثلاً رد تغییر از `cancelled` به `processing` یا از `awaiting_payment` به `shipped`).
  6. بازگشت موجودی هنگام `cancelled` و `refunded`: افزایش `stock` و `inventory_version` و تغییر `stock_state` به `restored`؛ اطمینان از اینکه درخواست تکراری یا هم‌زمان موجودی را **دو برابر** برنمی‌گرداند؛ همچنین وقتی سفارشی `stock_state = 'none'` (قدیمی) لغو می‌شود، موجودی تغییر نکند.
  7. هم‌زمان: در صورت نیاز یک بررسی ساده در تست که `deploy_pull.php` پوشه `app/storage/` را دست نمی‌زند (یا بدون تغییر غیرضروری).
  8. پاکسازی کامل ردیف‌ها و فایل‌های موقت تست در `finally`.
- مطمئن شو چک **`Phase 4A verification`** روی PR به طور کامل **سبز** است.

---

## گزارش نهایی در PR

در توضیحات PR به صورت کوتاه و فارسی بنویس:
- فهرست فایل‌های اضافه/ویرایش‌شده
- نتیجه تست‌ها و وضعیت چک `Phase 4A verification`
- تأیید اینکه هیچ تغییر جدیدی در دیتابیس لازم نیست (فقط همان migration فاز ۴B و PR #76 برای اجرای روی هاست کافی است)
