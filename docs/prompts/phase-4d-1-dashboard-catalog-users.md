# دستور اجرای فاز ۴D (بخش اول) — آمار داشبورد، تکمیل محصول (ویژه/توضیح کوتاه/گالری) و مدیریت مشتریان

> **مبنا:** شاخه `main` (پس از ادغام PR #79)
> **هدف:** تکمیل سه بخش ضروری پنل ادمین (`/admin`) بدون هیچ تغییر جدیدی در ساختار دیتابیس:
> 1. **آمار خلاصه در داشبورد `/admin`** (سفارش‌های منتظر بررسی، در حال آماده‌سازی، محصولات کم‌موجودی، کل محصولات و مشتریان)
> 2. **تکمیل فرم محصول** (`short_description`، چک‌باکس `is_featured`، گالری عکس‌های اضافی، و فیلتر کم‌موجودی)
> 3. **مدیریت مشتریان (`/admin/users`)** (لیست، جستجو، تعداد سفارش‌ها و فعال/غیرفعال‌سازی حساب)

---

## قوانین کلی و مرز کار

- فقط روی شاخه مجاز همین نشست کار کن و در پایان یک **Pull Request** به `main` باز کن. **PR را خودت merge نکن.**
- **نیازی به تغییر در `database/schema.sql` یا ساخت migration جدید نیست.** تمام ستون‌های `products.short_description`، `products.is_featured`، `product_images` و `users.is_active` / `users.session_version` همین الان وجود دارند.
- به `deploy/`، `tools/`، `public/uploads/.htaccess` و `/malek` دست نزن.
- رفتار فعلی `main_image`، `image_action` و `inventory_version` در `AdminController::saveProduct` را **نشکن** تا تمام تست‌های فاز ۴B و مرورگر (`admin-cart-session.cjs`) همچنان سبز بمانند.
- همه مسیرهای ادمین با `$this->privateHeaders()` و `$this->requireAdmin()` محافظت شوند.
- همه تغییرات با `POST` و `admin_csrf_field()` / `admin_csrf_verify()`، همه کوئری‌ها با PDO prepared statements و همه خروجی‌ها با `e()` باشند.
- از افزودن کتابخانه یا ابزار build جدید خودداری کن. ظاهر صفحات با همان استایل `src/views/layouts/admin.php`، فارسی روان، RTL و تمیز روی موبایل (۳۹۰px) باشد.

---

## ۱. آمار خلاصه در داشبورد `/admin`

1. در `AdminController::renderPage` (برای صفحه `dashboard`) یا یک متد کمکی در `Order`/`Product`، آمار زیر را با کوئری‌های سبک بخوان (در صورت خطا مقدار `0` برگرداند تا داشبورد کرش نکند):
   - `reviewCount`: سفارش‌های `status = 'awaiting_payment' AND payment_status = 'pending'` (منتظر بررسی رسید)
   - `processingCount`: سفارش‌های `status = 'processing'` (در حال آماده‌سازی)
   - `lowStockCount`: محصولات فعال با `stock <= 5` (کم‌موجودی / ناموجود)
   - `activeProductsCount`: محصولات با `is_active = 1`
   - `customersCount`: کاربران با `role = 'customer'`
2. در `src/views/admin/dashboard.php`:
   - یک کارت «خلاصه وضعیت» (با گرید ریسپانسیو، مثلاً ۲ تا ۳ ستون در دسکتاپ و ۱ یا ۲ ستون در موبایل) اضافه کن که این ۵ عدد را با `fa_num()` نشان دهد.
   - اعداد «منتظر بررسی رسید» (لینک به `/admin/orders?filter=review`)، «در حال آماده‌سازی» (لینک به `/admin/orders?filter=processing`) و «محصولات کم‌موجودی» (لینک به `/admin/products?low_stock=1`) قابل کلیک باشند.
   - دکمه «مدیریت مشتریان» (`/admin/users`) را به منوی `admin-nav` داشبورد اضافه کن.

---

## ۲. تکمیل فرم و لیست محصولات (`/admin/products`)

1. **فیلدهای جدید در `AdminController::productForm`، `saveProduct` و `src/views/admin/product-form.php`:**
   - **`short_description`** (توضیح کوتاه، اختیاری، `maxlength="500"`):
     - زیر فیلد «برند» یا بالای «توضیحات» اضافه شود.
     - در `saveProduct`: بررسی `is_scalar`، بررسی UTF-8 معتبر، `trim` و طول حداکثر ۵۰۰ کاراکتر (در صورت خالی بودن `null` ذخیره شود).
     - در هر دو کوئری `INSERT` و `UPDATE` محصول ذخیره شود.
   - **`is_featured`** (چک‌باکس «نمایش به‌عنوان محصول ویژه»، `value="1"`):
     - کنار چک‌باکس «محصول فعال» اضافه شود.
     - در `saveProduct`: `isset($_POST['is_featured']) && (string) $_POST['is_featured'] === '1' ? 1 : 0`.
     - در هر دو `INSERT` و `UPDATE` ذخیره شود.
2. **گالری تصاویر اضافی (فقط برای محصول ذخیره‌شده — جدا از `saveProduct`):**
   - مسیرها در `public/index.php`:
     - `POST /admin/products/{id}/gallery/add` → `[AdminController::class, 'addProductGalleryImage']`
     - `POST /admin/products/{id}/gallery/{imageId}/delete` → `[AdminController::class, 'deleteProductGalleryImage']`
   - در `productForm` (وقتی محصول در حال ویرایش است، `$editing === true`):
     - لیست تمام ردیف‌های `product_images` آن محصول را با `ORDER BY sort_order ASC, id ASC` بخوان و تصاویر **غیر از اولین تصویر (تصویر اصلی)** را به‌عنوان `$galleryImages` به ویو بده.
   - در `src/views/admin/product-form.php` (بعد از بسته‌شدن فرم اصلی `saveProduct` تا فرم‌های تودرتو ساخته نشود!):
     - یک کارت «گالری تصاویر اضافی» نمایش بده:
       - اگر `$editing === false`: بنویس «برای افزودن عکس‌های بیشتر به گالری، ابتدا محصول را ذخیره کنید.»
       - اگر `$editing === true`:
         - نمایش بندانگشتی عکس‌های اضافی فعلی (با `asset((string) $img['path'])`) و برای هرکدام یک فرم کوچک حذف (`POST /admin/products/{id}/gallery/{imageId}/delete` با `admin_csrf_field()` و تایید `confirm`).
         - اگر تعداد تصاویر اضافی کمتر از ۸ بود، فرم افزودن یک عکس جدید (`POST /admin/products/{id}/gallery/add` با `enctype="multipart/form-data"`، `admin_csrf_field()`، `input type="file" name="gallery_image" accept="image/jpeg,image/png,image/webp" required`).
   - در `addProductGalleryImage`:
     - بررسی `requireAdmin()`، `admin_csrf_verify()`، وجود محصول، و اینکه تعداد تصاویر اضافی فعلی کمتر از ۸ باشد (حداکثر ۹ تصویر در کل شامل تصویر اصلی).
     - اگر محصول هیچ تصویری ندارد، پیام بدهد «ابتدا از فرم بالا تصویر اصلی محصول را ثبت کنید.» (تا اولین تصویر همیشه تصویر اصلی بماند).
     - پردازش فایل دقیقاً با `ProductImageStorage::encodeUploadedTemp($file['tmp_name'])` (همان مسیر امن و بازکدگذاری GD).
     - داخل تراکنش با `SELECT COALESCE(MAX(sort_order), 0) + 1 FROM product_images WHERE product_id = :id FOR UPDATE` درج در `product_images` (با `alt = product.name`). اگر تراکنش شکست خورد، فایل جدید را با `ProductImageStorage::deleteManaged($path)` پاک کن.
     - اگر نام فایل در خطای یکتایی افتاد یا خطا داد، پیام فارسی واضح بده.
   - در `deleteProductGalleryImage`:
     - بررسی `requireAdmin()`، `admin_csrf_verify()`، و اینکه `imageId` متعلق به همین `product_id` باشد و **اولین تصویر (تصویر اصلی)** نباشد (حذف تصویر اصلی از همان دکمه فرم بالا انجام می‌شود).
     - حذف ردیف از `product_images` در دیتابیس. (مطابق سیاست محافظه‌کارانه `ProductImageStorage::deleteManagedIfUnreferenced` در فاز ۴B، نیازی به unlink خطرناک نیست و از حذف فایل ارجاع‌شده جلوگیری می‌شود.)
3. **فیلتر کم‌موجودی و مرتب‌سازی جزئی لیست محصولات (`/admin/products`):**
   - پشتیبانی از پارامتر `low_stock=1` در `AdminController::products()` (فیلتر `p.is_active = 1 AND p.stock <= 5`) و حفظ آن در لینک‌های صفحه‌بندی (صفحه قبل/بعد) و فرم جستجو.
   - در `src/views/admin/catalog-list.php`:
     - در بخش محصولات، دو دکمه فیلتر سریع «همه محصولات» و «کم‌موجودی (۵ یا کمتر)» اضافه کن.
     - در جدول محصولات، ستون «قیمت» را هم با `toman()` (و اگر ویژه بود یک نشان کوچک «ویژه») و `fa_num()` برای موجودی نمایش بده.
     - به سلول‌های جدول کمی فاصله (`padding: 10px 8px; border-bottom: 1px solid #f2dce5`) و بین کادر جستجو و دکمه جستجو فاصله (`admin-actions`) بده تا مرتب و خوانا باشد. اگر لیست خالی بود، پیام «موردی پیدا نشد.» نمایش بده.

---

## ۳. مدیریت مشتریان (`/admin/users`)

1. **مسیرها در `public/index.php`:**
   - `GET /admin/users` → `[AdminController::class, 'users']`
   - `POST /admin/users/{id}/toggle` → `[AdminController::class, 'toggleUserActive']`
2. **لیست مشتریان (`src/views/admin/users-list.php`):**
   - فقط کاربران با `role = 'customer'` نمایش داده شوند (هرگز `admin` یا `staff` در این لیست نباشند).
   - **هرگز** `password_hash` یا `recovery_pin_hash` در کوئری انتخاب یا در خروجی چاپ نشود!
   - صفحه‌بندی ۲۰ تایی (`page`)، مرتب‌شده از جدید به قدیم (`u.created_at DESC, u.id DESC`).
   - جستجو (`q`) روی `u.name` یا `u.mobile` (با `Checkout::normalizeDigits` برای پشتیبانی از ارقام فارسی/عربی و escape wildcardهای `%` و `_` مثل صفحه سفارش‌ها).
   - برای هر مشتری نمایش بده: نام (یا «بدون نام»)، موبایل (`dir="ltr"`), تعداد سفارش‌ها (`SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id`)، تاریخ عضویت، وضعیت (`فعال` / `غیرفعال`)، لینک «مشاهده سفارش‌ها» (`/admin/orders?q=<mobile>`) و دکمه «غیرفعال‌کردن» / «فعال‌کردن» (`POST /admin/users/{id}/toggle` با `admin_csrf_field()`).
   - روی موبایل (۳۹۰px) بدون اسکرول افقی زشت باشد (کارت یا جدول مرتب). در حالت خالی پیام «مشتری‌ای پیدا نشد.» نشان بده و صفحه‌بندی فقط وقتی بیش از ۱ صفحه است دیده شود.
3. **فعال/غیرفعال‌سازی مشتری (`POST /admin/users/{id}/toggle`):**
   - داخل تراکنش با `SELECT id, is_active FROM users WHERE id = :id AND role = 'customer' LIMIT 1 FOR UPDATE`.
   - اگر پیدا نشد → 404.
   - مقدار `is_active` را معکوس کن (`1` ↔ `0`) و هنگام غیرفعال‌کردن، `session_version = session_version + 1` کن تا نشست فعلی مشتری فوراً منقضی شود.
   - پیام فارسی واضح در `$_SESSION['_admin_notice']` بگذار و به `/admin/users` برگرد.

---

## ۴. تست‌ها و CI

- فایل تست جدید بساز: `tests/integration/phase4d-admin.php` و آن را در `.github/workflows/phase4a-tests.yml` اجرا کن. موارد زیر را تست کن:
  1. افزودن و ویرایش `short_description` و `is_featured` محصول و خواندن آن‌ها از دیتابیس.
  2. منطق گالری: افزودن تصویر اضافی با `sort_order` بالاتر از تصویر اصلی، رد شدن حذف تصویر اصلی از مسیر گالری، و رعایت سقف ۸ تصویر اضافی.
  3. محاسبه آمار داشبورد (`reviewCount`, `processingCount`, `lowStockCount`, `activeProductsCount`, `customersCount`) با داده‌های تستی.
  4. مدیریت مشتریان: عدم بازگرداندن کاربران `admin`/`staff` و `password_hash`، و عملکرد `toggle` (تغییر `is_active` و افزایش `session_version` هنگام غیرفعال‌سازی).
  5. پاکسازی کامل داده‌ها و فایل‌های موقت تست در `finally`.
- مطمئن شو چک **`Phase 4A verification`** روی PR به طور کامل **سبز** است (شامل تمام تست‌های قبلی فاز ۴B/۴C و تست مرورگر).

---

## گزارش نهایی در PR

در توضیحات PR به صورت کوتاه و فارسی بنویس:
- فهرست فایل‌های اضافه/ویرایش‌شده
- نتیجه تست‌ها و وضعیت چک `Phase 4A verification`
- تأیید اینکه هیچ تغییر جدیدی در دیتابیس لازم نیست.
