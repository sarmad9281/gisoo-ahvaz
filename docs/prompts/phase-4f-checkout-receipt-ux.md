# فاز 4F — ساده‌سازی و جذاب‌سازی فرآیند سفارش، اجباری کردن رسید پیش از ثبت، سقف ۱.۵ مگابایت رسید و کوچک‌تر کردن فونت فروشگاه

این سند دستور دقیق پیاده‌سازی برای مخزن `sarmad9281/gisoo-ahvaz` («گیسو بیوتی») روی **PHP 8.2 / MySQL 5.7+ / MariaDB 10.11** (هاست اشتراکی DirectAdmin نت‌افراز) است.

> **قوانین ثابت و خطوط قرمز:**
> - **هیچ تغییری در دیتابیس ندهید** (`database/schema.sql` و پوشه `database/migrations/` دست نخورند).
> - **به `public/uploads/.htaccess` و `deploy/` دست نزنید.**
> - **به چیدمان کلی فروشگاه و ظاهر/فونت پنل مدیریت (`src/views/layouts/admin.php`) دست نزنید.** کوچک‌تر کردن فونت **فقط برای فروشگاه** است.
> - **سقف حجم `ProductImageStorage` (عکس محصول، بنر، استوری) باید ۵ مگابایت بماند** — فقط **رسید پرداخت** (`ReceiptStorage`) به **۱.۵ مگابایت** تغییر می‌کند.
> - **بدون فشرده‌سازی خودکار عکس رسید در مرورگر:** اگر فایل از ۱.۵ مگابایت بیشتر بود، مستقیم و با پیام واضح رد شود.
> - **کد پستی ۱۰ رقمی برای همه شهرها (هم پیک اهواز و هم پست) همچنان اجباری بماند.**
> - **کاملاً آفلاین:** هیچ CDN، فونت، کتابخانه یا اسکریپت خارجی اضافه نکنید. از `innerHTML` با داده‌های کاربر یا پاسخ سرور استفاده نکنید (فقط `textContent`).
> - **کلیدواژه‌های تست مرورگر فعلی (`tests/browser/admin-cart-session.cjs`) در حالت بسته بودن فروش (`!$ready`) باید حفظ شوند:** `به‌زودی`، `تا فعال‌شدن روش پرداخت، سفارش ثبت نمی‌شود` و نبود هیچ `button.checkout-submit:not([disabled])`.

---

## ۱. تغییر سقف حجم تصویر رسید به ۱.۵ مگابایت

### `src/models/ReceiptStorage.php`
1. مقادیر زیر را دقیقاً به `1_572_864` بایت (`1.5 * 1024 * 1024`) تغییر دهید:
   - `public const MAX_UPLOAD_BYTES = 1_572_864;`
   - `private const MAX_OUTPUT_BYTES = 1_572_864;`
2. هنگام بازکدگذاری (re-encode) رسید در `encodeUploadedTemp()`:
   - حداکثر ضلع هدف را `2400` پیکسل قرار دهید (برای خوانایی کامل رسید بانکی و جلوگیری از بزرگ شدن غیرضروری PNGهای کوچک پس از تبدیل به JPEG).
   - کیفیت‌های `imagejpeg` را `[84, 76, 68, 60, 52]` بگذارید.
3. متن‌های خطای `RuntimeException` در `ReceiptStorage.php` را از عبارت اشتباه کپی‌شده «؛ تصویر قبلی حفظ شد.» پاک کنید و فارسی واضح مخصوص رسید بنویسید:
   - حجم نامعتبر یا `> MAX_UPLOAD_BYTES`: `'حجم تصویر رسید باید حداکثر ۱.۵ مگابایت باشد.'`
   - خروجی `> MAX_OUTPUT_BYTES`: `'حجم خروجی تصویر رسید از ۱.۵ مگابایت بیشتر است؛ لطفاً تصویر کم‌حجم‌تری انتخاب کنید.'`
   - فرمت غیرمجاز: `'فقط تصویر JPEG، PNG یا WebP معتبر برای رسید پذیرفته می‌شود.'`
   - سایر خطاهای خواندن/پردازش نیز بدون عبارت «تصویر قبلی حفظ شد.» و واضح باشند.
4. کنترل‌های امنیتی قبلی (چک `finfo`، `getimagesizefromstring`، `MAX_PIXELS`، `MAX_SIDE`، `assertMemoryAvailable`، ذخیره در پوشه خصوصی بیرون `public_html` با نام رندوم ۶۴ کاراکتری `.jpg` و سطح دسترسی `0600`) **دقیقاً حفظ شوند**.

### `src/controllers/AccountController.php` (`uploadReceipt`)
1. اگر `CONTENT_LENGTH` بیش از `ReceiptStorage::MAX_UPLOAD_BYTES + 262_144` بود و `$_POST` و `$_FILES` خالی بودند (درخواست توسط `post_max_size` سرور بریده شده)، قبل از خطای CSRF، فلش خطای `'حجم تصویر رسید باید حداکثر ۱.۵ مگابایت باشد.'` ثبت و به `/account/orders/{id}` ریدایرکت شود.
2. پس از چک CSRF و مالکیت سفارش، اگر `($file['error'] ?? null)` برابر `UPLOAD_ERR_INI_SIZE` یا `UPLOAD_ERR_FORM_SIZE` بود، یا `($file['size'] ?? 0) > ReceiptStorage::MAX_UPLOAD_BYTES` بود، پیام `'حجم تصویر رسید باید حداکثر ۱.۵ مگابایت باشد.'` داده شود.
3. اگر فایل ارسال نشده بود: `'لطفاً یک تصویر رسید معتبر (حداکثر ۱.۵ مگابایت) انتخاب کنید.'`.
4. `RuntimeException` حاصل از `ReceiptStorage::encodeUploadedTemp()` را به صورت کنترل‌شده بگیرید (فایل ساخته‌شده را در صورت وجود پاک کنید) و پیام فارسی آن (`$e->getMessage()`) را به کاربر نمایش دهید (اما `PDOException` و سایر `Throwable`ها همچنان با `error_log` و پیام عمومی امن مدیریت شوند).
5. **نکته:** `uploadReceipt` باید برای سفارش‌هایی که ادمین رسیدشان را رد کرده (`payment_status === 'rejected'`) و همچنین سفارش‌های قدیمی احتمالی با `unpaid` همچنان فعال بماند.

### `src/views/partials/order-payment.php`
- متن برچسب فایل را به `'تصویر رسید (JPEG، PNG یا WebP — حداکثر ۱.۵ مگابایت)'` تغییر دهید.
- روی `<input type="file" name="receipt">` صفت `data-receipt-max-bytes="1572864"` و در `public/assets/js/app.js` (یا اسکریپت سبک مشترک) بررسی آنی اضافه کنید: اگر `file.size > 1572864` بود، بدون هیچ فشرده‌سازی، مقدار `input` را خالی کند (`''`) و کنار آن پیام خطای واضح قرمز (`role="alert"`) نمایش دهد: `'حجم این تصویر بیشتر از ۱.۵ مگابایت است. لطفاً تصویر کم‌حجم‌تری (یا اسکرین‌شات) انتخاب کنید.'`.

---

## ۲. اجباری کردن آپلود رسید پیش از ثبت سفارش (اتمیک)

**قاعده اصلی:** از طریق مسیرهای وب (`POST /checkout`) **هیچ سفارشی بدون تصویر رسید معتبر و حداکثر ۱.۵ مگابایت ثبت نشود** و موجودی کالا تا قبل از دریافت رسید معتبر کم نشود.

### `src/models/Order.php`
1. امضای `createFromCart` را با دو پارامتر اختیاری در انتها (برای حفظ سازگاری با تست‌های یکپارچه موجود `phase4c-checkout.php` و `phase4d-coupons.php` که مدل را مستقیم صدا می‌زنند) به‌روزرسانی کنید:
   ```php
   public static function createFromCart(
       int $userId,
       array $address,
       array $expectedQuote,
       ?string $receiptFilename = null,
       ?string $trackingCode = null
   ): array
   ```
2. وقتی `$receiptFilename !== null` باشد:
   - مطمئن شوید `ReceiptStorage` بارگذاری شده (`if (!class_exists('ReceiptStorage', false)) require_once __DIR__ . '/ReceiptStorage.php';`).
   - اعتبارسنجی کنید: `if (!ReceiptStorage::isValidFilename($receiptFilename)) { throw new InvalidArgumentException('نام فایل رسید معتبر نیست.'); }`.
   - در همان تراکنش (پس از قفل `SettingsOrderLock`، چک سبد/موجودی/قیمت/کد تخفیف و کسر موجودی):
     - ردیف `orders` با `status = 'awaiting_payment'` و **`payment_status = 'pending'`** درج شود.
     - ردیف `payments` با **`status = 'pending'`**، **`receipt_image = $receiptFilename`** و **`ref_id = $normalizedTracking`** (که با `trim(Checkout::normalizeDigits((string)$trackingCode))` ساخته شده و در صورت خالی بودن `null` است) درج شود.
     - در `meta_json` علاوه بر `source`، `card_number`، `card_owner` و (در صورت وجود) `coupon_id`/`coupon_code`، فیلد **`'receipt_uploaded_at' => Jalali::tehranNow()->format('c')`** ثبت شود.
3. وقتی `$receiptFilename === null` باشد، رفتار قبلی (`unpaid` / `initiated`) دقیقاً حفظ شود تا تست‌های مدل قدیمی نشکنند.

### `src/models/Checkout.php`
- متد عمومی جدید `currentShippingPreview(int $userId): ?array` اضافه کنید که در صورت معتبر بودن پیش‌نمایش ذخیره‌شده در `$_SESSION['_checkout_shipping_preview']` برای همان `$userId` (با ساختار معتبر `token`, `address`, `quote` و `cartItemSnapshot`) آن آرایه را برگرداند و در غیر این صورت `null`. *(هرگز `token` را در URL قرار ندهید؛ فقط از طریق فیلد مخفی فرم در HTML یا پاسخ JSON `no-store` ارسال شود.)*
- متد کمکی `normalizeTrackingCode(mixed $raw): ?string` (یا در `CheckoutController`): خالی → `null`؛ غیررشته یا UTF-8 نامعتبر یا دارای کاراکتر کنترلی یا بیش از ۶۴ کاراکتر → `DomainException('شماره پیگیری معتبر نیست.')`؛ تبدیل ارقام فارسی/عربی به انگلیسی با `Checkout::normalizeDigits` و `trim`.

### `public/index.php` و `src/controllers/CheckoutController.php`
1. یک مسیر جدید در `public/index.php` کنار مسیرهای checkout اضافه کنید:
   ```php
   $router->post('/checkout/coupon', [CheckoutController::class, 'previewCoupon']);
   ```
2. **هدر امنیتی:** روی پاسخ‌های `index()`، `shippingPreview()`، `previewCoupon()` و `placeOrder()` هدر `Cache-Control: private, no-store, max-age=0` ارسال شود.
3. **`GET /checkout` (`index()`):**
   - پارامترهای مورد نیاز ویو: `checkoutSummary`، `cardTransfer`، `checkoutOld`، `checkoutErrors`، `checkoutProvinces`، `savedAddresses` (`Address::forUser($userId)` وقتی کارت آماده است)، `shippingCosts` (`['ahvaz' => Checkout::shippingFor('خوزستان', 'اهواز')['cost'], 'post' => Checkout::shippingFor('تهران', 'تهران')['cost']]`).
   - **پشتیبانی PRG برای قدم ۲ (`?step=2`):**
     - اگر `($_GET['step'] ?? '') === '2'` باشد و `cardTransfer['ready']` و `summary['items'] !== []` باشد و `Checkout::currentShippingPreview($userId)` معتبر باشد و `Checkout::itemSnapshotsMatch($preview['quote']['items'], $summary['items'])` و `(int)$preview['quote']['subtotal'] === (int)$summary['subtotal']` برقرار باشد (و همچنین اگر `coupon_code` دارد هنوز با `Coupon::evaluate` معتبر و با همان تخفیف باشد): صفحه `/checkout` را مستقیم روی **قدم ۲** (`checkoutStep = 2`) با اطلاعات `checkoutPreview` (شامل `token`، `address`، `shipping`، `discount`، `coupon_code`، `total`) رندر کنید — و در این حالت پیش‌نمایش را پاک **نکنید**!
     - در غیر این صورت (ورود معمولی به `/checkout` یا `?step=1` یا تغییر سبد):
       - اگر `($_GET['step'] ?? '') === '2'` بود و سبد/قیمت تغییر کرده بود، فلش راهنما `'سبد خرید یا مبلغ سفارش تغییر کرده است؛ لطفاً نشانی را دوباره تأیید کنید.'` ثبت کنید و `Checkout::clearShippingPreview($userId)` بزنید.
       - در غیر این صورت پیش‌نمایش قبلی را با `Checkout::clearShippingPreview($userId)` بخوانید تا در صورت کلیک روی «ویرایش نشانی»، فیلدها از قبل پر باشند و صفحه روی **قدم ۱** (`checkoutStep = 1`) باز شود.
4. **`POST /checkout/shipping` (`shippingPreview()`):**
   - تشخیص درخواست JSON: بررسی `str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')` یا `strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'`.
   - همان اعتبارسنجی‌های دقیق سمت سرور (CSRF، ورود مشتری، کارت آماده، سبد غیرخالی، `validateAddress` با **کد پستی ۱۰ رقمی اجباری برای همه شهرها**، محاسبه `Checkout::shippingFor`، بررسی `Coupon::evaluate` در صورت وجود کد تخفیف، ذخیره در سشن با `Checkout::rememberShippingPreview`).
   - **در حالت JSON:**
     - خطای احراز هویت → `401` `{ok:false, redirect:'/auth?return_to=%2Fcheckout'}`
     - خطای اعتبارسنجی → `422` `{ok:false, errors:{...}}` (اگر خطای CSRF/عمومی بود `errors:{_form:'...'}`)
     - خطای سرور → لاگ با `$this->logFailure(...)` و `503` `{ok:false, errors:{_form:'سرویس موقتاً در دسترس نیست. لطفاً دوباره تلاش کنید.'}}`
     - موفقیت → `200` شامل `ok:true`، `preview_token`، `address` (همه فیلدهای تمیزشده)، `shipping` (`method`, `label`, `cost`)، `subtotal`، `discount`، `coupon_code`، `total`، `card` (`number`, `owner`).
   - **در حالت HTML (بدون JS یا fallback):**
     - موفقیت → `redirect('/checkout?step=2')` (الگوی PRG تا با رفرش صفحه خطای Confirm Form Resubmission ندهد).
     - خطا → `renderCheckout(..., 422)` روی قدم ۱.
5. **`POST /checkout/coupon` (`previewCoupon()`):**
   - فقط پاسخ JSON (`application/json; charset=utf-8`).
   - چک CSRF (`_token`)، `sessionUserId()`، `Database::connection()`، `Checkout::cardTransferReady()['ready']`، سبد غیرخالی.
   - اگر `coupon_code` خالی باشد: `{ok:true, cleared:true, code:'', discount:0}`.
   - در غیر این صورت `Coupon::evaluate($pdo, $code, (int)$summary['subtotal'], false)` (بدون `FOR UPDATE` و بدون مصرف!).
     - نامعتبر → `422` `{ok:false, error: $evaluated['error']}`.
     - معتبر → `200` `{ok:true, cleared:false, code: $evaluated['code'], discount: (int)$evaluated['discount_toman']}`.
6. **`POST /checkout` (`placeOrder()`):**
   - **اول** چک `CONTENT_LENGTH`: اگر از `ReceiptStorage::MAX_UPLOAD_BYTES + 262_144` بیشتر بود و `$_POST === [] && $_FILES === []`، `flash_set('error', 'حجم تصویر رسید باید حداکثر ۱.۵ مگابایت باشد.')` و `redirect('/checkout?step=2')` (اگر پیش‌نمایش در سشن نباشد خودش به قدم ۱ می‌رود).
   - چک CSRF (`_token`) و ورود مشتری (`sessionUserId()`).
   - چک `Database::connection()` و `Checkout::cardTransferReady()['ready']`.
   - چک `preview_token` از `$_POST['preview_token']` با `shippingPreviewAddress` و `shippingPreviewQuote`.
   - چک `User::findActiveCustomerById($userId)` و `Checkout::cartSummary()` و `validateAddress($address)`.
   - اعتبارسنجی `tracking_code` (اختیاری).
   - **الزام رسید (اجباری):**
     - اگر `$_FILES['receipt']` نبود یا `error === UPLOAD_ERR_NO_FILE` → `flash_set('error', 'برای ثبت سفارش، ابتدا تصویر رسید واریز را انتخاب کنید.')` و `redirect('/checkout?step=2')` (**پیش‌نمایش سشن پاک نشود!**).
     - اگر `error === UPLOAD_ERR_INI_SIZE || error === UPLOAD_ERR_FORM_SIZE` یا `size > ReceiptStorage::MAX_UPLOAD_BYTES` → `flash_set('error', 'حجم تصویر رسید باید حداکثر ۱.۵ مگابایت باشد.')` و `redirect('/checkout?step=2')` (**پیش‌نمایش پاک نشود!**).
     - اگر `error !== UPLOAD_ERR_OK` یا `!is_uploaded_file($tmp)` → `flash_set('error', 'بارگذاری تصویر رسید کامل نشد؛ لطفاً دوباره انتخاب کنید.')` و `redirect('/checkout?step=2')`.
   - پردازش و ذخیره موقت رسید:
     ```php
     $receiptFilename = ReceiptStorage::encodeUploadedTemp($file['tmp_name']);
     ```
     - اگر در این خط `RuntimeException` رخ داد: `flash_set('error', $exception->getMessage())` و `redirect('/checkout?step=2')` (**پیش‌نمایش پاک نشود**).
   - ثبت سفارش و رسید با هم:
     ```php
     $created = Order::createFromCart($userId, $address, $quote, $receiptFilename, $tracking);
     $receiptFilename = null;
     Checkout::clearShippingPreview($userId);
     flash_set('success', 'سفارش و رسید شما با موفقیت ثبت شد! پس از بررسی فروشگاه، آماده‌سازی شروع می‌شود.');
     redirect('/order/success/' . rawurlencode($created['order_no']));
     ```
   - **پاک‌سازی تضمینی فایل یتیم:** در تمام بلوک‌های `catch` (`OrderQuoteChangedException`، `DomainException`، `Throwable`)، اگر `$receiptFilename !== null` بود، با `try { ReceiptStorage::deleteFile($receiptFilename); } catch (Throwable) {}` فایل رسید حذف شود تا هیچ فایلی بدون سفارش روی سرور نماند.
   - روی `OrderQuoteChangedException`: `Checkout::clearShippingPreview($userId)` و فلش `'مبلغ یا اقلام سفارش تغییر کرده است؛ لطفاً دوباره بررسی و تأیید کنید.'` و `redirect('/checkout')`.
   - روی `DomainException`: فلش پیام استثنا و `redirect('/checkout?step=2')` (اگر سبد خالی شده باشد خودش به قدم ۱ می‌رود).
   - روی `Throwable`: حفظ `$this->logFailure('Order placement failed', $exception);` و `$this->renderUnavailable();`.
7. **`src/views/pages/checkout-confirmation.php`:** اگر دیگر مستقیماً رندر نمی‌شود، آن را حذف یا بسیار کوچک نگه دارید (در صورت وجود، همان جریان جدید را حفظ کند و بدون مسیر ثبت سفارش بدون رسید باشد).

---

## ۳. بازطراحی تجربه سفارش: ساده، سریع و سرگرم‌کننده

هدف: حذف حس خسته‌کننده و ۴-مرحله‌ای فعلی و تبدیل آن به یک تجربه **۲-قدمی نرم، تمیز، موبایل‌پسند و دلنشین** (هماهنگ با رنگ‌های صورتی/طلایی/کرم گیسو بیوتی).

### الف) نوار پیشرفت مشترک (۳ گره: `۱. نشانی` — `۲. واریز و رسید` — `۳. ثبت شد!`)
- بالای `checkout.php` (در قدم ۱ فعال روی ۱، در قدم ۲ گره ۱ تیک‌خورده و ۲ فعال) و بالای `order-success.php` (هر ۳ تیک‌خورده).
- خط اتصال با پرشدن نرم (CSS transition) و زیرتیتر صمیمی کوتاه:
  - قدم ۱: `فقط بگو بسته‌ت رو کجا بفرستیم`
  - قدم ۲: `یه قدم تا ثبت نهایی و آماده‌سازی بسته‌ت`
  - موفقیت: `سفارش و رسیدت ثبت شد!`

### ب) قدم ۱ — نشانی و ارسال (خلوت و سریع)
1. **انتخاب سریع شهر / روش ارسال (۲ کارت لمسی کنار هم):**
   - `اهواز · پیک` همراه با هزینه واقعی از `shippingCosts['ahvaz']` (مثلاً `۱۰۰٬۰۰۰ تومان`) — با کلیک، `province = خوزستان` و `city = اهواز` تنظیم می‌شود و خلاصه سفارش زنده به‌روزرسانی می‌شود.
   - `سایر شهرها · پست` همراه با هزینه واقعی از `shippingCosts['post']` (مثلاً `۱۹۵٬۰۰۰ تومان`) — با کلیک، بخش انتخاب استان و شهر باز و آماده می‌شود (اگر قبلاً اهواز بود، شهر خالی یا آماده ویرایش شود).
   - وقتی کاربر «اهواز» را زده، `select[name="province"]` و `input[name="city"]` همچنان داخل فرم هستند (مقدار `خوزستان` و `اهواز`) ولی می‌توان آن‌ها را در یک ردیف فشرده نمایش داد یا جمع کرد و با کلیک روی «تغییر» یا انتخاب «سایر شهرها» کامل باز کرد.
2. **آدرس‌های ذخیره‌شده (فقط وقتی `$savedAddresses !== []`):**
   - کارت‌های فشرده قابل انتخاب (نام گیرنده، شهر، بخشی از آدرس) — با کلیک روی هر کارت، همه فیلدها (نام، موبایل، استان، شهر، کد پستی، آدرس) خودکار پر می‌شوند و کارت پیک/پست نیز هماهنگ می‌شود.
3. **نام و موبایل گیرنده (جمع‌وجور):**
   - اگر هر دو مقدار `recipient_name` و `recipient_mobile` از قبل پر و بدون خطا باشند، به صورت یک خلاصه جمع‌وجور تک‌ردیفه با دکمه `ویرایش` نمایش داده شوند (و با کلیک باز شوند؛ فیلدها همچنان داخل `<form>` باشند و با JS-off مستقیم نمایش داده شوند). اگر خالی یا دارای خطا باشند، مستقیم باز نمایش داده شوند.
4. **فیلدهای اصلی نشانی:** استان/شهر (در صورت غیر اهواز)، **کد پستی (۱۰ رقم، الزامی برای همه شهرها)**، آدرس کامل (`rows="2"`).
5. **بخش‌های جمع‌شو (Accordion با `<details>` یا دکمه تمیز):**
   - `کد تخفیف داری؟` → با باز شدن، فیلد `coupon_code` و دکمه `اعمال` (که با `fetch` به `POST /checkout/coupon` وصل است، پیام موفقیت/خطا را همان‌جا نشان می‌دهد و در خلاصه سفارش خط تخفیف و مبلغ نهایی را زنده به‌روز می‌کند؛ همراه با دکمه کوچک `حذف کد`). اگر کاربر از قبل کد یا خطای کد داشت، خودکار باز بماند.
   - `یادداشت برای سفارش؟ (اختیاری)` → با باز شدن، `textarea[name="note"]` (`rows="2"`). اگر از قبل متن یا خطا داشت، خودکار باز بماند.
6. **دکمه اصلی قدم ۱:** `ادامه به پرداخت` (عرض کامل و واضح).
7. **ستون خلاصه سفارش (`checkout-summary.php`):**
   - جمع‌وجورتر و تمیزتر؛ در موبایل به صورت جمع‌شو (نمایش تعداد اقلام + مبلغ کل در یک نوار بالای فرم که با کلیک باز می‌شود) و در دسکتاپ به صورت ستون کناری چسبان (`sticky`).
   - هزینه ارسال، تخفیف (اگر اعمال شد) و مبلغ نهایی را **زنده** با تغییر پیک/پست و کد تخفیف نمایش دهد (با یک توضیح یک‌خطی که مبلغ نهایی پیش از پرداخت مجدداً توسط سرور تأیید می‌شود).

### ج) قدم ۲ — واریز و ارسال رسید (همان‌جا و شفاف)
1. **خلاصه یک‌خطی نشانی و روش ارسال** (گیرنده، استان/شهر، آدرس، پیک/پست) با دکمه `ویرایش نشانی` (در JS بدون رفرش به قدم ۱ برمی‌گردد؛ در JS-off لینک `/checkout?step=1`).
2. **باکس مبلغ قابل واریز:** ریز جمع اقلام، تخفیف (در صورت وجود)، هزینه ارسال و **مبلغ نهایی برجسته** + دکمه کوچک `کپی مبلغ` (عدد خام انگلیسی به تومان مثل `250000`، با بازخورد `کپی شد ✓`).
3. **کارت بانکی گرافیکی و خوانا (CSS خالص):**
   - شماره کارت به صورت **۴ رقم ۴ رقم** (`dir="ltr"`, ارقام خوانا، با `tabular-nums`) + دکمه واضح `کپی شماره کارت` (کپی ۱۶ رقم بدون فاصله/خط تیره، با بازخورد `کپی شد ✓`).
   - نام صاحب کارت.
   - یادآوری ملایم: `'سفارش تنها پس از ارسال تصویر رسید ثبت می‌شود (برای کالاهای با موجودی محدود، اولویت با اولین رسید ثبت‌شده است).'`
4. **باکس آپلود رسید (`<form method="post" action="/checkout" enctype="multipart/form-data">`):**
   - شامل `csrf_field()` و `<input type="hidden" name="preview_token" value="...">`.
   - ناحیه لمسی بزرگ و شیک (Dropzone / دکمه انتخاب از گالری و پشتیبانی drag & drop در دسکتاپ) برای `<input type="file" name="receipt" accept="image/jpeg,image/png,image/webp" required>`.
   - راهنمای واضح: `'تصویر رسید (JPEG، PNG یا WebP — حداکثر ۱.۵ مگابایت)'`.
   - **بررسی آنی در JS (بدون فشرده‌سازی):**
     - اگر نوع فایل مجاز نبود یا حجم `> 1_572_864` بایت بود → `input.value = ''`، پیام خطای قرمز واضح (`role="alert"`) نمایش داده شود، پیش‌نمایش مخفی بماند، دکمه ثبت غیرفعال بماند.
     - اگر معتبر بود → پیش‌نمایش عکس رسید (`URL.createObjectURL` با `revokeObjectURL` قبلی)، نام فایل و حجم خوانا (مثلاً `۴۲۰ کیلوبایت`)، برچسب سبز `رسید آماده ارسال است ✓` و دکمه `تغییر تصویر`.
   - فیلد تک‌خطی اختیاری: `شماره پیگیری یا چهار رقم آخر کارت (اختیاری)` (`name="tracking_code"`, `maxlength="64"`, `inputmode="numeric"`, `dir="ltr"`).
   - **دکمه اصلی نهایی:** `ثبت نهایی سفارش و ارسال رسید`
     - وقتی JS فعال است و هنوز رسید معتبر انتخاب نشده، `disabled` باشد و متن راهنمای کوتاهی زیرش بنویسد: `'ابتدا تصویر رسید واریز را انتخاب کن تا سفارش ثبت شود.'` (در HTML خام بدون JS، صفت `required` روی فایل و چک PHP جلوی ثبت بدون رسید را می‌گیرد).
     - هنگام submit، دکمه غیرفعال شود و متن آن به `'در حال ثبت سفارش...'` تغییر کند تا از ارسال تکراری جلوگیری شود.
   - نمایش پیام‌های فلش خطا درست بالای فرم رسید (تا اگر از سرور خطایی برگشت، کاربر فوراً آن را ببیند).

### د) صفحه موفقیت (`src/views/pages/order-success.php`)
- نوار پیشرفت ۳-مرحله‌ای که هر ۳ مرحله آن تیک خورده‌اند.
- افکت جشن بسیار سبک و زیبا با **CSS خالص** (انیمیشن ظاهر شدن تیک + چند ذره کوچک صورتی/طلایی که یک بار آرام پخش می‌شوند و در `@media (prefers-reduced-motion: reduce)` غیرفعال می‌شوند).
- کد سفارش (`GS-1405...`) با دکمه `کپی کد سفارش` (بازخورد `کپی شد ✓`).
- پیام دوستانه وقتی `payment_status === 'pending'`: `'رسیدت با موفقیت رسید! فروشگاه بررسیش می‌کنه و خیلی زود آماده‌سازی شروع می‌شه.'`.
- نمایش پیش‌نمایش رسید (از `order-payment.php` موجود) و دکمه‌های `پیگیری سفارش` و `ادامه خرید`.

---

## ۴. کوچک‌تر و ظریف‌تر کردن فونت و سایز **فقط در فروشگاه**

1. در `src/views/layouts/main.php` روی `<body>` کلاس `storefront` را همیشه اضافه کنید (در کنار `has-support-fab` در صورت فعال بودن):
   ```php
   <body class="storefront<?= $supportFabVisible ? ' has-support-fab' : '' ?>">
   ```
   - به `src/views/layouts/admin.php` دست نزنید تا سایز پنل مدیریت بدون تغییر بماند.
2. در `src/views/layouts/main.php` فایل `js/checkout.js` را با `defer` فقط در صفحات `checkout.php` و `order-success.php` بارگذاری کنید.
3. در `public/assets/css/style.css` (در انتهای فایل یا بخش مشخص‌شده با کامنت `/* Storefront typography scale */`) مقیاس فونت را **فقط زیر `body.storefront`** یک درجه ظریف‌تر و متعادل‌تر کنید (چون CSS فعلی از `px` استفاده می‌کند):
   - پایه `body.storefront`: `font-size: 13.5px; line-height: 1.75;` و در `@media (min-width: 768px)`: `font-size: 14px;` (به جای `15px` و `16px`).
   - تیترهای اصلی (حدود ۱۵ تا ۲۰٪ کوچک‌تر):
     - `.storefront .hero__title { font-size: clamp(24px, 4.5vw, 38px); }`
     - `.storefront .hero__subtitle { font-size: clamp(13px, 2vw, 15px); }`
     - `.storefront .section__title, .storefront .category-hero__title, .storefront .home-section-heading h1, .storefront .home-section-heading h2, .storefront .home-section-heading h3, .storefront .home-search-results h1 { font-size: clamp(17px, 3vw, 22px); }`
     - `.storefront .product-info__title, .storefront .cart-page__head h1, .storefront .checkout-heading h1, .storefront .account-heading h1, .storefront .order-success h1 { font-size: clamp(19px, 3.8vw, 25px); }`
     - `.storefront .auth-heading h1, .storefront .placeholder-card__title, .storefront .promo__title { font-size: clamp(18px, 3.2vw, 23px); }`
     - `.storefront .brand-wordmark > span { font-size: 24px; }` و در دسکتاپ `28px` (موبایل کوچک `21px`).
   - متن‌ها، دکمه‌ها و کارت‌های رایج (یک درجه جمع‌وجورتر، بدون کاهش ناخوانا):
     - `.storefront .btn { font-size: 12.5px; padding: 10px 18px; }` و `.storefront .btn--lg { font-size: 13.5px; padding: 11px 22px; }`
     - `.storefront .product-card__name { font-size: 13px; }` و `.storefront .price-now { font-size: 14.5px; }` و `.storefront .price-now--lg { font-size: 19px; }`
     - `.storefront .product-info__short, .storefront .product-desc p, .storefront .section__desc, .storefront .category-hero__desc, .storefront .cart-page__head p, .storefront .checkout-heading p { font-size: 13px; }`
     - `.storefront .category-card__name, .storefront .benefit h3, .storefront .product-desc h2 { font-size: 15px; }`
     - `.storefront .footer-title { font-size: 13px; }` و `.storefront .footer-about, .storefront .footer-links a, .storefront .footer-contact li { font-size: 11.5px; }`
   - **کف خوانایی:** هیچ متنی را زیر `11px` نیاورید (برچسب‌های خیلی ریز `9–10px` موجود در `homepage.css` را کوچک‌تر نکنید).
   - توجه: به ترتیب لود CSS در `main.php` دقت کنید (`homepage.css` بعد از `style.css` لود می‌شود)، بنابراین انتخاب‌گرهای `.storefront ...` در `style.css` به دلیل specificity بالاتر (`0,2,0`) به درستی روی `homepage.css` هم اعمال می‌شوند (در صورت نیاز فقط قواعد مربوطه را دقیق چک کنید تا در `checkout.css`، `cart.css` و `account.css` هم override شوند).

---

## ۵. تست‌ها و تایید نهایی (الزامی)

1. فایل تست یکپارچه جدید **`tests/integration/phase4f-checkout-receipt.php`** بسازید و آن را در **`.github/workflows/phase4a-tests.yml`** (درست بعد از `phase4e-jalali-banners.php`) اجرا کنید. این تست باید موارد زیر را بررسی و در `finally` تمام داده‌ها و فایل‌های آزمایشی را پاک کند:
   - `ReceiptStorage::MAX_UPLOAD_BYTES === 1_572_864` و `ProductImageStorage::MAX_UPLOAD_BYTES === 5_242_880`.
   - رد شدن فایل `1_572_865` بایتی در `ReceiptStorage::encodeUploadedTemp()` با پیام فارسی شامل `۱.۵` (و بدون ایجاد فایل خروجی).
   - پذیرش فایل JPEG معتبر کوچک در `ReceiptStorage::encodeUploadedTemp()`.
   - ثبت سفارش از طریق `Order::createFromCart($userId, $address, $quote, $receiptFilename, '۱۲۳۴')`:
     - `orders.status === 'awaiting_payment'` و `orders.payment_status === 'pending'` و `orders.stock_state === 'deducted'`.
     - `payments.status === 'pending'`، `payments.receipt_image === $receiptFilename`، `payments.ref_id === '1234'` و `meta_json['receipt_uploaded_at']` دارای افست `+03:30`.
     - موجودی کالا دقیقاً کم شده و سبد خرید خالی شده باشد.
   - رد شدن `Order::createFromCart` وقتی نام فایل رسید نامعتبر باشد (مثلاً `'../evil.jpg'`) و عدم ثبت هیچ ردیفی در `orders`.
   - اعتبارسنجی `Checkout::currentShippingPreview` و رد `POST /checkout` بدون فایل رسید (در تست مرورگر یا از طریق درخواست واقعی HTTP در `admin-cart-session.cjs` یا کنترلر).
2. در **`tests/browser/admin-cart-session.cjs`**:
   - همه assertionهای فعلی (از جمله صفحه `/checkout` در حالت بسته بودن فروش) **سبز بمانند**.
   - اضافه کنید:
     - بررسی عدم وجود اسکرول افقی (`scrollWidth <= innerWidth + 1`) در `/checkout` در عرض `390px`.
     - بررسی اینکه سایز فونت محاسبه‌شده `body.storefront` در فروشگاه `<= 14.5px` است و در `/admin` دست‌نخورده (`>= 14.5px`) باقی مانده است.
     - یک تست کامل End-to-End (یا در یک بخش مجزا با بازگرداندن تنظیمات فروش به حالت بسته در `finally`): ثبت کارت و باز کردن فروش → پر کردن قدم ۱ `/checkout` (تست میان‌بر اهواز و رفتن به قدم ۲ بدون رفرش و تست نمایش کد پستی اجباری) → اطمینان از اینکه در قدم ۲ دکمه ثبت نهایی بدون انتخاب رسید غیرفعال است → انتخاب یک تصویر بزرگ‌تر از ۱.۵ مگابایت و مشاهده خطای ۱.۵ مگابایت → ارسال یک درخواست `POST /checkout` بدون رسید (با `page.request`) و اطمینان از اینکه سفارشی ثبت نمی‌شود → انتخاب یک تصویر JPEG کوچک معتبر و ثبت سفارش و رسیدن به `/order/success/GS-...` → پاک کردن سفارش و رسید آزمایشی و بازگرداندن تنظیمات فروش به بسته در `finally` (تا هیچ تست بعدی تحت تأثیر قرار نگیرد).
     - *(یا اگر ساده‌تر و تمیزتر است، این بخش را به عنوان یک فایل مرورگر جدید یا انتهای `admin-cart-session.cjs` با `try/finally` کامل بنویسید.)*
3. روی یک **PR جدید** به سمت `main` ارسال کنید و صبر کنید چک **Phase 4A verification** کاملاً سبز شود (PR را خودتان ادغام نکنید). در گزارش پایانی فقط فایل‌های تغییرکرده، نتیجه تست‌ها و لینک PR را کوتاه و فارسی بنویسید.
