# دستور اجرای فاز ۴D (بخش سوم — پایانی) — مدیریت محتوای صفحه اصلی (بنرها، هایلایت/استوری و تخفیف‌های ویژه)

> **مبنا:** شاخه `main` (پس از ادغام PR #83)
> **هدف:** اضافه کردن مدیریت کامل **بنرها**، **هایلایت‌ها و استوری‌ها**، و **تخفیف‌های ویژه** در پنل ادمین (`/admin/homepage`)، اتصال بنرهای فعال به صفحه اصلی، و یکسان‌سازی قیمت نمایشی کارت تخفیف‌های ویژه با قیمت واقعی سبد خرید — **بدون هیچ تغییر جدیدی در ساختار دیتابیس یا `public/uploads/.htaccess`**.

---

## قوانین کلی و مرز کار

- فقط روی شاخه مجاز همین نشست کار کن و در پایان یک **Pull Request** به `main` باز کن. **PR را خودت merge نکن.**
- **نیازی به تغییر در `database/schema.sql` یا ساخت migration جدید نیست.** هر ۴ جدول `banners`، `homepage_highlights`، `homepage_stories` و `homepage_deals` هم‌اکنون در دیتابیس وجود دارند.
- **به `public/uploads/.htaccess`، `asset()` در `src/helpers.php`، `deploy/`، `tools/` و `/malek` دست نزن.**
- **آپلود تمام تصاویر (بنر، کاور هایلایت، اسلاید استوری)** فقط از طریق همان `ProductImageStorage::encodeUploadedTemp($file['tmp_name'])` انجام شود (که خروجی JPEG بازکدگذاری‌شده را در `uploads/products/<64-hex>.jpg` ذخیره می‌کند و با `.htaccess` فعلی، `asset()` و اسکریپت انتشار Cron روی نت‌افراز ۱۰۰٪ سازگار است).
  - **هرگز** مسیر متنی/رشته‌ای تصویر را از `$_POST` قبول نکن.
  - در ایجاد جدید (بنر یا هایلایت یا اسلاید استوری)، آپلود تصویر الزامی است.
  - در ویرایش (بنر یا هایلایت)، اگر فایل جدیدی انتخاب نشد، تصویر فعلی حفظ شود.
  - برای مدیریت ایمن فایل‌های آپلودشده در کنار تراکنش دیتابیس، از `ProductImageWriteTransaction` (یا حذف با `ProductImageStorage::deleteManaged($path)` در صورت خطای قبل از `COMMIT`) استفاده کن. هنگام حذف رکورد از دیتابیس، مطابق سیاست محافظه‌کارانه فاز ۴B/۴D-1 فایل را روی دیسک `unlink` نکن (تا از حذف فایل در حالت مبهم جلوگیری شود).
- همه مسیرهای ادمین در `AdminController` قرار گیرند تا از همان `$this->privateHeaders()` و `$this->requireAdmin()` یکپارچه استفاده شود.
- همه تغییرات با `POST` و `admin_csrf_field()` / `admin_csrf_verify()`، همه کوئری‌ها با PDO prepared statements و همه خروجی‌ها با `e()` باشند.
- از افزودن کتابخانه یا ابزار build جدید خودداری کن. ظاهر صفحات ادمین با همان استایل `src/views/layouts/admin.php`، فارسی روان، RTL و بدون اسکرول افقی روی موبایل (۳۹۰px) باشد.
- به منطق مالی `Order`، `Coupon` و `Checkout` دست نزن.

---

## ۱. مدل `src/models/HomepageAdmin.php` (و بارگذاری در `src/bootstrap.php`)

کلاس `final class HomepageAdmin` را بساز و در `src/bootstrap.php` (کنار `AdminManagement.php` و `HomepageContent.php`) `require` کن:

- **توابع اعتبارسنجی کمکی مشترک:**
  - `serverNow(PDO $pdo): string` → `SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i')`.
  - `parseDateTime(mixed $raw): ?string` → همانند `Coupon` (خالی → `null`؛ پذیرش `!Y-m-d\TH:i`، `!Y-m-d\TH:i:s`، `!Y-m-d H:i`، `!Y-m-d H:i:s` با بررسی `DateTimeImmutable::getLastErrors()`، رد کردن null-byte و تاریخ‌های نامعتبر مثل `2026-02-30`، خروجی `Y-m-d H:i:s`).
  - `normalizeSortOrder(mixed $raw): int` → نرمال‌سازی ارقام فارسی/عربی، پیش‌فرض `0`، عدد صحیح بین `0` تا `10000`.
  - `normalizeInternalLink(mixed $raw): ?string`:
    - خالی → `null`.
    - UTF-8 معتبر، بدون کاراکتر کنترلی، بدون `\`، طول حداکثر ۲۵۵ کاراکتر.
    - باید دقیقاً با یک `/` شروع شود (`str_starts_with($link, '/') && !str_starts_with($link, '//')`) تا جلوی open redirect و `javascript:`/`data:` کامل گرفته شود (مثلاً `/products` یا `/category/perfume`). در غیر این صورت `DomainException('لینک بنر باید یک مسیر داخلی باشد و با / شروع شود (مثلاً /products).')`.
  - `normalizeText(mixed $raw, int $min, int $max, string $message, bool $required = true): ?string` → بررسی `is_scalar`، UTF-8 معتبر، `trim`، بدون کاراکتر کنترلی، بررسی طول با `Checkout::length`.

- **بنرها (`banners`):**
  - `allBanners(PDO $pdo): array` — مرتب با `ORDER BY position ASC, sort_order ASC, id DESC` (به همراه وضعیت زمانی `(starts_at IS NOT NULL AND starts_at > NOW()) AS not_started, (ends_at IS NOT NULL AND ends_at < NOW()) AS is_expired`).
  - `findBanner(PDO $pdo, int $id): ?array`
  - `saveBanner(PDO $pdo, array $input, ?string $uploadedImagePath): int`:
    - `title`: الزامی، ۲ تا ۲۲۰ کاراکتر.
    - `subtitle`: اختیاری، تا ۵۰۰ کاراکتر (`null` اگر خالی).
    - `link`: `normalizeInternalLink`.
    - `position`: فقط `'hero'` یا `'promo'`.
    - `sort_order`: `normalizeSortOrder`.
    - `is_active`: فقط `'0'` یا `'1'` (در صورت نبودن `'0'`).
    - `starts_at` / `ends_at`: اختیاری؛ اگر هر دو پر بودند `ends_at >= starts_at`.
    - اگر `$id === 0`: `$uploadedImagePath` الزامی است (در غیر این صورت `DomainException('انتخاب تصویر برای بنر جدید الزامی است.')`).
    - اگر `$id > 0`: ردیف را با `FOR UPDATE` بخوان؛ اگر نبود `DomainException('بنر پیدا نشد.')`. اگر `$uploadedImagePath === null`، مقدار فعلی `image` حفظ شود.
    - ذخیره با تراکنش و `ProductImageWriteTransaction` (یا در کنترلر پیش از/حین commit) تا در صورت خطای اعتبارسنجی یا DB قبل از `COMMIT`، فایل جدید پاک شود.
  - `toggleBanner(PDO $pdo, int $id): ?bool`
  - `deleteBanner(PDO $pdo, int $id): bool`

- **هایلایت‌ها و استوری‌ها (`homepage_highlights`, `homepage_stories`):**
  - `allHighlights(PDO $pdo): array` — مرتب با `ORDER BY h.sort_order ASC, h.id ASC` به همراه تعداد اسلایدها `(SELECT COUNT(*) FROM homepage_stories s WHERE s.highlight_id = h.id) AS stories_count`.
  - `findHighlight(PDO $pdo, int $id): ?array`
  - `storiesForHighlight(PDO $pdo, int $highlightId): array` — مرتب با `ORDER BY sort_order ASC, id ASC`.
  - `saveHighlight(PDO $pdo, array $input, ?string $uploadedCoverPath): int`:
    - `title`: الزامی، ۱ تا ۱۶۰ کاراکتر.
    - `sort_order`: `normalizeSortOrder`.
    - `is_active`: `'0'` یا `'1'`.
    - در ایجاد جدید، `$uploadedCoverPath` الزامی است؛ در ویرایش در صورت `null` بودن، کاور قبلی حفظ شود.
  - `toggleHighlight(PDO $pdo, int $id): ?bool`
  - `deleteHighlight(PDO $pdo, int $id): bool` (`ON DELETE CASCADE` اسلایدهایش را هم پاک می‌کند).
  - `addStory(PDO $pdo, int $highlightId, string $uploadedImagePath, ?string $altText, int $sortOrder): int`:
    - داخل تراکنش با `SELECT id FROM homepage_highlights WHERE id = :id FOR UPDATE` هایلایت را قفل کن (اگر نبود `DomainException('هایلایت پیدا نشد.')`).
    - سقف: حداکثر ۱۰ اسلاید برای هر هایلایت (`SELECT COUNT(*) FROM homepage_stories WHERE highlight_id = :id FOR UPDATE >= 10` → `DomainException('هر هایلایت حداکثر ۱۰ اسلاید استوری می‌پذیرد.')`).
    - `alt_text`: اختیاری، تا ۲۵۵ کاراکتر.
    - اگر `$sortOrder === 0`، می‌توانید مقدار بعدی `COALESCE(MAX(sort_order), 0) + 1` یا همان مقدار واردشده (`0..10000`) را ذخیره کنید.
    - استفاده از `ProductImageWriteTransaction` برای ایمنی فایل آپلودشده.
  - `deleteStory(PDO $pdo, int $highlightId, int $storyId): bool` — حذف با `WHERE id = :story_id AND highlight_id = :highlight_id`.

- **تخفیف‌های ویژه (`homepage_deals`):**
  - `allDeals(PDO $pdo): array` — `JOIN products p ON p.id = d.product_id` با نام محصول، `price_toman`، `sale_price_toman`، `stock`، `p.is_active AS product_is_active` و وضعیت زمانی `(d.starts_at > NOW()) AS not_started, (d.ends_at <= NOW()) AS is_expired`؛ مرتب با `ORDER BY d.sort_order ASC, d.id DESC`.
  - `findDeal(PDO $pdo, int $id): ?array`
  - `productOptionsForDeals(PDO $pdo): array` — لیست محصولات (`id`, `name`, `price_toman`, `sale_price_toman`, `stock`, `is_active`) مرتب با `ORDER BY is_active DESC, (sale_price_toman IS NOT NULL AND sale_price_toman > 0 AND sale_price_toman < price_toman) DESC, id DESC`.
  - `saveDeal(PDO $pdo, array $input): int`:
    - `product_id`: عدد صحیح `>= 1`.
    - `starts_at` و `ends_at`: **هر دو الزامی** و `ends_at > starts_at` (در غیر این صورت `DomainException('تاریخ پایان باید بعد از تاریخ شروع باشد.')`).
    - `sort_order`: `normalizeSortOrder`.
    - `is_active`: `'0'` یا `'1'`.
    - داخل تراکنش محصول را بخوان:
      - اگر پیدا نشد → `DomainException('محصول انتخاب‌شده پیدا نشد.')`.
      - بررسی کن محصول قیمت تخفیف واقعی داشته باشد (`$sale = (int) ($product['sale_price_toman'] ?? 0); $price = (int) ($product['price_toman'] ?? 0); if ($price <= 0 || $sale <= 0 || $sale >= $price)` → `DomainException('برای افزودن به تخفیف‌های ویژه، ابتدا در بخش مدیریت محصولات برای این کالا «قیمت با تخفیف» ثبت کنید تا قیمت صفحه اصلی و سبد خرید یکسان باشد.')`).
      - مقدار `discount_percent` را **به‌صورت خودکار** از قیمت واقعی محاسبه کن: `max(1, min(99, (int) round(($price - $sale) * 100 / $price)))`.
    - در صورت خطای تکراری بودن محصول (`SQLSTATE 23000` / کد `1062` روی `uq_homepage_deal_product`)، `DomainException('این محصول هم‌اکنون در فهرست تخفیف‌های ویژه وجود دارد؛ می‌توانید همان مورد را ویرایش کنید.')` پرتاب کن.
  - `toggleDeal(PDO $pdo, int $id): ?bool`
  - `deleteDeal(PDO $pdo, int $id): bool`

---

## ۲. مسیرها و پنل ادمین (`/admin/homepage`)

1. **مسیرها در `public/index.php`** (حتماً مسیرهای ثابت `new` و `save` قبل از `{id}`):
   - `GET /admin/homepage` → `[AdminController::class, 'homepage']`
   - `GET /admin/homepage/banners/new` → `[AdminController::class, 'bannerForm']`
   - `POST /admin/homepage/banners/save` → `[AdminController::class, 'saveBanner']`
   - `GET /admin/homepage/banners/{id}` → `[AdminController::class, 'bannerForm']`
   - `POST /admin/homepage/banners/{id}/toggle` → `[AdminController::class, 'toggleBannerActive']`
   - `POST /admin/homepage/banners/{id}/delete` → `[AdminController::class, 'deleteBanner']`
   - `GET /admin/homepage/highlights/new` → `[AdminController::class, 'highlightForm']`
   - `POST /admin/homepage/highlights/save` → `[AdminController::class, 'saveHighlight']`
   - `GET /admin/homepage/highlights/{id}` → `[AdminController::class, 'highlightForm']`
   - `POST /admin/homepage/highlights/{id}/toggle` → `[AdminController::class, 'toggleHighlightActive']`
   - `POST /admin/homepage/highlights/{id}/delete` → `[AdminController::class, 'deleteHighlight']`
   - `POST /admin/homepage/highlights/{id}/stories/add` → `[AdminController::class, 'addHighlightStory']`
   - `POST /admin/homepage/highlights/{id}/stories/{storyId}/delete` → `[AdminController::class, 'deleteHighlightStory']`
   - `GET /admin/homepage/deals/new` → `[AdminController::class, 'dealForm']`
   - `POST /admin/homepage/deals/save` → `[AdminController::class, 'saveDeal']`
   - `GET /admin/homepage/deals/{id}` → `[AdminController::class, 'dealForm']`
   - `POST /admin/homepage/deals/{id}/toggle` → `[AdminController::class, 'toggleDealActive']`
   - `POST /admin/homepage/deals/{id}/delete` → `[AdminController::class, 'deleteDeal']`
2. **لینک در `src/views/admin/dashboard.php`:**
   - دکمه «محتوای صفحه اصلی» (`/admin/homepage`) را به `admin-nav` اضافه کن.
3. **ویوهای ساده و ریسپانسیو در `src/views/admin/`:**
   - `homepage.php`:
     - سه تب ساده با لینک: `بنرها` (`?tab=banners` — پیش‌فرض)، `هایلایت‌ها و استوری‌ها` (`?tab=highlights`)، `تخفیف‌های ویژه` (`?tab=deals`).
     - دکمه افزودن متناسب با تب فعال.
     - نمایش کارت‌های هر تب با تصویر بندانگشتی (برای بنر و هایلایت)، وضعیت خوانا (فعال/غیرفعال/شروع نشده/منقضی شده)، ترتیب، و دکمه‌های ویرایش / فعال-غیرفعال / حذف (با `confirm` و `admin_csrf_field()`).
     - در تب تخفیف‌های ویژه، یادداشتی بگذار: «قیمت فروش از «قیمت با تخفیف» خود محصول خوانده می‌شود تا قیمت صفحه اصلی و سبد خرید همیشه یکسان باشد.» و اگر محصولی در حال حاضر ناموجود یا غیرفعال است یا قیمت تخفیفش برداشته شده، با یک برچسب کوچک نشان بده.
   - `homepage-banner-form.php`: فرم ساخت/ویرایش بنر (عنوان، زیرعنوان، جایگاه `hero` = بنر اصلی بالای صفحه / `promo` = بنر تبلیغاتی میانی، لینک داخلی اختیاری `dir="ltr"`، تصویر پیش‌نمایش در حالت ویرایش + `input type="file" name="image" accept="image/jpeg,image/png,image/webp"`، ترتیب نمایش، زمان شروع/پایان با `datetime-local` و نمایش `serverNow`، چک‌باکس فعال).
   - `homepage-highlight-form.php`: فرم ساخت/ویرایش هایلایت (عنوان، پیش‌نمایش کاور در حالت ویرایش + `input type="file" name="cover_image" accept="image/jpeg,image/png,image/webp"`، ترتیب، چک‌باکس فعال). **بعد از بستن این فرم** (بدون فرم تودرتو)، در حالت ویرایش یک کارت «اسلایدهای استوری این هایلایت» با لیست اسلایدهای فعلی + دکمه حذف برای هر اسلاید + (اگر کمتر از ۱۰ اسلاید بود) فرم آپلود اسلاید جدید (`story_image`، `alt_text` اختیاری، `sort_order`). در حالت ایجاد بنویس «برای افزودن اسلایدهای استوری، ابتدا هایلایت را ذخیره کنید.»
   - `homepage-deal-form.php`: فرم ساخت/ویرایش تخفیف ویژه (انتخاب محصول از `<select>` که جلوی هر محصول قیمت و درصد تخفیف فعلی یا عبارت «بدون قیمت تخفیف» نمایش داده شود، زمان شروع و پایان الزامی با `datetime-local` و نمایش `serverNow`، ترتیب، چک‌باکس فعال).

---

## ۳. هماهنگی با صفحه اصلی فروشگاه

1. **`src/models/Banner.php`:**
   - در `byPosition(string $position)` وقتی DB متصل است، شرط بازه زمانی را اضافه کن:
     `AND (\`starts_at\` IS NULL OR \`starts_at\` <= NOW()) AND (\`ends_at\` IS NULL OR \`ends_at\` >= NOW())`.
   - در صورت بروز خطای غیرمنتظره (مثل نبود جدول)، مثل `HomepageContent` در `error_log` ثبت کند و `null` برگرداند تا صفحه اصلی کرش نکند.
2. **`src/controllers/HomeController.php`:**
   - در `index()` دو مقدار زیر را هم به `pages/home` بده:
     - `'heroBanner' => Banner::byPosition('hero')`
     - `'promoBanner' => Banner::byPosition('promo')`
3. **`src/views/pages/home.php`:**
   - در حالت `$searchQuery === ''`:
     - اگر `$heroBanner` موجود بود، یک سکشن بنر ساده و تمیز (با `<h2>` تا `<h1>` یکتای صفحه حفظ شود، تصویر با `asset($heroBanner['image'])`، عنوان، زیرعنوان اختیاری و اگر `link` معتبر و غیرخالی داشت دکمه/لینک به `url($heroBanner['link'])`) نمایش بده.
     - اگر `$promoBanner` موجود بود، یک سکشن بنر تبلیغاتی ساده بین بخش‌ها (مثلاً بین `deals` و `newest`) نمایش بده.
     - مطمئن شو هر دو بنر روی موبایل ۳۹۰px هیچ اسکرول افقی ایجاد نمی‌کنند (`max-width: 100%; overflow: hidden; border-radius: ...; object-fit: cover`).
     - *(نکته: بازطراحی کامل و حرفه‌ای ظاهر این بنرها و کل صفحه اصلی در مرحله بعدی انجام می‌شود؛ فعلاً ساده، تمیز و خوانا باشد.)*
4. **اصلاح اختلاف قیمت در `src/views/partials/home-product-card.php`:**
   - قیمت واقعی فروش همیشه از `final_price($product)` خوانده شود و **هرگز** `deal_discount_percent` به‌صورت جداگانه از آن کم نشود (تا قیمت صفحه اصلی همیشه دقیقاً برابر قیمت سبد خرید و تسویه‌حساب باشد).
   - `$origPrice = (int) ($product['price_toman'] ?? 0);` و `$salePrice = final_price($product);`
   - `$realDiscountPercent = $salePrice < $origPrice ? discount_percent($product) : 0;`
   - اگر `$realDiscountPercent > 0` بود، نشان درصد تخفیف با `fa_num($realDiscountPercent)` و خط روی قیمت اصلی `<del><?= toman($origPrice) ?></del>` نمایش داده شود (هم در ردیف تخفیف‌های ویژه و هم در کارت‌های معمولی دارای `sale_price_toman`).
   - شمارش معکوس (`deal-countdown`) همچنان برای کارت‌های `$isDeal && !empty($product['deal_ends_at_ts'])` نمایش داده شود.

---

## ۴. تست‌ها و CI

- فایل تست جدید بساز: `tests/integration/phase4d-homepage.php` و آن را در `.github/workflows/phase4a-tests.yml` اجرا کن. موارد زیر را تست کن:
  1. `HomepageAdmin::normalizeInternalLink`: پذیرش `/products`، `/category/perfume?sort=new` و رد کردن `//evil.com`، `https://evil.com`، `javascript:alert(1)`، `/a\b`.
  2. بنرها: ایجاد (با الزام تصویر در ساخت)، ویرایش بدون تغییر تصویر (حفظ تصویر قبلی)، رد کردن `position` نامعتبر و `ends_at < starts_at`، `toggleBanner`، `deleteBanner`، و بررسی اینکه `Banner::byPosition` بنر شروع‌نشده یا منقضی‌شده را برنمی‌گرداند.
  3. هایلایت و استوری: ایجاد هایلایت، افزودن تا ۱۰ اسلاید و رد کردن یازدهمی، حذف اسلاید، و حذف هایلایت (cascade شدن اسلایدها).
  4. تخفیف‌های ویژه: رد کردن محصول بدون `sale_price_toman` (یا `sale >= price`)، پذیرش محصول دارای `sale_price_toman < price_toman` و محاسبه خودکار `discount_percent`، رد کردن محصول تکراری، رد کردن `ends_at <= starts_at`، و `toggleDeal` / `deleteDeal`.
  5. بررسی اینکه `home-product-card.php` حتی وقتی `deal_discount_percent` و `isDeal = true` پاس داده می‌شود، قیمت `final_price($product)` را نشان می‌دهد و تخفیف مضاعف اعمال نمی‌کند.
  6. پاکسازی کامل تمام رکوردهای تستی در `finally`.
- مطمئن شو چک **`Phase 4A verification`** روی PR به طور کامل **سبز** است.

---

## گزارش نهایی در PR

در توضیحات PR به صورت کوتاه و فارسی بنویس:
- فهرست فایل‌های اضافه/ویرایش‌شده
- نتیجه تست‌ها و وضعیت چک `Phase 4A verification`
- تأیید اینکه هیچ تغییر جدیدی در دیتابیس یا `public/uploads/.htaccess` انجام نشده است.
