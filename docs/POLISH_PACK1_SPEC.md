# POLISH_PACK1_SPEC — بسته‌ی صیقل سریع (اولویت ۱)

وضعیت: تأییدشده توسط مالک — «اولویت اول را انجام بدیم»
فاز: کوچک و مستقل، **قبل از فاز ۲C (تسویه‌حساب)**. بدون migration، بدون وابستگی جدید.
مرجع: `docs/SUPPORT_FAB_SPEC.md` (مدل `Support`)، `docs/CART_SPEC.md` (سبد مهمان ۲B)، `docs/HOMEPAGE_SPEC.md`.

## ۱) هدف

پنج اصلاح کوچک که تجربه و اعتماد مشتری را قبل از ۲C کامل می‌کند:

1. **فوتر به تنظیمات «پشتیبانی و شبکه‌های اجتماعی» وصل شود** — الان فوتر شماره‌ی نمونه‌ی `۰۹۱۲۳۴۵۶۷۸۹`، آدرس نمونه‌ی «مجتمع تجاری گیسو»، لینک `instagram.com/` خالی و نقشه‌ی نمونه را نشان می‌دهد، در حالی که دکمه‌ی شناور شماره/واتساپ/اینستاگرام واقعیِ کارت `/malek` را دارد. لینک `tel:` فوتر هم خالی است چون ارقام فارسی با `preg_replace` حذف می‌شوند.
2. **صفحه‌های «تماس با ما» و «ارسال و تحویل»** با محتوای واقعی (به‌جای placeholder «فاز ۵»).
3. **صفحه‌ی «همه محصولات» (`/products`)** و درست‌شدن لینک «دیدن محصولات» صفحه‌ی اصلی (که الان به `/category/perfume` می‌رود).
4. **یکسان‌سازی متن‌ها/مستندات با رفتار سبد مهمان (فاز ۲B)** — متن‌های کهنه‌ی «برای افزودن به سبد وارد شو» و مستندات قدیمی.
5. **متا تگ‌های OG/Twitter** برای پیش‌نمایش قشنگ لینک در واتساپ/اینستاگرام/تلگرام.

## ۲) قواعد کلی

- منبع تلفن/واتساپ/اینستاگرام **فقط `Support::channels()`** است (همان که دکمه‌ی شناور استفاده می‌کند). هیچ شماره/آیدی ثابتی در قالب‌ها ننویسید.
- **هیچ داده‌ی نمونه/قلابی نمایش داده نشود**: `۰۹۱۲۳۴۵۶۷۸۹`، «اهواز، خیابان نادری، مجتمع تجاری گیسو، طبقه همکف»، `https://instagram.com/` خالی، `https://maps.google.com/?q=Ahvaz`.
- **بدون migration، بدون تغییر schema/seed**؛ `settings` فقط خوانده می‌شود. `src/sample_data.php` و `database/seed.sql` دست‌نخورده بمانند.
- همه‌ی خروجی‌ها با `e()`؛ در `href` فقط `tel:` و `http(s)`؛ لینک‌های خارجی `target="_blank" rel="noopener noreferrer"`.
- بدون کتابخانه‌ی جدید، بدون Node build.
- چیزی نشکند: دکمه‌ی شناور پشتیبانی، تب‌بار ۴ تبی و بج سبد، مودال ورود، سبد مهمان، `/malek`، نوار اعلان طلایی، جستجو، صفحه‌ی محصول با نوار چسبان، منوی موبایل، `/auth`، `/cart`. بدون اسکرول افقی در ۳۲۰ و ۳۹۰px.

## ۳) بند ۱ — فوتر ← تنظیمات پشتیبانی

فایل: `src/views/partials/footer.php` (CSS فقط افزودنی، در صورت نیاز در `homepage.css`/`style.css`).

بالای فایل:

```php
$supportChannels = [];
foreach (Support::channels() as $channel) {
    $supportChannels[$channel['key']] = $channel;
}
```

- **اینستاگرام** (بلوک `.footer-instagram` در ستون «درباره»): فقط اگر `$supportChannels['instagram']` وجود داشت رندر شود؛ `href` همان `href` کانال (مثلاً `https://instagram.com/gisoo.beauty01/`). استفاده از `shop_instagram_url` **کامل حذف** شود.
- **ستون «ارتباط با گیسو»** (`.footer-contact`) — ردیف‌ها به این ترتیب و شرطی:
  1. **تلفن** — اگر `$supportChannels['phone']`: آیکون SVG خطی فعلی + `<a href="<?= e($channel['href']) ?>"><?= e(fa_num(substr($channel['href'], 4))) ?></a>`. یعنی برای `tel:09167347075` متن نمایشی `۰۹۱۶۷۳۴۷۰۷۵` و `href` لاتین. **دیگر از `preg_replace` استفاده نشود** (باگ ارقام فارسی از بین می‌رود).
  2. **واتساپ** — اگر `$supportChannels['whatsapp']`: آیکون خطی SVG ساده (حباب گفت‌وگو، هم‌سبک ردیف تلفن) + `<a href="..." target="_blank" rel="noopener noreferrer">گفتگو در واتساپ</a>`.
  3. اگر **هیچ‌کدام** از تلفن/واتساپ نبود (و اینستاگرام هم نبود یا بود، مهم نیست): یک ردیف لینک به `/contact` با متن «راه‌های ارتباط با ما».
  4. **آدرس** — `$address = trim((string) setting('shop_address', ''));` فقط اگر غیرخالی بود **و** با نمونه‌ی `اهواز، خیابان نادری، مجتمع تجاری گیسو، طبقه همکف` برابر نبود، ردیف آیکون مکان + متن آدرس رندر شود.
  5. **لینک نقشه** (`.map-link`): فقط اگر `shop_map_url` با `^https?://` شروع شد **و** برابر `https://maps.google.com/?q=Ahvaz` نبود.
- بقیه‌ی فوتر (لینک‌های سریع، درباره، نماد اعتماد، کپی‌رایت) دست‌نخورده بماند.

## ۴) بند ۲ — صفحه‌های «تماس با ما» و «ارسال و تحویل»

### `/contact`

- `PageController::contact()` به‌جای placeholder، ویو جدید `src/views/pages/contact.php` را رندر کند:
  - `title` = `تماس با ما | گیسو بیوتی`
  - `metaDescription` = `راه‌های ارتباط با پشتیبانی گیسو بیوتی؛ مشاوره‌ی خرید، پیگیری سفارش و پاسخ به پرسش‌ها.`
  - `canonicalUrl` = `url('/contact')`
  - `channels` = `Support::channels()`
- محتوای ویو:
  - eyebrow: «همیشه در دسترس» / `h1`: «با گیسو در ارتباط باش» / intro: «برای مشاوره‌ی خرید، پیگیری سفارش یا هر پرسش دیگری، از راه‌های زیر با ما در تماس باش.»
  - کارت کانال‌ها (فقط کانال‌های موجود، به همان ترتیب `Support::channels()`): هر کارت یک `<a>` با `<img src="icons/3d/<icon>">` (۵۴px)، عنوان، زیرنویس و CTA:
    | کانال | عنوان | زیرنویس | CTA | لینک |
    |---|---|---|---|---|
    | phone | تماس تلفنی | شماره با ارقام فارسی (`fa_num`) | تماس بگیر | بدون target |
    | whatsapp | واتساپ | گفتگوی متنی سریع با پشتیبانی | شروع گفتگو | `target="_blank" rel="noopener noreferrer"` |
    | instagram | اینستاگرام | صفحه‌ی گیسو در اینستاگرام | مشاهده‌ی صفحه | `target="_blank" rel="noopener noreferrer"` |
  - اگر `channels` خالی بود: پیام «راه‌های ارتباطی به‌زودی در این صفحه قرار می‌گیرد.» + دکمه‌ی «بازگشت به فروشگاه» (`/`).
  - **هیچ شماره/آیدی ثابتی در ویو ننویسید.**

### `/policy/shipping`

- `PageController::shippingPolicy()` ویو جدید `src/views/pages/shipping-policy.php`:
  - `title` = `ارسال و تحویل | گیسو بیوتی`، `canonicalUrl` = `url('/policy/shipping')`.
  - eyebrow «راهنمای خرید»، `h1` «ارسال و تحویل»، چهار بخش دقیقاً با این محتوا (هم‌راستا با جمله‌های تأییدشده‌ی نوار اعلان):
    1. **ارسال در اهواز** — «سفارش‌های داخل اهواز با پیک ارسال می‌شوند و تحویل همان روز یا حداکثر تا ۲۴ ساعت انجام می‌شود.»
    2. **ارسال به سایر شهرها** — «ارسال به سراسر ایران از طریق پست انجام می‌شود.»
    3. **هزینه‌ی ارسال** — «هزینه‌ی ارسال بر اساس شهر مقصد در مرحله‌ی ثبت سفارش محاسبه و نمایش داده می‌شود. برای استعلام سریع‌تر می‌توانی با پشتیبانی تماس بگیری.» + لینک «تماس با پشتیبانی» به `/contact`.
    4. **ضمانت اصالت کالا** — «همه‌ی محصولات گیسو اورجینال‌اند و با ضمانت اصالت کالا ارسال می‌شوند.»
  - **مبالغ نمونه را چاپ نکنید** (`shipping_ahvaz_cost` = ۵۰٬۰۰۰ و `shipping_post_cost` = ۸۰٬۰۰۰ تأیید مالک نیستند).

### CSS

- فایل جدید `public/assets/css/pages.css` و لود آن در `src/views/layouts/main.php` بعد از `categories.css` (برای همه‌ی صفحات؛ حجم کم).
- کلاس‌های پیشنهادی: `.page-shell`، `.page-head`، `.page-eyebrow`، `.page-title`، `.page-intro`، `.contact-grid` (۱ ستون موبایل، `repeat(3, minmax(0,1fr))` از ۶۴۰px)، `.contact-card` (کارت سفید با border/radius/shadow هم‌سبک `.categories-directory__card`، آیکن ۳بعدی ۵۴px داخل قاب ۷۶px، عنوان، زیرنویس، CTA؛ hover/active ملایم)، `.policy-card`، `.policy-section`، `.policy-link`. از متغیرهای موجود (`--border`, `--radius-lg`, `--shadow-md`, `--text-soft`, `--primary-deep`, `--bg-tint`) استفاده شود؛ `prefers-reduced-motion` رعایت شود؛ در ۳۲۰px بدون سرریز.

## ۵) بند ۳ — صفحه‌ی «همه محصولات» (`/products`)

- `src/models/Product.php`: متد جدید `public static function allActive(string $sort = 'newest'): array` — مثل `byCategory()` ولی **بدون** فیلتر دسته؛ شامل شاخه‌ی SampleData و `self::sortSample()`.
- `src/controllers/ProductController.php`: اکشن جدید `index()` (متد `show()` دست‌نخورده):
  ```php
  $allowedSorts = ['newest', 'popular', 'cheapest', 'expensive'];
  $sort = (string) ($_GET['sort'] ?? 'newest');
  if (!in_array($sort, $allowedSorts, true)) { $sort = 'newest'; }

  $this->render('pages/products', [
      'title'           => 'همه محصولات | گیسو بیوتی',
      'metaDescription' => 'همه‌ی محصولات آرایشی، بهداشتی، عطر و اکسسوری گیسو بیوتی را یک‌جا ببین و با قیمت و تخفیف روز خرید کن.',
      'canonicalUrl'    => url('/products'),
      'products'        => Product::allActive($sort),
      'sort'            => $sort,
  ]);
  ```
- `public/index.php`: `$router->get('/products', [ProductController::class, 'index']);` کنار `/categories`.
- ویو جدید `src/views/pages/products.php`:
  - breadcrumb (خانه ‹ همه محصولات)، سرصفحه (eyebrow «انتخاب کن، بدرخش»، `h1` «همه‌ی محصولات گیسو»)،
  - `.toolbar` با «`fa_num(count($products))` محصول» و فرم مرتب‌سازی GET به `/products` با همان ۴ گزینه‌ی صفحه‌ی دسته (`onchange="this.form.submit()"`),
  - `.product-grid` با partial `src/views/partials/product-card.php`،
  - حالت خالی `.empty-state` (مثل صفحه‌ی دسته) با دکمه‌ی بازگشت به خانه.
- `src/views/pages/home.php` لینک «دیدن محصولات»: `url('/category/perfume')` ← `url('/products')`.
- `src/views/partials/header.php` منوی موبایل: لینک «همه محصولات» بعد از «خانه».
- استایل سرصفحه در `pages.css` (در صورت نیاز `.products-head`)؛ بقیه از کلاس‌های موجود.

## ۶) بند ۴ — یکسان‌سازی با سبد مهمان (۲B)

رفتار درست (فاز ۲B، تأیید مالک): **سبد مهمان مجاز است** — مهمان «افزودن به سبد» را می‌زند و کالا واقعاً اضافه می‌شود. مودال ورود فقط برای «علاقه‌مندی» است.

- `src/views/partials/login-required-modal.php` — متن‌های پیش‌فرض خنثی شوند:
  - عنوان پیش‌فرض: «ورود به حساب گیسو»
  - متن پیش‌فرض: «برای ادامه وارد حساب کاربری شو.»
  - `span` نام محصول پیش‌فرض خالی (بدون «محصول انتخابی»).
- `public/assets/js/app.js` — در هندلر `[data-login-required]`: اگر `button.dataset.productName` خالی بود، `productNameLabel.textContent = ''` و `productNameLabel.hidden = true`؛ وگرنه `hidden = false` و نام را بگذارد. عنوان/پیام همچنان از `data-login-title` / `data-login-message` پر شوند. کامنت بالای بلوک به «wishlist login-required prompt» اصلاح شود. بقیه‌ی رفتار دست‌نخورده.
- `docs/HOMEPAGE_SPEC.md` بند ۱ (سه بولت «قواعد مهم») با این متن جایگزین شود:
  - مهمان می‌تواند محصولات را ببیند و جستجو کند.
  - طبق `docs/CART_SPEC.md` (فاز ۲B) مهمان می‌تواند کالا به سبد اضافه کند؛ ورود در مرحله‌ی تسویه‌حساب (فاز ۲C) لازم می‌شود.
  - برای «علاقه‌مندی‌ها» ورود لازم است و اگر مهمان قلب را بزند، مودال دوستانه‌ی ورود نمایش داده می‌شود (`data-login-required` فقط روی دکمه‌ی علاقه‌مندی).
- `README.md` دو جمله‌ی کهنه اصلاح شود:
  - در «ویژگی‌ها»: جمله‌ی «هدر sticky ... مهمان‌ها هنگام افزودن محصول پیام ورود می‌بینند. صفحات سبد، تسویه‌حساب و ورود همچنان placeholder هستند.» ← «هدر sticky با جستجوی بازشونده و منوی دسته‌بندی؛ سبد خرید برای مهمان و کاربر واردشده فعال است (سبد مهمان پس از ورود ادغام می‌شود)، ورود/ثبت‌نام موبایل و رمز فعال است و تسویه‌حساب هنوز placeholder است.» + یک اشاره‌ی کوتاه به دکمه‌ی شناور پشتیبانی با تنظیم از `/malek`.
  - در «موارد باقی‌مانده»: عبارت «فرم افزودن به سبد برای کاربر واردشده placeholder است و مهمان پیام ورود می‌بیند» حذف و به‌جای آن: «تسویه‌حساب، ثبت سفارش/پرداخت و پنل ادمین هنوز پیاده‌سازی نشده‌اند؛ شماره‌های پشتیبانی و شبکه‌های اجتماعی از پنل مالک (`/malek`) مدیریت می‌شوند.» بقیه‌ی متن بماند.

## ۷) بند ۵ — متا تگ‌های OG/Twitter

- `src/helpers.php`: هلپر جدید
  ```php
  /** ساخت URL مطلق از مسیر داخلی یا آدرس نسبی دارایی‌ها */
  function absolute_url(string $path = '/'): string
  ```
  - اگر ورودی `http(s)://` بود همان را برگرداند.
  - اگر با `/` شروع شد، با اسکیم و `$_SERVER['HTTP_HOST']` مطلق کند (اسکیم از `HTTPS`/`X-Forwarded-Proto` مثل `bootstrap.php`).
  - وگرنه اول `url($path)` بعد مطلق‌سازی؛ اگر `url()` خودش مطلق بود همان.
  - `HTTP_HOST` خالی/نامعتبر بود (CLI/تست) → همان مقدار نسبی برگردد، بدون خطا.
- `src/views/layouts/main.php` (در `<head>`، بعد از description و canonical):
  - `$pageDescription` = `$metaDescription` (اگر رشته‌ی غیرخالی بود) وگرنه متن پیش‌فرض فعلی.
  - `$ogTitle` = `$ogTitle ?? $title ?? 'گیسو بیوتی'`
  - `$ogType` = فقط یکی از `website|product|article` (پیش‌فرض `website`)
  - تصویر: `$ogImage` اگر مسیر دارایی معتبر بود (`public_asset_path`)، وگرنه `img/hero.jpg` → `$ogImageUrl = absolute_url(asset($ogImagePath))`
  - `$ogUrl` = `absolute_url($canonicalUrl ?? مسیر فعلی درخواست بدون query)`
  - چاپ با `e()`: `og:site_name` (گیسو بیوتی)، `og:locale` (`fa_IR`)، `og:type`، `og:title`، `og:description`، `og:url`، `og:image`؛ و `twitter:card` (`summary_large_image`)، `twitter:title`، `twitter:description`، `twitter:image`.
- کنترلرها:
  - `ProductController::show`: `metaDescription` از `short_description` (fallback `description`، fallback پیش‌فرض؛ حداکثر ~۱۶۰ نویسه با `mb_substr`)، `ogTitle` = نام محصول، `ogType` = `product`، `ogImage` = تصویر محصول **فقط اگر** پسوند `jpg|jpeg|png|webp` بود وگرنه `img/hero.jpg` (تصاویر فعلی محصول SVG‌اند)، `canonicalUrl` = `url('/product/' . $slug)`.
  - `CategoryController::show`: `metaDescription` = توضیح دسته (یا «محصولات دسته‌ی «نام دسته» در گیسو بیوتی.»)، `ogTitle` = نام دسته، `canonicalUrl` = `url('/category/' . $slug)`.
  - `HomeController::index`: `canonicalUrl` = `url('/')` (فقط وقتی `$searchQuery === ''`).
  - `ProductController::index` (جدید): `canonicalUrl` = `url('/products')`.
  - `PageController::contact` / `shippingPolicy`: `canonicalUrl`.
- `/malek` لِی‌اوت مستقل دارد؛ تگ OG نمی‌خواهد.

## ۸) چیزهایی که نباید بشکنند

- دکمه‌ی شناور پشتیبانی (دایره‌ی آبی + سه آیکون + انیمیشن)، تب‌بار ۴ تبی و بج سبد، نوار اعلان طلایی.
- سبد مهمان: «افزودن به سبد» برای مهمان بدون مودال کار کند (رفتار ۲B).
- مودال ورود برای قلب علاقه‌مندی (با نام محصول و پیام اختصاصی همان دکمه).
- `/malek` (قفل سایت + پشتیبانی)، `/auth`، `/cart`، صفحه‌ی محصول با نوار چسبان، جستجوی هدر، منوی موبایل.
- بدون سرریز افقی در ۳۲۰ و ۳۹۰px؛ بدون خطای PHP/notice.

## ۹) معیار پذیرش (چک‌لیست تست)

1. فوتر با کانال‌های ذخیره‌شده در `/malek`: تلفن با ارقام فارسی و `href="tel:<لاتین>"`؛ ردیف واتساپ با `https://wa.me/...` و `target="_blank" rel="noopener noreferrer"`؛ لینک اینستاگرام = `https://instagram.com/<user>/`.
2. در هیچ صفحه‌ای (فوتر/خانه/محصول/دسته) عبارت‌های نمونه دیده نمی‌شوند: `۰۹۱۲۳۴۵۶۷۸۹`، «مجتمع تجاری گیسو»، `instagram.com/` خالی، `maps…q=Ahvaz`.
3. با خالی‌کردن کانال‌ها در DB: فوتر ردیف تلفن/واتساپ/اینستاگرام ندارد، ردیف «راه‌های ارتباط با ما» به `/contact` دارد، در `/contact` پیام جایگزین دیده می‌شود؛ بدون خطای PHP.
4. `/contact`: کارت‌های کانال‌های موجود با آیکون ۳بعدی و لینک درست؛ ۳۹۰ و 320 بدون سرریز؛ `canonical` درست.
5. `/policy/shipping`: چهار بخش متنی؛ **هیچ عدد ۵۰٬۰۰۰/۸۰٬۰۰۰ تومانی** در صفحه نیست؛ لینک به `/contact`.
6. `/products`: کد ۲۰۰؛ همه‌ی محصولات فعال؛ `?sort=cheapest|expensive|popular|newest` ترتیب درست (هم‌الگو با `/category/...`)؛ تعداد در toolbar؛ لینک «دیدن محصولات» خانه به `/products`؛ «همه محصولات» در منوی موبایل.
7. `/about`، `/faq`، `/policy/returns`، `/policy/privacy` بدون تغییر (همچنان placeholder).
8. مودال ورود: کلیک قلب علاقه‌مندی → عنوان/پیام/نام محصول از `data-*` پر می‌شود؛ عنوان پیش‌فرض «ورود به حساب گیسو»؛ «افزودن به سبد» مهمان بدون مودال اضافه می‌کند.
9. `docs/HOMEPAGE_SPEC.md` و `README.md` مطابق بند ۴ اصلاح شده‌اند.
10. صفحه‌ی محصول: `og:type=product`، `og:title` = نام محصول، `og:description`، `og:url` مطلق با دامنه، `og:image` مطلق (`.../assets/img/hero.jpg?v=...`)؛ صفحه‌ی دسته: `og:title` = نام دسته؛ خانه: `og:image` مطلق؛ همه: `twitter:card=summary_large_image`.
11. `php -l` روی همه‌ی فایل‌های تغییریافته؛ `node --check public/assets/js/app.js`؛ `git diff --check` تمیز؛ لاگ PHP بدون Warning/Notice.
12. بدون migration / تغییر seed / وابستگی جدید؛ `/malek`، تب‌بار، دکمه‌ی شناور، نوار اعلان، سبد مهمان سالم.

## ۱۰) خارج از محدوده

- فاز ۲C (تسویه‌حساب، آدرس، ارسال، کارت‌به‌کارت، زرین‌پال).
- صفحات `/about`، `/faq`، `/policy/returns`، `/policy/privacy` (بسته‌ی بعدی).
- ویرایش آدرس/نقشه از `/malek`؛ پنل ادمین؛ OTP؛ sitemap/robots/JSON-LD؛ آیکون‌های جدید.
