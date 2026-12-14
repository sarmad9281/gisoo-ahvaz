# انتشار نسخهٔ ثابت با SHA — گیسو بیوتی (DirectAdmin)

> وضعیت این سند: طرح و پیاده‌سازی آمادهٔ بازبینی پیش از ادغام. این تغییرات **هیچ کاری روی هاست تولید انجام نمی‌دهند** و cron انتشار و تنظیمات تولید دست‌نخورده‌اند. فروش باز نمی‌شود.

## هدف و ساختار

پیش از این، `deploy/deploy_pull.php` فایل‌های سایت را درجا پاک و کپی می‌کرد و از `main.zip` استفاده می‌کرد؛ یعنی هر بار «آخرین main» منتشر می‌شد، در حین کپی صفحه‌ها می‌توانستند ترکیبی از دو نسخه باشند و `deploy-status.json` هم SHA نسخهٔ فعال را نشان نمی‌داد.

طرح جدید یک **انتشار نسخه‌ثابت (immutable release)** با SHA کامیت است:

```
/home/gisooahv/domains/gisooahvaz.ir/
├── public_html/                ← فقط دو فایل: index.php (gate) و .htaccess
├── releases/<sha>/             ← هر نسخه یک پوشهٔ تغییرناپذیر: public/ src/ config/ database/ docs/ + release.json
├── shared/
│   ├── config.local.php        ← تنها config واقعی (بیرون از web root و بیرون از releases)
│   └── uploads/                ← آپلودهای واقعی کاربران (بیرون از web root)
├── state/
│   ├── state.json              ← وضعیت/مرحله/SHA فعال (به‌صورت atomic نوشته می‌شود)
│   ├── deploy.lock             ← قفل flock برای جلوگیری از deploy هم‌زمان
│   └── events.log              ← گزارش رویدادها (بدون راز)
├── staging/                    ← محل موقت دانلود/استخراج
└── backup/                     ← نسخهٔ پشتیبان web root قدیمی (در init)
```

### چرا gate؟

فایل `public_html/index.php` (از `deploy/gate/index.php`) یک front controller ثابت است که:

- در هر درخواست `state/state.json` را **یک بار** می‌خواند و درخواست را به **یک SHA واحد** سنجاق (pin) می‌کند؛ همهٔ کد پویا از `releases/<sha>/src` و همهٔ استاتیک‌ها از `releases/<sha>/public/assets` خوانده می‌شوند. اگر فعال‌سازی در میانهٔ درخواست رخ دهد، درخواست همچنان از همان نسخهٔ اول می‌خواند و **هرگز فایل‌های دو نسخه را مخلوط نمی‌کند**.
- آدرس استاتیک‌ها به شکل `/assets/<sha>/...` ساخته می‌شود (`src/helpers.php` → `asset()` وقتی `GISOO_RELEASE_SHA` تعریف شده باشد). چون هر نسخه تغییرناپذیر است، فایل‌های نسخهٔ قبلی از URL سنجاق‌شدهٔ خودش قابل سرو هستند و یک بارگذاری صفحه فقط از یک نسخه تغذیه می‌شود.
- آپلودها فقط از `shared/uploads` و فقط با پسوندهای بی‌خطر (jpg/jpeg/png/webp/gif/pdf/txt) با `nosniff` و `Content-Disposition: inline` سرو می‌شوند؛ فایل PHP/HTML در uploads هرگز اجرا یا سرو نمی‌شود.
- **fail closed**: اگر state وجود نداشته باشد، `status` یکی از `closed/deploying/activating/failed/interrupted` باشد، یا فایل‌های نسخهٔ فعال یا `shared/config.local.php` ناقص باشند، پاسخ **503 صفحهٔ نگهداری** است. gate هرگز خودش به نسخهٔ قبلی برنمی‌گردد.
- `/deploy-status.json` فقط یک JSON ثابت و کم‌خطر است: `status`, `stage`, `active_sha`, `pending_sha`, `serving`, `updated_at`, `generated_at`. هیچ health check، دیتابیس، مسیر فایل‌سیستم، پیام خطا یا رازی در آن نیست. فقط `GET/HEAD`؛ متد دیگر 405 و همه‌جا `no-store` و `noindex`.
- درخواست health check عمومی وجود ندارد؛ بررسی سلامت فقط از CLI و به‌صورت loopback/داخلی انجام می‌شود (`release.php smoke`).

### حفظ config و uploads

- `init` یک‌بار `app/config/config.local.php` قبلی را به `shared/config.local.php` منتقل می‌کند (کپی + بررسی بایت‌به‌بایت) و `public_html/uploads/*` واقعی را به `shared/uploads/` منتقل می‌کند (با بررسی عدم تعارض).
- `src/config.php` ابتدا `shared/config.local.php` (از طریق ثابت `GISOO_SHARED_CONFIG` که gate تعریف می‌کند) را می‌خواند، سپس `config/config.local.php` محلی، سپس `config.example.php`. بنابراین در چیدمان جدید و قدیم کار می‌کند.
- artifact هرگز `config.local.php` یا فایل‌های واقعی `public/uploads/` یا `.env` یا `.git` یا `*.log` را وارد انتشار نمی‌کند؛ اگر artifact چنین چیزی داشته باشد، **پیش از نصب رد می‌شود** (`prepare`/`deploy` با `verification_failed`).

## بررسی قابلیت‌های هاست (بدون فرض)

`php deploy/release.php capabilities` این‌ها را واقعاً تست می‌کند و در صورت کمبود، `init`/`deploy`/`activate` را رد می‌کند:

- PHP ≥ 8.1، افزونهٔ `zip` (`ZipArchive`)، `flock`، `rename`، JSON
- امکان atomic rename در `state/` و `releases/` (نوشتن فایل موقت + `rename` + خواندن مجدد)
- قابلیت `flock` واقعی در همان پوشه‌ها (قفل موقت گرفته و آزاد می‌شود)
- قابلیت نوشتن در `shared/`, `staging/`, `backup/` پس از init
- برای دانلود از GitHub: وجود `curl` یا `allow_url_fopen` (اگر artifact را با `--artifact=PATH` بدهید لازم نیست)

هیچ‌کدام از این‌ها به SSH، کنترل PHP-FPM، symlink، systemd یا تنظیمات وب‌سرور نیاز ندارد. `init`/`deploy`/`activate` با همان کاربر وب (همان کاربری که cron/CLI استفاده می‌کند) اجرا می‌شوند و فقط به نوشتن در پوشهٔ دامنه نیاز دارند. **حداقل دسترسی:** یک کاربر لینوکسی که مالک دامنه است و می‌تواند `php` را از خط فرمان (یا cron) اجرا کند؛ نیازی به root یا دسترسی خارج از دامنه نیست.

> اگر هاست symlink/atomic rename را پشتیبانی نکند یا `flock` کار نکند، `capabilities` شکست می‌خورد و چیزی تغییر نمی‌کند؛ در آن صورت این طرح روی آن هاست قابل استفاده نیست.

## دستورهای عملیات

همهٔ دستورها فقط CLI هستند (اگر از وب صدا زده شوند 403 می‌دهند). مسیر پیش‌فرض دامنه `/home/gisooahv/domains/gisooahvaz.ir` است و با `--root=PATH` یا متغیر `GISOO_ROOT` قابل تغییر است. مسیر واقعی PHP را از `which php` یا پنل DirectAdmin بردارید.

```bash
PHP=/usr/local/bin/php   # مسیر واقعی php هاست را جایگزین کنید
ROOT=/home/gisooahv/domains/gisooahvaz.ir
TOOL="$ROOT/app/deploy/release.php"   # یا هر مسیری که deploy/ را در دسترس دارد
```

در چیدمان فعلی (قبل از init)، `deploy/` داخل `app/` روی هاست وجود دارد. می‌توانید ابزار را از مخزن/آپلود در مسیری بیرون web root اجرا کنید؛ خود `release.php` مسیرهای دامنه را از `--root` می‌گیرد.

### ۱) پیش از هر چیز: توقف cron قدیمی (اختیاری ولی توصیه‌شده)

cron قدیمی `deploy_pull.php` را **ما تغییر نداده‌ایم**؛ تصمیم با شماست. اسکریپت‌های قدیمی حالا اگر چیدمان انتشار فعال باشد خودشان با کد ۲ رد می‌شوند (guard اضافه شده)، اما بهتر است پیش از init خبر cron قدیمی را موقتاً خاموش کنید تا در حین انتقال اجرا نشود. خاموش بودن cron **مدرک drain کارگرهای قدیمی نیست** (به بخش محدودیت‌ها نگاه کنید).

### ۲) انتشار امن سایت: init، سپس اولین deploy با SHA

```bash
# گام ۱ — بررسی قابلیت‌ها (هیچ تغییری نمی‌دهد)
$PHP $TOOL capabilities --root=$ROOT --json

# گام ۲ — یک‌بار: ساخت چیدمان، انتقال config.local.php و uploads، پشتیبان web root قدیمی، نصب gate
# (سایت بلافاصله به حالت closed/503 می‌رود — هنوز نسخه‌ای فعال نیست)
$PHP $TOOL init --root=$ROOT --json

# گام ۳ — انتشار اولین نسخهٔ ثابت با SHA کامل ۴۰ رقمی
# artifact از GitHub دانلود می‌شود، مگر --artifact بدهید:
$PHP $TOOL deploy --root=$ROOT --sha=<40-hex-commit-sha> --json
# یا با artifact محلی که خودتان ساخته/بازبینی کرده‌اید:
$PHP $TOOL deploy --root=$ROOT --sha=<40-hex> --artifact=/path/to/gisoo-ahvaz-<sha>.zip --json

# گام ۴ — بررسی وضعیت و smoke (CLI، نه از وب)
$PHP $TOOL status --root=$ROOT --json
$PHP $TOOL smoke --root=$ROOT --url=https://gisooahvaz.ir --json
curl -fsS https://gisooahvaz.ir/deploy-status.json
```

تا وقتی گام ۳ موفق نشود، سایت 503 است. این عمدی است: سایت **به‌طور خودکار** به نسخهٔ قبلی باز نمی‌شود.

### ۳) انتشار نسخهٔ بعدی (بدون تعطیلی طولانی)

```bash
# آماده‌سازی در حالی که نسخهٔ فعلی در حال سرو است (سایت فعال می‌ماند):
$PHP $TOOL prepare --root=$ROOT --sha=<new-sha> --json
$PHP $TOOL verify  --root=$ROOT --sha=<new-sha> --json

# سوییچ اتمیک (فقط یک جایگزینی atomic فایل state؛ درخواست‌ها یا نسخهٔ قبلی را می‌بینند یا جدید):
$PHP $TOOL activate --root=$ROOT --sha=<new-sha> --json
$PHP $TOOL status --root=$ROOT --json
$PHP $TOOL smoke --root=$ROOT --url=https://gisooahvaz.ir --json
```

یا یک‌مرحله‌ای با پنجرهٔ کوتاه تعمیر (close → prepare → activate):

```bash
$PHP $TOOL deploy --root=$ROOT --sha=<new-sha> --json
```

`deploy` اول سایت را closed می‌کند، سپس آماده‌سازی/بررسی/فعال‌سازی را زیر همان قفل انجام می‌دهد. هر خطا از لحظهٔ close به بعد، وضعیت را `failed` و سایت را بسته نگه می‌دارد.

### ۴) rollback بررسی‌شده

```bash
$PHP $TOOL releases --root=$ROOT --json          # فهرست نسخه‌ها با valid true/false
$PHP $TOOL verify --root=$ROOT --sha=<old-sha>   # بررسی صحت نسخهٔ قدیمی (manifest + hash همهٔ فایل‌ها)
$PHP $TOOL rollback --root=$ROOT --sha=<old-sha> --json
$PHP $TOOL status --root=$ROOT --json
$PHP $TOOL smoke --root=$ROOT --url=https://gisooahvaz.ir --json
```

- rollback همان مسیر `activate` است با ثبت `last_rollback`؛ **قبل از هر تغییری** نسخهٔ هدف verify می‌شود. اگر نسخهٔ قبلی ناقص/دست‌خورده باشد، rollback رد می‌شود و سایت بدون تغییر می‌ماند.
- `releases/<sha>` تغییرناپذیر است؛ `verify`/`status` هرگونه تغییر فایل (hash/size/فایل اضافه/کم/سیملینک) را تشخیص می‌دهد.
- اگر نسخهٔ هدف سالم باشد، سوییچ اتمیک است و درخواست‌های در حال اجرا روی نسخهٔ قبلی تمام می‌شوند.

### ۵) توقف دستی سایت

```bash
$PHP $TOOL close --root=$ROOT --json
```

سایت 503 می‌شود؛ `active_sha` از سرو خارج می‌شود (`last_active_sha` برای rollback می‌ماند).

### ۶) بازیابی پس از قطع عملیات (crash/kill)

اگر deploy یا activate در میانهٔ کار قطع شود (برق، kill، timeout کرون):

```bash
$PHP $TOOL status --root=$ROOT --json
# status "deploying"/"activating" را وقتی قفل آزاد است به‌صورت "interrupted" نشان می‌دهد.
$PHP $TOOL recover --root=$ROOT --json   # وضعیت را failed ثبت می‌کند و staging را پاک می‌کند؛ هرگز چیزی را فعال نمی‌کند
$PHP $TOOL releases --root=$ROOT --json
$PHP $TOOL rollback --root=$ROOT --sha=<last-good-sha> --json   # اگر می‌خواهید سرویس برگردد
# یا دوباره deploy کنید:
$PHP $TOOL deploy --root=$ROOT --sha=<sha> --json
```

- `recover` هیچ‌وقت خودکار باز نمی‌کند؛ فقط وضعیت را صادقانه `failed` می‌کند و leftovers را پاک می‌کند.
- قفل `flock` با مرگ پردازه توسط کرنل آزاد می‌شود؛ قفل کهنهٔ دستی وجود ندارد.
- `deploy` بعدی روی وضعیت `failed`/`interrupted` کار می‌کند (قفل مانع نمی‌شود) و اگر نسخهٔ قبلی سالم باشد، `previous_sha` برای rollback حفظ می‌شود.

### ۷) بازگشت به چیدمان قدیمی (restore-legacy)

اگر بخواهید پیش از بازکردن فروش کاملاً به چیدمان قدیمی (`public_html/` + `app/`) برگردید:

```bash
$PHP $TOOL close --root=$ROOT --json
$PHP $TOOL restore-legacy --root=$ROOT --json
```

`restore-legacy` فقط وقتی مجاز است که نسخه‌ای فعال نباشد؛ `config.local.php` را به `app/config/` و uploads را به `public_html/uploads/` برمی‌گرداند، gate را برمی‌دارد و آخرین پشتیبان `public_html` را بازمی‌گرداند. تست round-trip آن در `deploy/tests/run.cjs` است.

## `deploy-status.json` — معنای صادقانهٔ وضعیت

| status | معنی | پاسخ `/` |
|---|---|---|
| `uninitialized` | state وجود ندارد (طرح اجرا نشده) | 503 (اگر gate نصب باشد) |
| `closed` | عمداً بسته (init/close) | 503 |
| `deploying` | deploy در جریان است و قفل گرفته شده | 503 |
| `activating` | فعال‌سازی در جریان است و قفل گرفته شده | 503 |
| `interrupted` | نوشتهٔ state `deploying/activating` است ولی قفل آزاد است (قطع عملیات) | 503 |
| `failed` | آخرین عملیات شکست خورد | 503 |
| `active` | نسخهٔ `active_sha` فعال و فایل‌هایش موجود است | 200 از همان SHA |
| `invalid` | فایل state ناقص/ناشناخته | 503 |

`serving` فقط وقتی `true` است که `status=active` و `active_sha` مقدار داشته باشد و فایل‌های نسخه و `shared/config.local.php` موجود باشند.

`stage` مرحلهٔ دقیق آخرین عملیات است (مثلاً `downloading`, `extracting`, `verifying`, `installing`, `activating`, `verification_failed`, `recovered_from_interruption`).

نکته: اگر بعد از توقف پردازه قفل آزاد شود ولی state هنوز `activating` باشد، gate خودش `interrupted` را محاسبه و اعلام می‌کند (بدون نوشتن state). `status`/`smoke` CLI هم همین را می‌بینند.

## محافظت در برابر deploy هم‌زمان

- هر عملیات تغییردهنده (`init`, `prepare`, `deploy`, `activate`, `rollback`, `close`, `recover`, `restore-legacy`) اول `state/deploy.lock` را با `flock(LOCK_EX | LOCK_NB)` می‌گیرد.
- عملیات دوم بلافاصله با پیام `lock_busy` و کد خروج ۳ رد می‌شود و **هیچ تغییری** در state یا فایل‌ها نمی‌دهد.
- `status`/`releases`/`verify`/`smoke` قفل نمی‌گیرند و فقط می‌خوانند؛ `status` نشان می‌دهد `lock_held` true/false است.
- قفل با بستن پردازه/مرگ آن خودکار آزاد می‌شود (flock کرنل)؛ فایل قفل فقط محل قفل است و وجودش به‌تنهایی «قفل‌بودن» نیست.

## artifact و بررسی صحت

`prepare`/`deploy` با SHA کامل (یا ref که با GitHub API به SHA حل می‌شود):

1. artifact از `https://github.com/<repo>/archive/<sha>.zip` دانلود می‌شود (یا `--artifact=PATH`).
2. zip با `ZipArchive::CHECKCONS` باز و **همهٔ** ورودی‌ها بررسی می‌شوند:
   - ریشهٔ همهٔ ورودی‌ها دقیقاً `gisoo-ahvaz-<sha>/` است؛ هر ریشهٔ دیگر یا عدم تطابق SHA رد می‌شود.
   - نام امن (بدون `..`، مسیر مطلق، بک‌اسلش، کاراکتر NUL، ورودی تکراری)، بدون رمزنگاری، بدون symlink (از external attributes).
   - سقف تعداد ورودی (۲۰٬۰۰۰) و حجم بازشده (۲۵۶ MiB).
3. فقط `public/`, `src/`, `config/`, `database/`, `docs/` استخراج می‌شوند. `deploy/`، `.github/`، مستندات ریشه و... وارد انتشار نمی‌شوند. `public/uploads/` وارد انتشار نمی‌شود.
4. ممنوعیت‌ها: `config.local.php`، `.env*` (به‌جز `.env.example`)، `.git/.svn/.hg`، `*.log`، `storage/`، `logs/`، هر فایل واقعی در `public/uploads/`؛ هر کدام باعث رد artifact می‌شود.
5. فایل‌های لازم (`public/index.php`, `public/.htaccess`, `src/bootstrap.php`, `src/config.php`, `config/config.example.php`, `database/schema.sql`) باید موجود باشند.
6. هر فایل `.php` باید با `token_get_all(..., TOKEN_PARSE)` بدون خطای نگارشی باشد.
7. برای همهٔ فایل‌ها SHA-256 و اندازه گرفته و در `release.json` با `tree_hash` نوشته می‌شود.
8. پیش از نصب و پیش از فعال‌سازی و در `verify`/`status`، درخت روی دیسک دوباره با `release.json` مقایسه می‌شود (فایل کم/اضافه/تغییریافته/سیملینک → رد).

`releases/<sha>` دیگر بازنویسی نمی‌شود: اگر همان SHA با محتوای متفاوت موجود باشد، نصب رد می‌شود.

## رفتار در خطا و قطع عملیات

- از لحظه‌ای که `deploy` سایت را close می‌کند، هر استثنا/خطا وضعیت را `failed` با `stage` مربوطه ثبت می‌کند و `active_sha` را null نگه می‌دارد → سایت 503 می‌ماند و **خودکار باز نمی‌شود**.
- `close` قبل از دانلود نوشته می‌شود؛ پس حتی اگر پردازه در همان ابتدا kill شود، state روی `closed`/`deploying` است و gate 503 می‌دهد.
- اگر پردازه در `activating` kill شود، state روی `activating` می‌ماند ولی قفل آزاد می‌شود → gate `interrupted` اعلام می‌کند و 503 می‌دهد.
- خطاهای پیش از close (مثلاً SHA نامعتبر، قفل مشغول، «همین SHA فعال است») هیچ تغییری در سایت/state نمی‌دهند (تست شده).
- rollback/activate ناموفق (نسخهٔ ناقص) وضعیت فعال را دست نمی‌زند (تست شده).

## تست‌ها

`deploy/tests/run.cjs` یک مجموعهٔ خودکار است (۱۳۷ بررسی) که روی یک دامنهٔ موقت واقعی اجرا می‌شود:
- موفق: init، انتقال config/uploads به shared، نصب gate، deploy با SHA، سرو 200، asset سنجاق‌شده به SHA، مسیر پویا، 404/405، عدم افشای راز.
- خطا: artifact با ریشهٔ اشتباه/SHA دیگر، artifact حاوی `config.local.php`/upload/`.env`/ورودی traversal، zip خراب، فعال‌سازی نسخهٔ دست‌خورده، symlink در انتشار.
- قطع عملیات: exit ناگهانی در activating، تشخیص `interrupted`، `recover` (بدون بازکردن خودکار)، سپس rollback.
- deploy هم‌زمان: قفل باعث `lock_busy` (کد ۳) برای دومی می‌شود و اولی سالم تمام می‌شود؛ در حین deploy درخواست‌ها 503 و status صادقانه‌اند.
- درخواست هم‌زمان: درخواست در حال اجرا روی نسخهٔ قدیمی کامل می‌شود و assetهای همان SHA را سرو می‌کند، در حالی که فعال‌سازی نسخهٔ جدید رخ می‌دهد.
- بازیابی/rollback: rollback بررسی‌شده به نسخهٔ سالم، رد rollback به نسخهٔ ناقص، operator close، restore-legacy round-trip.
- مسیرهای پویا و استاتیک: `/`, `/category/perfume`, `/malek/login`, `/does-not-exist`, `/health` (404)، `/assets/<sha>/...`, `/uploads/...`, `/deploy-status.json`.

اجرا:

```bash
cd deploy/tests
npm install          # فقط ابزار توسعه: @php-wasm/node برای اجرای PHP بدون نصب سیستمی
node run.cjs         # یا: npm test
```

نتیجهٔ اجرای اخیر روی همین شاخه: `TOTAL: 137 checks | PASS: 137 | FAIL: 0` (حدود ۸۳ ثانیه). تست‌ها PHP ‏8.3 را از طریق `@php-wasm/node` (بدون نیاز به PHP سیستمی) اجرا می‌کنند و درخواست‌های HTTP را از طریق یک پروکسی محلی که gate را با همان منطق rewrite وب‌سرور صدا می‌زند شبیه‌سازی می‌کنند.

> `deploy/tests/` و `node_modules` هرگز وارد artifact/انتشار نمی‌شوند (هم در artifact فقط پوشه‌های مشخص استخراج می‌شوند و هم `deploy/` در انتشار نیست). این ابزار توسعه است و روی هاست لازم نیست.

## محدودیت انتقال نخست (باید صریح خوانده شود)

1. **کد جدید نمی‌تواند ثابت کند که workerهای قدیمی تمام شده‌اند.** بین لحظه‌ای که `init` فایل `public_html/index.php` قدیمی را برمی‌دارد/جابه‌جا می‌کند و لحظه‌ای که اولین درخواست با gate پردازش می‌شود، ممکن است درخواست‌های PHP قدیمی (که قبلاً `public/index.php`/`app/src/bootstrap.php` قدیمی را load کرده‌اند) هنوز در حال اجرا باشند. آن‌ها کد قدیمی را از مسیرهای قدیمی (`public_html/`/`app/`) می‌خوانند. `init` پوشهٔ `public_html` قدیمی را پشتیبان می‌گیرد و gate را می‌نشاند، اما **نمی‌تواند** با اطمینان ثابت کند هیچ پردازهٔ PHP قدیمی در حال اجرا نیست.
   - این پنجره در تست‌ها با «درخواست در حال اجرا» شبیه‌سازی و برای **چیدمان جدید** اثبات شده (درخواست جدید pin می‌شود)، اما برای **گذار از سیستم قدیمی** توسط PHP ثابت‌شدنی نیست.
   - **انتظار ثابت یا خاموش بودن cron مدرک drain نیست.** خاموش‌بودن cron فقط یعنی دیگر deploy قدیمی زمان‌بندی نمی‌شود؛ دربارهٔ درخواست‌های وب در حال اجرا یا پردازه‌های PHP-FPM چیزی اثبات نمی‌کند.
   - برای انتقال نخست، یکی از این‌ها را انجام دهید: (الف) در پنجرهٔ کم‌ترافیک `init` کنید و چند ثانیه/دقیقه بر اساس `max_execution_time` و ترافیک واقعی صبر کنید، یا (ب) اگر دسترسی دارید، بعد از `init` سرویس PHP را restart/graceful reload کنید یا در صورت پشتیبانی هاست، workerها را drain کنید. **ما این دسترسی‌ها را فرض نمی‌کنیم.** اگر نمی‌دانید چه مدت طول می‌کشد، پیش از `init` سایت را از طریق close/نگهداری متوقف کنید و مطمئن شوید ترافیک وب قطع است.
2. **`init` خودش نسخه‌ای را فعال نمی‌کند**؛ تا اولین `deploy` موفق سایت 503 است. این پنجرهٔ قطعی عمدی است تا هیچ درخواستی با ترکیب قدیم/جدید سرو نشود.
3. **پشتیبان‌گیری از `public_html` قدیمی** فقط یک snapshot در `backup/legacy-public_html-<ts>` است؛ restore-legacy آن را برمی‌گرداند، ولی خودکار انجام نمی‌شود.
4. **اولین artifact باید از commit شما باشد** که gate و `deploy/` را دارد. اگر هنوز چیزی در GitHub با این تغییرات نیست، اول این شاخه باید بازبینی/ادغام شود و سپس SHA آن commit را deploy کنید. (تست‌ها artifact را از فایل‌های همین شاخه می‌سازند.)

## محدودیت‌های حل‌نشده / نیازمند تصمیم یا بررسی روی هاست

- **دسترسی و مسیر واقعی PHP در cron/CLI هاست**: باید روی هاست بررسی شود (`php -v`, `which php`). ما فرض نکرده‌ایم `/usr/local/bin/php` همان است.
- **اجرای tool از کجا**: در چیدمان فعلی، `deploy/` در `app/` است. برای اجرای امن، `deploy/` را از جایی که می‌خواهید نگه دارید (بیرون web root) اجرا کنید. اگر `app/deploy` قدیمی بعد از init باقی بماند، خودش ضرری ندارد (بیرون web root است) اما بهتر است بعد از انتقال پاک یا به‌روز شود.
- **`opcache` / `realpath_cache` روی هاست**: gate با `require` مسیر مطلق `releases/<sha>/public/index.php` را load می‌کند؛ نسخه‌ها مسیر یکتا دارند پس cache بین نسخه‌ها مخلوط نمی‌شود. اگر هاست `opcache.validate_timestamps=0` باشد، فایل‌های یک SHA تغییری نمی‌کنند و مشکلی نیست؛ ولی تغییر `state.json` با `file_get_contents` خوانده می‌شود، نه opcache. با این حال تست روی webserver واقعی هاست (Apache/LiteSpeed DirectAdmin) هنوز انجام نشده و باید smoke روی همان هاست انجام شود.
- **هنگام deploy/download از GitHub روی هاست**: دسترسی خروجی هاست به `github.com` / `codeload.github.com` باید بررسی شود. اگر مسدود است از `--artifact=PATH` استفاده کنید (آپلود دستی zip که خودتان با SHA ساخته‌اید).
- **فلک آپلود در uploads واقعی**: در این فاز آپلود واقعی هنوز در کد پیاده‌سازی نشده؛ `shared/uploads` آماده است و gate فقط پسوندهای inert را سرو می‌کند. اگر بعداً آپلود رسید/تصویر اضافه شد، باید در کد به `GISOO_SHARED_UPLOADS`/URL `/uploads/...` توجه شود.
- **state.json و `/deploy-status.json` عمومی**: طبق خواسته، وضعیت/SHA/مرحله عمومی و صادقانه است. این شامل SHA فعال است که معمولاً افشای حساسی نیست ولی آگاهانه انتخاب شده. اگر بخواهید می‌توان آن را فقط برای IP/احراز هویت خاص کرد (تغییر کوچک در gate)، ولی پیش‌فرض فعلی ساده و قابل بررسی است.
- **پاک‌سازی نسخه‌های قدیمی**: retention/پاک‌سازی خودکار نیست؛ `releases/` با زمان پر می‌شود. می‌توان بعداً `release.php prune` اضافه کرد؛ عمداً در این PR اضافه نشد تا حذف نسخهٔ rollback به‌صورت ناخواسته رخ ندهد.
- **تست روی Apache/LiteSpeed واقعی DirectAdmin**: تست‌ها با PHP 8.3 (wasm) و شبیه‌ساز منطق .htaccess اجرا شده‌اند. قواعد `.htaccess` gate نوشته شده (منع dotfile/PHP جز gate، rewrite به index.php) اما اعتبارسنجی نهایی باید روی خود هاست با `smoke` و چند درخواست دستی انجام شود.
- **`deploy_bootstrap.php` قدیمی** که از main نسخهٔ `deploy_pull.php` را می‌گیرد: بعد از init/انتقال، دیگر نباید اجرا شود (cron را خودتان خاموش کنید). فایل‌های قدیمی را حذف نکرده‌ایم چون خارج از محدودهٔ این PR/محافظت از رفتار فعلی است، ولی guard داخلشان اضافه شده.
- **فروش و تنظیمات تولید**: هیچ تغییری در تنظیمات فروش/پرداخت/دیتابیس/سایت زنده داده نشده و فروش باز نشده است.

## فایل‌های این تغییر

- `deploy/release.php` — CLI اصلی (init/prepare/deploy/activate/rollback/close/recover/status/releases/verify/smoke/events/restore-legacy/capabilities)
- `deploy/gate/index.php` و `deploy/gate/.htaccess` — gate ثابت web root
- `deploy/lib/{Util,Layout,State,Capabilities,Artifact,ReleaseManager}.php` — منطق انتشار
- `src/config.php` — خواندن `shared/config.local.php` (ثابت `GISOO_SHARED_CONFIG`) با حفظ رفتار قبلی
- `src/helpers.php` — `asset()` در چیدمان انتشار، URL سنجاق‌شده به `/assets/<sha>/...`
- `deploy/deploy_pull.php`, `deploy/deploy.sh` — guard رد اجرای deploy قدیمی وقتی چیدمان انتشار فعال است
- `deploy/tests/` — تست‌های خودکار و ابزار توسعه (وارد artifact نمی‌شوند)
- `.gitignore` — نادیده‌گرفتن `node_modules` ابزار تست
