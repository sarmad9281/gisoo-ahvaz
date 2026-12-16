# انتشار نسخهٔ ثابت با SHA — گیسو بیوتی (DirectAdmin)

> وضعیت این سند: طرح و پیاده‌سازی آمادهٔ بازبینی پیش از ادغام. این تغییرات **هیچ کاری روی هاست تولید انجام نمی‌دهند** و cron انتشار و تنظیمات تولید دست‌نخورده‌اند. فروش باز نمی‌شود.

## هدف و ساختار

پیش از این، `deploy/deploy_pull.php` فایل‌های سایت را درجا پاک و کپی می‌کرد و از `main.zip` استفاده می‌کرد؛ یعنی هر بار «آخرین main» منتشر می‌شد، در حین کپی صفحه‌ها می‌توانستند ترکیبی از دو نسخه باشند و `deploy-status.json` هم SHA نسخهٔ فعال را نشان نمی‌داد.

طرح جدید یک **انتشار نسخه‌ثابت (immutable release)** با SHA کامیت است:

```
/home/gisooahv/domains/gisooahvaz.ir/
├── public_html/                ← فقط دو فایل: index.php (gate) و .htaccess (+ .well-known حفظ می‌شود)
├── releases/<sha>/             ← هر نسخه یک پوشهٔ تغییرناپذیر: public/ src/ config/ database/ docs/ + release.json
├── shared/
│   ├── config.local.php        ← تنها config واقعی (بیرون از web root و بیرون از releases)
│   └── uploads/                ← آپلودهای واقعی کاربران (بیرون از web root)
├── state/
│   ├── state.json              ← وضعیت/مرحله/SHA فعال/سلامت (به‌صورت atomic نوشته می‌شود)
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
- **fail closed**: اگر state وجود نداشته باشد، `status` یکی از `closed/deploying/activating/initializing/failed/interrupted` باشد، یا فایل‌های نسخهٔ فعال یا `shared/config.local.php` ناقص باشند، پاسخ **503 صفحهٔ نگهداری** است. gate هرگز خودش به نسخهٔ قبلی برنمی‌گردد.
- **سلامت پیش از بازکردن**: gate فقط وقتی نسخه‌ای را سرو می‌کند که در state برای **همان SHA** یک بررسی سلامت موفق ثبت شده باشد (`health.ok === true && health.sha === active_sha`). اگر این شرط برقرار نباشد، حتی با `status=active` هم 503 برمی‌گردد.
- `/deploy-status.json` فقط یک JSON ثابت و کم‌خطر است: `status`, `stage`, `active_sha`, `pending_sha`, `serving`, `health_ok`, `updated_at`, `generated_at`. هیچ health check، دیتابیس، مسیر فایل‌سیستم، پیام خطا یا رازی در آن نیست. فقط `GET/HEAD`؛ متد دیگر 405 و همه‌جا `no-store` و `noindex`.
- درخواست health check عمومی وجود ندارد. بررسی سلامت **فقط** از CLI روی مسیر مستقیم `releases/<sha>` انجام می‌شود (نه از وب)؛ در حالت پیش‌فرض در یک پردازهٔ فرزند PHP (`proc_open`) و اگر هاست `proc_open` را غیرفعال کرده باشد در **خود پردازهٔ CLI** (با shutdown guard؛ بخش ۳) — در هر دو حالت بدون وب‌سرور و بدون مسیر عمومی. اسکریپت probe بیرون web root است و در artifact/انتشار هم کپی نمی‌شود.

### حفظ config و uploads

- `init` پس از نصب و اثبات gate، `app/config/config.local.php` قبلی را به `shared/config.local.php` منتقل می‌کند (کپی + بررسی بایت‌به‌بایت) و `public_html/uploads/*` واقعی را به `shared/uploads/` منتقل می‌کند (با بررسی عدم تعارض و هش هر فایل).
- `src/config.php` ابتدا `shared/config.local.php` (از طریق ثابت `GISOO_SHARED_CONFIG` که gate تعریف می‌کند) را می‌خواند، سپس `config/config.local.php` محلی، سپس `config.example.php`. بنابراین در چیدمان جدید و قدیم کار می‌کند.
- artifact هرگز `config.local.php` یا فایل‌های واقعی `public/uploads/` یا `.env` یا `.git` یا `*.log` را وارد انتشار نمی‌کند؛ اگر artifact چنین چیزی داشته باشد، **پیش از نصب رد می‌شود** (`prepare`/`deploy` با `verification_failed`).

## حالت استثنایی: پذیرش ریسک drain تأییدنشده

در صورتی که مالک صریحاً برای انتقال اولیه ریسک ادامهٔ درخواست قدیمی را پذیرفته و راه اثبات drain در دسترس نباشد، `init` حالت مجزای `--legacy-drain-risk-accepted` و `--drain-note` غیرخالی را می‌پذیرد. این حالت مدرک پایان workerها نیست؛ state مقدار `drain_confirmed=false` و `drain_risk_accepted=true` و رویداد مربوطه را ثبت می‌کند. دو حالت تأیید drain و پذیرش ریسک هم‌زمان پذیرفته نمی‌شوند. این استثنا سایر آزمون‌های وب، سد، پشتیبان، schema و fail-closed را حذف نمی‌کند و مجوز خودکار برای انتقال‌های بعدی نیست. اگر انتقال پس از نصب سد شکست بخورد، سایت می‌تواند بسته بماند و باید برای بازیابی آماده بود. پیش از اجرای واقعی، فایل پشتیبان و مسیر بازیابی و سازگاری نسخهٔ هاست را بررسی کنید؛ این سند به‌تنهایی مجوز اجرا نیست.

## ۱) `init` — ابتدا سد (barrier)، بعد مهاجرت؛ با تأیید صریح drain

`init` دیگر بدون تأیید صریح اجرا نمی‌شود و **هیچ فایل قدیمی را پیش از وجود یک سد مؤثر جابه‌جا نمی‌کند**:

```bash
php deploy/release.php init --root=$ROOT \
  --legacy-drained-confirmed \
  --drain-note="چطور مطمئن شدید کارگرهای قدیمی تمام شده‌اند (مثلاً توقف ترافیک + restart PHP-FPM)" \
  [--web-url=https://gisooahvaz.ir]
```

- **پیش‌بررسی وب‌سرور پیش از هر نوشتن (اتصال endpoint به همین نود + اثبات اعمال‌شدن واقعی `.htaccess`)**: پیش از گرفتن قفل و پیش از هر نوشتنی در `state/` یا `public_html`، `init` با درخواست‌های HTTP واقعی (`WebProbe` روی `Http::get` که اکنون هدرهای پاسخ را هم برمی‌گرداند) دو چیز را **مثبت** ثابت می‌کند (تابع `proveWebServerPreconditions()`):
  1. **اتصال endpoint به همین نود (`endpoint_serves_this_public_html`)**: یک توکن تصادفی تازه در `public_html/.well-known/__gisoo-pre-<nonce>/token-<nonce>.txt` نوشته می‌شود و `init` می‌خواهد **همان بایت‌ها** از `GET .../token-<nonce>.txt` برگردد (`HTTP 200` و بدنهٔ دقیقاً برابر توکن). هیچ endpoint دیگری (vhost دیگر، `public_html` نود دیگر، صفحهٔ ۴۰۴/۵۰۲ عمومی، یا سروری که برای همهٔ مسیرها ۲۰۰ HTML می‌دهد) نمی‌تواند این nonce را برگرداند مگر اینکه واقعاً از دیسک همین نود بخواند. اگر `--web-url` اشتباه باشد یا دامنه به نود دیگری برسد، `init` **پیش از هر تغییری** رد می‌شود.
  2. **اعمال‌شدن واقعی `.htaccess` و mod_rewrite برای همین web root**:
     - **درخت قدیمی** (بدون barrier/gate): یک `.htaccess` موقت در `__gisoo-pre-<nonce>/child/` با `RewriteRule ^a\.txt$ missing-<nonce>.txt [L]` باید فایل موجود `a.txt` را به **۴۰۴** برساند (اگر `.htaccess` نادیده گرفته شود، `a.txt` خام با ۲۰۰ سرو می‌شود → رد: `htaccess_rewrite_applied_child`). سپس یک مسیر ناموجود در ریشه (`/__gisoo-pre-route-<nonce>`) باید به front controller قدیمی برسد (نه ۴۰۴/۴۰۳) — یعنی rewrite ریشهٔ `.htaccess` قدیمی فعال است (`htaccess_rewrite_applied_root`).
     - **`init` ادامه‌دار** (وقتی barrier یا gate از قبل نصب است): همان مسیر ناموجود در ریشه باید **۵۰۳** برگرداند (نه ۴۰۴) — و در حالت gate، پاسخ gate باید هدر `X-Gisoo-Instance` همین نود را داشته باشد (`gate_instance_bound`).
     - **مسدودکنندهٔ اجرا (execution blocker)**: اگر `public_html/.htaccess` وجود نداشته باشد یا `RewriteRule` فعال نداشته باشد، اعمال‌شدن `.htaccess` ریشه **بدون تغییر دادن یک فایل قدیمی** قابل اثبات نیست (و اولین نوشتن `init` همان نوشتن barrier در `.htaccess` ریشه است). در این حالت `init` به‌جای ادعای تضمین **صریحاً رد می‌شود** و می‌گوید چه چیزی را برگردانید (`public/index.php` + `public/.htaccess` با `RewriteEngine On` و `RewriteRule ^(.*)$ index.php [QSA,L]`). چون اگر هاست `.htaccess` ریشه را نادیده بگیرد و پروسه بلافاصله پس از نوشتن barrier بمیرد، سایت قدیمی باز می‌ماند؛ این تضمین بدون کنترل وب‌سرور یا داشتن `.htaccess` ریشهٔ قابل‌آزمون ممکن نیست و صریحاً به‌عنوان مانع اجرا اعلام می‌شود.
     - اگر `.htaccess` نادیده گرفته شود (`AllowOverride None`) یا `mod_rewrite` نباشد: با خطای مشخص رد می‌شود و پیام می‌گوید کدام تنظیم سرور را اصلاح کنید. همهٔ فایل‌های probe زیر نام `__gisoo-pre-<nonce>` ساخته و در `finally` (و در شروع اجرای بعدی، اگر پروسه در میانه کشته شود) پاک می‌شوند؛ **هیچ فایل قدیمی تغییر، جابه‌جا یا حذف نمی‌شود** و اگر پیش‌بررسی رد شود، نه `state/` نه `releases/` نه `shared/` نه `backup/` ساخته نمی‌شود.
  - نشانی وب‌سرور: `--web-url=...` ← متغیر محیطی `GISOO_WEB_URL` ← `http://127.0.0.1` با هدر `Host: <نام دامنه>` (نام پوشهٔ دامنه) ← `https://<دامنه>` ← `http://<دامنه>`.
- **پیش‌بررسی `.htaccess`های فرزند**: اگر زیر `public_html` هر `.htaccess` فرزندی `RewriteEngine Off` یا `RewriteOptions IgnoreInherit` داشته باشد، `init` **پیش از هر نوشتنی** رد می‌شود؛ چون چنین فایلی باعث می‌شود وب‌سرور آن پوشه را مستقیم سرو کند و قواعد gate را دور بزند (روی Apache 2.4 تست شده؛ بخش «ریسک‌های وب‌سرور»). پیام خطا مسیر نسبی فایل(ها) را می‌گوید. `public_html/uploads/.htaccess` قدیمی که فقط PHP را منع می‌کند و `Options -Indexes` دارد مشکل‌ساز نیست و رد نمی‌شود.


- بدون یکی از دو گزینهٔ صریح `--legacy-drained-confirmed` یا `--legacy-drain-risk-accepted`، یا بدون `--drain-note` غیرخالی، `init` **پیش از هر تغییری** رد می‌شود (حتی پوشهٔ `state/` ساخته نمی‌شود). دلیل اجباری‌بودن این تأیید: کد جدید نمی‌تواند ثابت کند workerهای قدیمی تمام شده‌اند و خاموش‌بودن cron یا انتظار ثابت مدرک drain نیست (بخش محدودیت‌ها).
- ترتیب مراحل (هر مرحله در `state.json` ثبت می‌شود و `init` قابل ادامه/تکرار است):
  1. `init_barrier`: فایل‌های ورودی قدیمی (`index.php`/`.htaccess`) **ابتدا فقط کپی** می‌شوند به `backup/legacy-public_html-<ts>/` (با hash برابر). سپس gate در **سه نوشتن atomic** نصب می‌شود تا هیچ پنجرهٔ بازی نماند:
     1. `public_html/.htaccess` ← قواعد **barrier** (`deploy/gate/barrier.htaccess`، نشانگر `gisoo-gate-mode: barrier`): همهٔ URLها 503 در سطح وب‌سرور (بدون اجرای PHP)، به‌جز فایل‌های ACME موجود زیر `.well-known`؛ اگر mod_rewrite نباشد 403 (fail closed).
     2. `public_html/index.php` ← خود gate (fail closed: در statusهای `initializing/closed/...` همیشه 503).
     3. `public_html/.htaccess` ← قواعد **gate** (`deploy/gate/.htaccess`، نشانگر `gisoo-gate-mode: gate`): همه به `/index.php`، منع dotfile و هر PHP/CGI جز خود gate.
     قطع پردازه بین این نوشتن‌ها سایت را **بسته** نگه می‌دارد (بارrier .htaccess + هر index.php قدیمی یا gate = همه 503 در سطح وب‌سرور، PHP اجرا نمی‌شود)؛ `init` در اجرای بعدی نصب را idempotent تکرار می‌کند. تست‌های `crash_after_barrier_htaccess` و `crash_between_gate_writes` این را می‌سنجند (روی Apache واقعی نیز تأیید شد).
  2. `init_barrier_verify`: **اثبات اثربخشی سد با HTTP واقعی پیش از هر مهاجرت** — بررسی‌های `proveThroughWebServer()` روی وب‌سرور واقعی (فایل‌های probe با nonce یکتا زیر `public_html` ساخته و همیشه پاک می‌شوند). **هر پاسخ باید مثبت به همین نود گره خورده باشد**: gate روی همهٔ پاسخ‌های خودش (503 نگهداری، `/deploy-status.json`، ۴۰۴، ۳۰۴، استاتیک، پاسخ برنامهٔ فعال) هدر `X-Gisoo-Instance: <instance_id>` را برمی‌گرداند و `init` هدر هر پاسخ را با `instance_id` موجود در `state.json` همین نود مقایسه می‌کند. `<instance_id>` یک شناسهٔ تصادفی ۳۲-هگزا در `state.json` است که فقط `release.php` آن را می‌نویسد (در `State::blank()` ساخته می‌شود و در `init` ادامه‌دار هم اگر نبود ساخته می‌شود) و از بیرون web root خوانده می‌شود؛ پس هیچ vhost/نود دیگر یا صفحهٔ ۴۰۴/۵۰۲ عمومی نمی‌تواند آن را جعل کند. اگر هدر با `instance_id` همین نود برابر نباشد، همان بررسی شکست می‌خورد (`instance_bound=false`) و `init` ادامه نمی‌دهد:
     - `/` و `/index.php` و یک مسیر پویا (`/__gisoo-route-<nonce>`) ← **503 با صفحهٔ نگهداری و هدر `X-Gisoo-Instance` همین نود**؛
     - `/deploy-status.json` ← **200 با JSON صادق و هدر `X-Gisoo-Instance` همین نود** (`serving:false`, `active_sha:null`, `status` مجاز, `generated_at`)؛
     - فایل استاتیک موجود در web root (`/__gisoo-static-<nonce>.txt`) ← باید به **gate همین نود** rewrite شود: 503 با صفحهٔ نگهداری و هدر instance (نه صرفاً «توکن نیست»؛ اگر پاسخ ۴۰۴/۵۰۲/صفحهٔ دیگری باشد شکست است) و توکن در پاسخ نیست؛
     - فایل PHP مستقیم در web root (`/__gisoo-php-<nonce>.php`) ← **۴۰۳ دقیق** از قاعدهٔ منع `.htaccess` gate، توکن و فایل side-effect نیست (یعنی هرگز اجرا نمی‌شود)؛
     - `/.htaccess` ← **۴۰۳** و محتوایش افشا نمی‌شود؛
     - فایل ACME موجود زیر `.well-known/...` ← مستقیم با محتوای کامل سرو می‌شود (تجدید گواهی خراب نشود) — توجه: probeهای `__gisoo-pre-*` برای این بررسی انتخاب نمی‌شوند؛
     - یک پوشهٔ probe با `.htaccess` فرزند (rewrite پویا): مسیر پویا ← 503 + هدر instance؛ استاتیک ← rewrite به gate (503 + هدر instance)؛ PHP ← ۴۰۳ (قواعد ریشه قبل از قواعد فرزند اعمال می‌شوند).
     نتیجهٔ هر مرحله در `state.init.barrier_proof` / `state.init.gate_proof` (`ok`, `endpoint`, `instance_id`, `checks`, `error`) و `events.log` ثبت می‌شود. اگر این اثبات شکست بخورد، `init` با خطا متوقف می‌شود و **هیچ فایل config/uploads/web-root قدیمی جابه‌جا نشده است**؛ پیام خطا صریح می‌گوید اگر سرور `.htaccess` را اعمال نکند (مثلاً `AllowOverride None`) یا mod_rewrite نباشد، web root قدیمی هنوز باز است و باید تنظیم وب‌سرور اصلاح و `init` دوباره اجرا شود (تست‌شده با سرور شبیه‌سازی‌شده در حالت‌های `ignore-htaccess` و `no-rewrite`، با Apache واقعی، و با تست دست‌کاری `instance_id` در میانهٔ اثبات).
  3. `init_config`: کپی اتمیک `app/config/config.local.php` به `shared/config.local.php` و بررسی بایت‌به‌بایت. نسخهٔ قدیمی هنوز حذف نمی‌شود.
  4. `init_uploads`: انتقال فایل‌های واقعی `public_html/uploads/*` به `shared/uploads/` (rename، در صورت شکست copy + hash، تعارض → خطا؛ symlink رد می‌شود). شمارندهٔ انتقال در state ذخیره می‌شود تا ادامه پس از قطع، دوباره‌شماری نکند.
  5. `init_legacy_webroot`: بقیهٔ محتوای قدیمی `public_html` (assets، uploads خالی، ...) **کپی** به backup می‌شود، با `backupCovers()` (هر فایل مبدأ باید در backup با همان sha256 باشد) تأیید می‌شود و سپس اصل حذف می‌شود. `.well-known` (ACME/گواهی TLS) حفظ می‌شود. کپی/حذف برای هر ورودی طوری است که اجرای مجدد پس از قطع، backup را کامل می‌کند (superset مجاز است).
  6. `init_verify`: اثبات دوبارهٔ gate با HTTP واقعی (همان مجموعهٔ بررسی‌ها → `state.init.gate_proof`) و بررسی اینکه web root فقط `index.php` + `.htaccess` (+ `.well-known`) دارد. **فقط در این نقطه** نسخهٔ قدیمی `config.local.php` (اگر با shared یکسان باشد) حذف می‌شود.
  7. ثبت نهایی: `status=closed`, `stage=initialized`, `init.complete=true`, `init.completed_at`.
- در هر خطا/قطع در هر مرحله از `init`، وضعیت `failed` (یا `interrupted` اگر قفل آزاد باشد و state روی `initializing` مانده باشد)记录下来 و سایت **503** می‌ماند؛ `init` هرگز نسخه‌ای را فعال نمی‌کند.
- `init` نیمه‌کاره با اجرای دوبارهٔ همان دستور (با تأیید drain) **از همان‌جا ادامه می‌یابد**؛ `resumed: true` در خروجی. `recover` هم وضعیت را `failed` می‌کند ولی gate را برنمی‌دارد و `init` همچنان قابل ادامه است.
- `deploy`/`prepare`/`activate` تا وقتی `init.complete=true` نشده باشد رد می‌شوند.
- فایل‌های موقت `state`/`shared` (باقی‌ماندهٔ نوشتن atomic پس از قطع) و فایل‌های probe باقی‌ماندهٔ `__gisoo-*` در `public_html` در شروع `init` پاک‌سازی می‌شوند.

> اگر هاست نتواند این تضمین‌ها را فراهم کند (مثلاً `flock`/atomic rename کار نکند، یا `zip`/JSON نباشد)، `init`/`deploy`/`activate` **رد می‌شوند** و چیزی تغییر نمی‌کند. `proc_open` لازم **نیست**: بررسی سلامت در صورت نبودن آن در خود پردازهٔ CLI اجرا می‌شود (بخش ۳). این رفتار عمدی است: بدون سد قابل اثبات، عملیات انجام نمی‌شود.

## ۱.۵) قواعد `.htaccess` و ریسک‌های وب‌سرور (Apache/LiteSpeed)

دو فایل قواعد در `deploy/gate/` هست و `init` آن‌ها را (با نوشتن atomic) در `public_html/.htaccess` می‌نشاند؛ خط نشانگر `gisoo-gate-mode: barrier|gate` مشخص می‌کند کدام فعال است:

- **`barrier.htaccess`** (فقط در حین `init`، پیش از جایگزینی index.php): `Options -Indexes`؛ اگر mod_rewrite باشد: `RewriteEngine On`, `RewriteOptions InheritDownBefore`, فایل‌های موجود زیر `.well-known/` مستقیم سرو، **بقیه 503** (`RewriteRule ^ - [R=503,L]`)؛ اگر mod_rewrite نباشد: `<IfModule !mod_rewrite.c>` → `Require all denied` (403 fail closed).
- **`.htaccess` (gate)**: `Options -Indexes`؛ داخل `mod_rewrite`: `RewriteOptions InheritDownBefore`، منع dotfile/dot-directory جز `.well-known`، `^index\.php$ - [L]`، منع هر PHP/CGI جز gate (`\.(php[0-9]?|phtml|phar|cgi|pl|py|sh)$ - [F,NC,L]`)، سرو مستقیم فایل موجود زیر `.well-known/`، و در آخر **همه به `/index.php`** (`RewriteRule ^(.*)$ /index.php [QSA,L]`؛ `REQUEST_URI` اصلی حفظ می‌شود). بیرون `mod_rewrite`: هم `Require all denied` (بدون mod_rewrite) و هم `<FilesMatch "(?i)^(?!index\.php$).*\.(php…)$"> Require all denied` به‌عنوان لایهٔ دفاعی مستقل از rewrite. `mod_expires` (کش ۳۰ روزهٔ assetها) هم هست.

یافته‌های آزمون روی **Apache httpd 2.4.72 واقعی** (mod_rewrite + mod_authz_core + mod_actions با CGI wrapper):

| درخواست | نتیجه در حالت gate | توضیح |
|---|---|---|
| `/` , `/index.php`, `/category/perfume`, `/__dyn` | 503 از gate | rewrite به `/index.php`؛ `REQUEST_URI` و query حفظ می‌شوند |
| `/assets/legacy.css` (فایل موجود در web root) | 503 از gate | در چیدمان جدید استاتیک از web root سرو نمی‌شود؛ از `/assets/<sha>/` توسط gate |
| `/uploads/evil.php`, `/evil.php` | 403 | هرگز اجرا نمی‌شود (rewrite و FilesMatch) |
| `/.htaccess` | 403 | محتوا افشا نمی‌شود |
| `/.well-known/acme-challenge/token.txt` | 200 مستقیم | برای تجدید گواهی TLS |
| پوشهٔ فرزند با `.htaccess` خودش (`RewriteEngine On` + rewrite پویا) | 503 از gate | `InheritDownBefore` + هدف مطلق `/index.php` باعث می‌شود قواعد ریشه اول اعمال شوند |
| **Apache با `AllowOverride None`** (`.htaccess` نادیده) | **Fileها مستقیم، PHP اجرا** | اثبات HTTP در `init` این را می‌گیرد (فایل probe مستقیم سرو/اجرا می‌شود → شکست) |
| **mod_rewrite نباشد** | 403 (fail closed) | اثبات HTTP انتظار 503 دارد → شکست و init متوقف می‌شود |

**ریسک باقی‌ماندهٔ شناخته‌شده (قابل رفع فقط با حذف فایل):** یک `.htaccess` **فرزند** که rewrite را خاموش کند (`RewriteEngine Off`) یا وراثت را نادیده بگیرد (`RewriteOptions IgnoreInherit`) باعث می‌شود Apache آن پوشه را مستقیم سرو کند؛ اگر آن فایل `<FilesMatch ...> Require all granted` هم داشته باشد، PHP آن پوشه دوباره اجرا می‌شود (روی Apache واقعی تست شد: `200 EXEC`). قواعد ریشه نمی‌توانند این را خنثی کنند، بنابراین:
- `init` **پیش از هر نوشتنی** کل `public_html` را اسکن می‌کند و اگر چنین فایلی باشد رد می‌شود (مسیر نسبی را می‌گوید)؛
- حتی اگر چنین فایلی بعداً (پس از init) ساخته شود، درخواست‌های همان پوشه به gate نمی‌رسند (به‌جای 503، استاتیک مستقیم/404). `init_verify` فقط پوشهٔ probe خودش را می‌آزماید؛ برای اطمینان کامل، هر `.htaccess` فرزند باقی‌مانده در `public_html` را حذف کنید (چیدمان جدید فقط `index.php`، `.htaccess` و `.well-known` را در web root نگه می‌دارد؛ `init` بقیه را به backup منتقل می‌کند — پس عملاً بعد از init هیچ `.htaccess` فرزندی نمی‌ماند).
- **LiteSpeed**: `RewriteOptions InheritDown*` را به‌طور قابل‌اعتماد پیاده نمی‌کند (گزارش‌های پشتیبانی). برای همین `init` نتیجه را با HTTP واقعی اثبات می‌کند و به رفتار Apache تکیه نمی‌کند؛ اگر سرور LiteSpeed قواعد ریشه را قبل از فرزند اعمال نکند، اثبات پوشهٔ probe در `init` شکست می‌خورد و init متوقف می‌شود (fail closed).

## ۱.۶) اتصال endpoint، چند نود، و تضمین fail-closed «اولین تغییر» (پاسخ صریح به بازبینی)

سه سؤال بازبینی و پاسخ عملی در کد/تست:

**۱) «شاید پاسخ 503/۴۰۴ از یک endpoint اشتباه باشد» — اتصال مثبت به همین نود.**
`state.json` هر نود یک `instance_id` تصادفی ۳۲-هگزا دارد (خارج از `public_html`). gate روی **همهٔ** پاسخ‌هایش هدر `X-Gisoo-Instance` را با همین مقدار می‌فرستد (`/`، `/index.php`، مسیر پویا، `/deploy-status.json`، ۴۰۴، ۳۰۴، استاتیک‌ها و پاسخ برنامهٔ فعال). `init` در **دو جا** هدر را با `state.json` همین نود مقایسه می‌کند:
- در **پیش‌بررسی** (`proveWebServerPreconditions()`): ابتدا یک توکن nonce تازه فقط در `public_html/.well-known/__gisoo-pre-<nonce>/` همین نود نوشته می‌شود و باید **همان بایت‌ها** برگردد؛ یعنی endpoint واقعاً از دیسک همین نود می‌خواند (نه vhost دیگر، نه نود دیگر، نه صفحهٔ عمومی). در `init` ادامه‌دار (gate نصب‌شده) علاوه بر این، پاسخ `/deploy-status.json` باید هدر `X-Gisoo-Instance` همین نود را داشته باشد.
- در **اثبات سد** (`proveThroughWebServer()`): هر پاسخ gate باید `instance_bound=true` باشد (هدر `X-Gisoo-Instance` دقیقاً `state.instance_id`)؛ بررسی‌های فایل استاتیک/PHP هم به‌جای «توکن نیست» مثبت‌اند: استاتیک موجود باید به **gate همین نود** rewrite شود (503 + صفحهٔ نگهداری + هدر instance)، و PHP مستقیم باید **۴۰۳ دقیق** بگیرد. اگر کسی `state.json` یا gate را عوض کند، `instance_bound=false` می‌شود و اثبات شکست می‌خورد (تست `tampered instance id during proof`).
- `smoke` هم اگر `instance_id` در state باشد، هدر `X-Gisoo-Instance` پاسخ‌های `/deploy-status.json` و `/` را با آن مقایسه می‌کند و اختلاف را «wrong domain/vhost/endpoint» گزارش می‌کند.

**۲) «چند نود روی یک هاست».** هر نود (دایرکتوری دامنه) `public_html` و `state.json` و `instance_id` جدا دارد. تست‌ها این سناریوها را پوشش می‌دهند: `init` نود A در حالی که `--web-url` به `public_html` نود B اشاره می‌کند → رد پیش از هر نوشتن (توکن nonce نود A در B وجود ندارد)؛ `init` نود B وقتی endpoint در واقع gate نود A (۵۰۳ با `instance_id` نود A) است → رد؛ سپس init هر دو نود با `web root` خودشان موفق و `instance_id` متفاوت؛ پاسخ gate هر نود فقط هدر نود خودش را دارد. همچنین endpoint عمومی که برای همهٔ مسیرها ۲۰۰ HTML می‌دهد رد می‌شود (بدنهٔ پاسخ باید دقیقاً توکن nonce باشد).

**۳) «اگر `.htaccess` اعمال نشود، قطع بین نوشتن‌ها fail-closed تضمین نمی‌شود».** پاسخ در دو لایه:
- **پیش از اولین نوشتن**، `init` اعمال‌شدن واقعی `.htaccess` و mod_rewrite را برای همین web root اثبات می‌کند (بخش ۱ بالا): `.htaccess` فرزند با `RewriteRule` که باید فایل probe موجود را به ۴۰۴ ببرد؛ rewrite ریشهٔ `.htaccess` قدیمی که باید مسیر ناموجود را به front controller برساند؛ و در `init` ادامه‌دار که barrier/gate نصب است، مسیر ناموجود ریشه باید ۵۰۳ بدهد. اگر `AllowOverride None` یا `mod_rewrite` نباشد، `init` **پیش از ساخت `state/` یا هر نوشتنی** رد می‌شود (تست: هیچ فایل/پوشه‌ای ساخته یا تغییر نمی‌کند).
- **مانع اجرا (execution blocker) به‌جای ادعای تضمین**: اگر `public_html/.htaccess` وجود نداشته باشد یا `RewriteRule` فعال نداشته باشد، اثبات اعمال‌شدن `.htaccess` **ریشه** بدون تغییر دادن یک فایل قدیمی ممکن نیست (و اولین نوشتن `init` همان نوشتن barrier در `.htaccess` ریشه است). در این حالت `init` صریحاً رد می‌شود و می‌گوید فایل‌های ورودی قدیمی (`public/index.php` + `public/.htaccess`) را برگردانید؛ **هیچ تضمینی ادعا نمی‌شود** و کاری انجام نمی‌شود. برای هاستی که `.htaccess` ریشه را نادیده می‌گیرد ولی زیرپوشه‌ها را اعمال می‌کند (پیکربندی ناسازگار `AllowOverride`)، این پیش‌بررسی هم نمی‌تواند قبل از اولین نوشتن چیزی را ثابت کند؛ تنها راه حذف کامل این ریسک، کنترل وب‌سرور (تأیید `AllowOverride`/`mod_rewrite` در تنظیمات vhost) یا وجود `.htaccess` ریشه با rewrite است — و همین صریحاً به‌عنوان محدودیت/مانع اجرا اعلام می‌شود، نه به‌عنوان تضمین.

**۴) قطع پیش از اولین اثبات.** اگر پروسه دقیقاً بعد از نصب barrier/gate و **قبل** از اولین اثبات HTTP بمیرد (`crash_after_gate_install`)، سایت باید همان لحظه بسته باشد. چون پیش‌بررسی اعمال‌شدن `.htaccess` را پیش از نوشتن ثابت کرده، تست نشان می‌دهد در آن لحظه `/` و `/assets/...` از طریق وب‌سرور ۵۰۳ (با هدر `X-Gisoo-Instance`) هستند، legacy سرو نمی‌شود، و `init` ادامه‌دار کامل می‌شود. اگر پروسه در **خود پیش‌بررسی** کشته شود (`crash_during_preflight`)، هیچ `state/`/`releases/`/`shared/`/`backup/` ساخته نشده، فایل‌های قدیمی دست‌نخورده‌اند، فقط یک پوشهٔ probe بی‌اثر `__gisoo-pre-*` زیر `.well-known` باقی می‌ماند که اجرای بعدی پاکش می‌کند.

## ۲) منشأ artifact (provenance) — اثبات مستقل از نام فایل و manifest خودساخته

`prepare`/`deploy` پیش از استخراج، آرشیو را با یک **منبع مستقل و مورد اعتماد** مقایسه می‌کند: API داده‌های Git در GitHub (پیش‌فرض `https://api.github.com`، قابل تغییر فقط از CLI با `GISOO_RELEASE_API_BASE` و در صورت نیاز `GISOO_GITHUB_TOKEN`).

آنچه بررسی می‌شود (`deploy/lib/Provenance.php`):

1. commit مربوط به `<sha>` از منبع provenance گرفته می‌شود و باید `sha` یکسان و `tree.sha` معتبر برگرداند.
2. فهرست بازگشتی (recursive) آن tree گرفته می‌شود و باید **truncated=false** و `sha` برابر tree اعلامی باشد؛ همهٔ آرگومان‌های ناامن (مسیر مطلق، `..`، بک‌اسلش، NUL، تکراری) رد می‌شوند؛ submodule و symlink در tree رد می‌شوند.
3. **شیءهای tree بازسازی و هش می‌شوند**: برای هر دایرکتوری (ریشه و تودرتو) هش git tree محاسبه و با SHA اعلامی مقایسه می‌شود؛ یک فهرست دست‌خورده/ناسازگار رد می‌شود.
4. برای هر ورودی آرشیو، محتوا خوانده و **git blob SHA-1** آن با blob اعلامی همان مسیر در commit tree مقایسه می‌شود؛ مجموعهٔ فایل‌های آرشیو باید دقیقاً برابر مجموعهٔ فایل‌های commit tree باشد (فایل اضافه/کم → رد). سقف تعداد فایل (۲۰٬۰۰۰) و حجم (۲۵۶ MiB) هم اعمال می‌شود.
5. نام ریشهٔ آرشیو (`gisoo-ahvaz-<sha>/`) هم بررسی می‌شود، اما فقط به‌عنوان **بررسی شکل** و نه مدرک منشأ.

نتیجه: یک artifact محلی که نام درست `gisoo-ahvaz-<sha>.zip` دارد و SHA درست را یدک می‌کشد ولی محتوایش دست‌خورده است، **با `provenance_failed` رد می‌شود** (تست شده است، از جمله حالت‌های خطای منبع provenance: 404/500/JSON نامعتبر/truncated/tree ناسازگار). خطای منبع provenance = رد انتشار (fail closed). manifest هر نسخه (`release.json`) خلاصهٔ provenance را نگه می‌دارد: `source=github-api-commit-tree`, `api_base`, `commit_sha`, `tree_sha`, `archive_sha256`, `verified_at`؛ `verifyRelease` وجود این رکورد را الزامی می‌داند.

> پیامد عملی: برای `--artifact=PATH` هم به دسترسی خروجی به `api.github.com` (یا یک منبع سازگار از طریق `GISOO_RELEASE_API_BASE` روی CLI) نیاز است. اگر هاست به GitHub دسترسی ندارد، باید یک آینهٔ API سازگار محلی فراهم شود؛ در غیر این صورت `prepare`/`deploy` رد می‌شود. این محدودیت عمدی است: بدون اثبات مستقل، آرشیو قابل اعتماد نیست.

## ۳) بررسی سلامت پیش از بازکردن سایت (health gate)

پیش از آنکه یک نسخه در state `active` شود، **یک بررسی سلامت واقعی از برنامه + دیتابیس + SHA** اجرا می‌شود:

- اجرا روی `deploy/probe/health.php release <sha> <releaseRoot> <sharedConfig> <sharedUploads>` یا مستقیماً `HealthProbe::runInProcess()` — یعنی همان کدی که gate در یک درخواست واقعی اجرا می‌کند، ولی **بدون وب‌سرور و بدون مسیر عمومی**؛ در این لحظه state هنوز `activating`/بسته است و سایت 503 می‌دهد. کد probe یکجاست (`deploy/lib/HealthProbe.php`) تا هر دو حالت دقیقاً یک بررسی انجام دهند.
- probe این‌ها را بررسی می‌کند و یک خط `GISOO_HEALTH_RESULT:{json}` برمی‌گرداند: رندر صفحهٔ خانه با `http_code=200` و `</html>` و URLهای asset سنجاق‌شده به همان SHA (`/assets/<sha>/`)، نبود Throwable/fatal، اینکه `AppConfig::sourceFile()` دقیقاً `shared/config.local.php` است (نه کپی داخل انتشار یا `config.example.php`)، اتصال PDO برقرار است، `SELECT 1` جواب می‌دهد و جدول‌های `settings`, `categories`, `products` قابل خواندن‌اند.
- **دو حالت اجرا، یک بررسی (بدون نیاز به `proc_open`)**:
  - **حالت فرزند (`mode: "child"`)** — وقتی `proc_open` فعال است و یک PHP CLI قابل اجرا هست: probe در پردازهٔ فرزند PHP اجرا می‌شود، پس fatal/`exit()` برنامهٔ کاندید نمی‌تواند پردازهٔ deploy را تحت تأثیر قرار دهد و یک مهلت سخت ۶۰ ثانیه (`proc_open` timeout) اعمال می‌شود.
  - **حالت درون‌پردازه‌ای (`mode: "in_process"`)** — وقتی `proc_open` غیرفعال است (هاست اشتراکی) یا پردازهٔ فرزند PHP اصلاً اجرا نمی‌شود: **همان** تابع `HealthProbe::runInProcess()` در خود پردازهٔ CLI اجرا می‌شود. یک **shutdown guard** پیش از اجرای هر کد برنامهٔ کاندید ثبت می‌شود: اگر برنامه `exit()`/`die()` صدا بزند یا با fatal بمیرد، guard نتیجه را «شکست سلامت» ثبت می‌کند (`health.ok=false`, `status=failed`, `stage=health_check_failed`)، یک خط JSON شکست روی stdout می‌نویسد و پردازه با کد غیرصفر خارج می‌شود — یعنی حتی اگر برنامه قبل از `exit(0)` کل صفحه را رندر کرده باشد، هرگز «سالم» حساب نمی‌شود. state فقط وقتی `active` می‌شود که probe **بدون abort و با `ok:true`** برگردد (یک نوشتن atomic). همین حالت همچنین وقتی `proc_open` فعال است ولی PHP CLI قابل اجرا نیست (مثلاً `GISOO_PHP_BIN` نامعتبر یا باینری موجود نیست) به‌عنوان **fallback** استفاده می‌شود و دلیل آن در `health.child_note` ثبت می‌شود؛ فقط timeout پردازهٔ فرزند شکست قطعی است.
  - در حالت درون‌پردازه‌ای **مهلت سخت جداگانه‌ای وجود ندارد** (این محدودیت صریح است): اگر DLL/کد کاندید بی‌نهایت حلقه بزند یا روی I/O معلق بماند، پردازهٔ deploy همان‌جا معطل می‌ماند؛ اما state در همان `activating`/`health_check` می‌ماند و سایت بسته (503) است و با `recover`/`activate` بعدی قابل ادامه است. اگر هاست PHP CLI با `proc_open` دارد، حالت فرزند (با timeout) ترجیح داده می‌شود.
  - `capabilities` فیلد `health_check` را نشان می‌دهد: `mode` (`child` یا `in_process`)، `child_process` (boolean) و توضیح؛ `child_php.ok` هم صادقانه گزارش می‌شود. رکورد سلامت در state هم فیلد `mode` (و در حالت درون‌پردازه‌ای `child_note`) دارد.
- `ReleaseManager::runHealthCheck()` نتیجه را با SHA درخواستی تطبیق می‌دهد (SHA متفاوت → شکست) و رکورد `health` را در state ذخیره می‌کند: `ok, sha, checked_at, mode, reason, http_code, has_html, has_sha_assets, config_source_ok, db_connected, db_query_ok, db_tables_ok, schema_contract_status, schema_contract_ok, schema_contract_sha256, schema_sql_status, schema_checked, schema_missing, schema_error, elapsed_ms` (و در حالت درون‌پردازه‌ای `child_note`).
- **ترتیب `deploy`**: بستن سایت (closed) → `deploying` → دانلود → provenance → استخراج/verify/نصب → `activating` → verify نهایی → `stage=health_check` → اجرای probe → اگر ok نبود `HealthCheckException` (وضعیت `failed`/`stage=health_check_failed`، سایت **بسته** می‌ماند) → در صورت ok، **یک نوشتن atomic state** که هم `status=active`/`active_sha` و هم رکورد `health` را با هم ثبت می‌کند.
- **ترتیب `activate`/`rollback`**: verify نسخهٔ هدف → ورود به `activating` با `active_sha=null` (بسته) → verify نهایی → health check → نوشتن atomic نهایی.
- **هیچ مسیر عمومی برای health وجود ندارد**؛ probe در `deploy/probe/` (بیرون web root و بیرون artifact) است و حتی اگر کسی آدرس آن را از وب صدا بزند، `PHP_SAPI !== 'cli'` → 403.
- gate فقط وقتی سرو می‌کند که `state.status === 'active'`, `active_sha` موجود, فایل‌های نسخه و `shared/config.local.php` موجود, و `health.ok === true && health.sha === active_sha` باشند. یعنی حتی `state.json` دست‌کاری‌شده بدون رکورد سلامت معتبر برای همان SHA باعث 503 می‌شود (تست شده).
- در `/deploy-status.json` فیلد `health_ok` اضافه شده (فقط boolean؛ بدون جزئیات). `status`/`smoke` هم رکورد سلامت را نشان می‌دهند و `smoke` ناسازگاری `serving`/`health_ok` عمومی با وضعیت محلی و سنجاق‌نبودن assetها به SHA فعال را خطا می‌گیرد.
- اگر دیتابیس در زمان deploy خراب باشد: در `deploy`، probe آمادگی DB **پیش از بستن** سایت اجرا می‌شود؛ اگر DB آن لحظه در دسترس نباشد، `schema_check_failed` برمی‌گردد و **هیچ تغییری در state/سرویس رخ نمی‌دهد** (نسخهٔ فعال همان‌طور سرو می‌کند). اگر DB پس از آن و داخل پنجرهٔ maintenance از دست برود، health/preflight شکست می‌خورد و سایت **بسته** می‌ماند (`failed/closed`, `active_sha=null`, 503) تا مشکل رفع و `activate` دوباره اجرا شود (این fail-closed عمدی است؛ انتشار بدون اثبات سلامت باز نمی‌شود).

**نیاز هاست برای health:** هیچ‌کدام از دو حالت به `proc_open` وابسته نیست. اگر `proc_open` فعال و PHP CLI قابل اجرا باشد، probe در پردازهٔ فرزند با timeout ۶۰ ثانیه‌ای اجرا می‌شود (ترجیحی). اگر `proc_open` در `disable_functions` باشد یا PHP CLI قابل اجرا نباشد، همان probe در پردازهٔ deploy اجرا می‌شود و shutdown guard آن را fail-closed نگه می‌دارد. `GISOO_PHP_BIN` (اختیاری) همچنان مسیر PHP CLI را برای حالت فرزند تعیین می‌کند. `capabilities` هر دو حالت را نشان می‌دهد.

## ۳.۱) قرارداد schema وابسته به نسخه (Health سازگاری دیتابیس را پیش از فعال‌سازی می‌سنجد)

نسخهٔ هدف پیش از فعال‌شدن باید با دیتابیس زنده سازگار باشد. از این پس health فقط «اتصال + `SELECT 1` + سه جدول» را نمی‌سنجد؛ **الزامات schema خودِ همان artifact** را از دو منبع هش‌شده داخل انتشار می‌خواند و با متادیتای واقعی دیتابیس مقایسه می‌کند:

- `database/schema.sql` (فایل الزامی هر انتشار): هر جدول/ستونی که در `CREATE TABLE`های آن اعلام شده باید در دیتابیس موجود باشد **و تعریف آن (نوع با UNSIGNED، nullability و default) با policy سازگاری زیر مطابقت کند**. این کار بررسی را **خودکار نسخه‌آگاه** می‌کند: نسخهٔ ۴B که `schema.sql` آن `products.inventory_version BIGINT UNSIGNED NOT NULL DEFAULT 0` را اعلام می‌کند تا وقتی این ستون با **همین تعریف دقیق** در دیتابیس نباشد فعال نمی‌شود (حتی اگر `schema-contract.json` هیچ قاعدهٔ صریحی برای آن ستون نداشته باشد — مثلاً artifact واقعی ترکیب PR #65+#66)، ولی نسخهٔ قدیمی‌تر که این ستون را اعلام نمی‌کند از ستون اضافی متأثر نیست و همچنان deploy/rollback می‌شود.
  - **policy سازگاری (ترتیب اعمال: اول بررسی قرارداد/نشان digest و parse `schema.sql`، سپس وجود جدول‌ها، سپس وجود ستون‌ها، سپس نوع/nullable/default):** فقط جدول‌ها/ستون‌هایی که خود نسخه اعلام کرده بررسی می‌شوند؛ جدول یا ستون اضافه در دیتابیس هرگز شکست نمی‌دهد (rollback نسخهٔ قدیم روی DB جدید سالم می‌ماند). نوع به‌صورت canonical مقایسه می‌شود: حروف بزرگ/فاصله، عرض نمایش اعداد (`bigint(20)`≡`bigint`) و شکل `TINYINT(1)` نادیده گرفته می‌شود؛ `BOOLEAN`≡`TINYINT`؛ **UNSIGNED دقیقاً مقایسه می‌شود**؛ طول/دقت `VARCHAR`/`CHAR`/`DECIMAL` باید برابر باشد. `ENUM(...)`: فهرست و ترتیب مقادیر باید دقیقاً برابر باشد (در fixture تست SQLite، `ENUM` به‌صورت `TEXT` ساخته می‌شود و فقط روی درایور sqlite نوع `TEXT` پذیرفته می‌شود). `JSON`: در MySQL 8 `json` و در MariaDB `LONGTEXT` (پیاده‌سازی JSON به‌صورت alias) پذیرفته می‌شود و در sqlite `TEXT`. nullability باید عیناً مطابق `schema.sql` باشد. default پس از نرمال‌سازی نقل‌قول‌ها و شکل‌های `CURRENT_TIMESTAMP` مقایسه می‌شود؛ ستون بدون `DEFAULT` یعنی نبودِ default در دیتابیس. `AUTO_INCREMENT`، `ON UPDATE`، کلیدها، index، collation و comment مقایسه نمی‌شوند (قرارداد ذخیره‌سازی ستون را تغییر نمی‌دهند). قواعد صریح `schema-contract.json` نوع/nullable/default خودشان را با قواعد سخت‌گیرانهٔ `typesMatch`/`defaultsMatch` اعمال می‌کنند و در زمان ساخت artifact با `schema.sql` cross-check می‌شوند (قاعده نمی‌تواند خلاف `schema.sql` باشد).
- `database/schema-contract.json` (اختیاری، توصیه‌شده): الزامات صریح کد نسخه شامل نوع/`nullability`/`default` ستون‌ها، مثلاً
  ```json
  { "format": 1, "release": "phase4b",
    "requires": [ { "table": "products", "column": "inventory_version",
                    "type": "BIGINT UNSIGNED", "nullable": false, "default": "0" } ] }
  ```
  اگر فایل نباشد، نسخه «بدون قرارداد» است (`schema_contract_status="absent"`) و بررسی‌های `schema.sql` (وجود **و تعریف**) همچنان اجرا می‌شوند. اگر فایل باشد ولی نامعتبر/ناخوانا/دارای فرمت ناشناخته/قاعدهٔ تکراری یا نامعتبر باشد یا با digest ثبت‌شده در manifest نخواند، health **fail-closed** می‌شود (`schema_contract_invalid`).
- **اعتماد به metadata (تحلیل):** هر دو فایل از پوشهٔ نسخهٔ نصب‌شده خوانده می‌شوند؛ درست پس از `Artifact::verifyRelease` که هش همهٔ فایل‌ها و `tree_hash` را با `release.json` می‌سنجد و پیش از آن provenance مستقل (GitHub Git Data API) درخت commit را اثبات کرده است. manifest هم `schema_contract.sha256` را ثبت می‌کند و `verifyRelease` عدم تطابق را رد می‌کند؛ بنابراین جابه‌جایی/جعل قرارداد در نسخهٔ نصب‌شده پیش از هر بررسی‌ای رد می‌شود (تست‌شده). از repo کاری، متغیر محیطی یا دیتابیس هیچ الزامی خوانده نمی‌شود. `Artifact::buildRelease()` هم `schema.sql` را parse می‌کند و قرارداد را با آن cross-check می‌کند؛ قرارداد ناسازگار یا `schema.sql` غیرقابل‌parse در زمان ساخت artifact رد می‌شوند و به هاست نمی‌رسند. محدودیت صریح: صحت خودِ اعلامیه به همان اندازه provenance نسخه معتبر است؛ commitی که ستونی را که کدش واقعاً می‌خواند در اعلامیه نیاورده باشد نقص نسخه است، ولی رندر واقعی برنامه در health همان مسیر را مستقل هم می‌آزماید (خطای «ستون وجود ندارد» در رندر، health را شکست می‌دهد حتی اگر قرارداد آن را نگفته باشد).
- **زمان و ترتیب (قبل و بعد از cutover):**
  1. **پیش‌پرواز پیش از ورود به `activating`** (`ReleaseManager::preflightSchemaContract`): الزامات نسخهٔ هدف روی دیتابیس زنده (فقط SELECT روی `information_schema.COLUMNS` یا `PRAGMA table_info`؛ **هیچ DDL یا migration**) سنجیده می‌شود. در `activate`/`rollback` این پیش‌پرواز **پیش از هر تغییری در state** اجرا می‌شود؛ پس ناسازگاری، DB غیرقابل‌دسترس یا config غیرقابل‌استفاده، نسخهٔ فعال قبلی را اصلاً مختل نمی‌کند (state، `active_sha`، `revision` و سرویس دست‌نخورده؛ تست‌شده). در `deploy` پیش از تغییر وضعیت به `activating` اجرا می‌شود (پس از close/prepare).
  2. **تکرار در health پیش از نوشتن atomic `active`**: probe همان ارزیابی را روی اتصال خود برنامهٔ کاندید تکرار می‌کند. اگر DDL بین پیش‌پرواز و این نقطه انجام شود (race)، این مرحله آن را می‌گیرد و release هرگز `active` نمی‌شود.
  2b. **تأیید نهایی schema بلافاصله پیش از نوشتن atomic `active`:** پس از health و درست پیش از `activateState()` (نقطهٔ `after_health`)، `preflightSchemaContract` یک بار دیگر اجرا می‌شود. پنجرهٔ باقی‌مانده (بین این خواندنِ فقط‌خواندنی و نوشتن atomic state) بدون قفل‌کردن DDL روی MySQL قابل حذف کامل نیست؛ این تحلیل صریح در بخش «race بررسی schema و DDL» آمده است.
  3. **پیش‌پرواز برای همهٔ خطاها fail-closed است؛ هیچ defer وجود ندارد:** قرارداد/`schema.sql` نامعتبر، ستون/جدول غایب، تعریف ناسازگار، خواندن‌نشدن متادیتای schema، **DB غیرقابل‌دسترس** یا **config غیرقابل‌استفاده** → `SchemaContractException` با `error_kind="schema_check_failed"` و `stage="schema_check_failed"`. در `deploy` این خطا پیش از بستن سایت رخ می‌دهد (بند ۰ پایین) و state هیچ تغییری نمی‌کند؛ اگر DB پس از آن (در پنجرهٔ maintenance) از دست برود، پیش‌پرواز داخل پنجره fail می‌کند، state `failed/closed` با `active_sha=null` می‌ماند، `health.ok=false` و `schema_error` شامل `database_unavailable_for_schema_check` ثبت می‌شود و پیام outage صادقانه است (ادعای «سایت سالم است» نمی‌شود). در `activate`/`rollback` نسخهٔ فعال قبلی دست‌نخورده می‌ماند.
  0. **پیش‌پرواز آمادگی DB پیش از بستن سایت در `deploy`** (`ReleaseManager::preflightDatabaseReadiness` → `SchemaContract::probeDatabase`): `deploy` یک پنجرهٔ maintenance است و پیش از این نسخه، سایت را می‌بست و بعد preflight می‌کرد؛ اکنون **قبل از هر تغییر state یا بستن نسخهٔ در حال سرو** یک probe فقط‌خواندنی اجرا می‌شود که ثابت می‌کند config مشترک یک اتصال PDO قابل‌استفاده باز می‌کند و متادیتای ستون‌ها خوانده می‌شود (همان `information_schema`/`PRAGMA` که ارزیابی schema به آن نیاز دارد). اگر این probe شکست بخورد (DB unreachable، config خراب، metadata ناخوانا)، `deploy` همان‌جا با `schema_check_failed` متوقف می‌شود، **هیچ چیزی در state نوشته نمی‌شود** (`revision` ثابت)، نسخهٔ فعال همچنان سرو می‌کند و artifact نصب هم نمی‌شود. این probe عمداً فقط **زیرساخت** را می‌سنجد نه schema نسخهٔ فعال را: ممکن است deploy دقیقاً راه جایگزینی نسخه‌ای باشد که جدول‌هایش آسیب دیده‌اند؛ الزامات schema خود نسخهٔ هدف با preflight هدف سنجیده می‌شوند. تفاوت دستورها:
    - `deploy`: probe آمادگی DB (قبل از بستن) → close/maintenance → prepare/نصب → preflight هدف (داخل پنجره) → activating → verify → health → تأیید نهایی schema → atomic state. خطای آمادگی DB = بدون maintenance؛ خطای preflight هدف داخل پنجره = `failed/closed`, `active_sha=null`, سایت 503 (باز نمی‌شود).
    - `activate`/`rollback`: verify هدف → preflight هدف (پیش از هر نوشتن state) → activating → verify → health → تأیید نهایی schema → atomic state. خطای preflight = هیچ نوشتنی در state، نسخهٔ فعال قبلی دست‌نخورده؛ اگر سایت از قبل بسته باشد (مثلاً پس از یک deploy ناموفق یا `close`) همان بسته می‌ماند و `revision` تغییری نمی‌کند.
    - سایت از قبل بسته: `deploy`/`activate`/`rollback` هیچ‌کدام سایت را باز نمی‌کنند مگر با health موفق؛ شکست preflight فقط وضعیت را همان‌طور که هست نگه می‌دارد.
  0b. **از دست رفتن DB پس از preflight و پیش از health**: اگر DB در حین پنجرهٔ maintenance از دست برود، health شکست می‌خورد (`health_check_failed`، `failed/closed`, `active_sha=null`) یا اگر پیش از health رخ دهد preflight داخل پنجره `schema_check_failed` می‌دهد؛ در هر دو حالت نسخه هرگز active نمی‌شود، گزارش outage در state ثبت می‌شود (نه ادعای سلامت) و بازیابی صادقانه با رفع مشکل + `activate` نسخهٔ سالم است (`recover` فقط پاک‌سازی می‌کند و سایت را باز نمی‌کند؛ تست‌شده).
- **پیام‌ها و فیلدها:** رکورد `health` در state (و خروجی `deploy`/`activate`/`rollback` و `status`) این فیلدها را دارد: `schema_contract_status` (`present`/`absent`/`invalid`/`not_checked`)، `schema_contract_ok` (bool)، `schema_contract_sha256`، `schema_sql_status` (`ok`/`invalid`/`missing`/`not_checked`)، `schema_checked` (تعداد بررسی‌ها)، `schema_missing` (فهرست دقیق موارد غایب/ناسازگار مثل `products.inventory_version: column missing` یا `products.inventory_version: type INT does not match declared BIGINT UNSIGNED`) و `schema_error`. در شکست پیش‌پرواز، `mode="schema_preflight"` و `reason` شامل همان موارد است. `error_kind` خروجی CLI در این حالت `schema_check_failed` (کد خروج ۱) است.
- **دستور `schema-check` (فقط‌خواندنی، بدون تغییر state/serving/دیتابیس):** `php deploy/release.php schema-check --sha=<sha> --root=$ROOT --json` الزامات نسخهٔ نصب‌شده را (پس از `verifyRelease`) روی دیتابیس زنده می‌سنجد و `result: ok|failed`, `missing`, `checked`, `contract_status` را برمی‌گرداند. این همان تابعی است که پیش‌پرواز و health استفاده می‌کنند؛ برای اثبات آماده‌بودن دیتابیس **پیش از** اجرای migration و deploy نسخهٔ وابسته.
- **روش اجرای migration پیش از نسخهٔ وابسته (توصیهٔ رویه‌ای):** migration افزایشی (مثل `2026_12_12_0001_phase4b_inventory_version.sql`) را **قبل از** `deploy` نسخهٔ ۴B روی دیتابیس اجرا کنید (طبق تصمیم مالک/رویهٔ PR #66)، سپس `schema-check` بزنید تا `ok:true` شود و بعد `deploy`/`activate`. اگر تصادفاً migration نبود، ابزار خودش خودکار migration اجرا **نمی‌کند** و نسخهٔ ۴B را با `schema_check_failed` رد می‌کند و سایت را نمی‌گشاید. rollback به نسخهٔ قدیم با وجود ستون اضافه بی‌خطر است (containment نسخهٔ قدیم فقط ستون‌های خودش را می‌خواهد؛ تست‌شده) — ستون را فقط بعد از اثبات این‌که هیچ کد فعالی نمی‌خواندش حذف کنید.
- **بعد از rollout:** `smoke` و `/deploy-status.json` مثل قبل سلامت را نشان می‌دهند؛ `status` هم `active_schema_contract` (وضعیت قرارداد نسخهٔ فعال) و رکورد `health` با فیلدهای schema را برمی‌گرداند، و `releases` برای هر نسخهٔ نصب‌شده `schema_contract` را نشان می‌دهد.
- **آزمون‌ها (`deploy/tests/run.cjs`):**
  - `testSchemaContractMatrix` (ماتریس مصنوعی روی SQLite دورریختنی با release ساخته‌شده از همین شاخه + mutate مصنوعی ۴B): نسخهٔ قدیم بدون ستون (prepare/schema-check/deploy موفق)، نسخهٔ ۴B با ستون (موفق)، ۴B بدون ستون (رد پیش از cutover با `schema_check_failed` و حفظ نسخهٔ فعال)، ۴B بدون فایل قرارداد ولی با `schema.sql` شامل ستون (باز هم رد)، schema اشتباه (جدول غایب — با rename/restore)، ستون با تعریف ناسازگار (نوع/nullable/default)، DB غیرقابل‌دسترس (**fail-closed پیش از بستن سایت** با `schema_check_failed`؛ state/active/revision دست‌نخورده و سایت 200)، از دست رفتن DB داخل پنجرهٔ maintenance (`deploy_started` hold + خراب‌کردن config) → `schema_check_failed`، `failed/closed`، هرگز active، `health.ok=false` با `database_unavailable_for_schema_check`، `recover` بدون بازکردن سایت، سپس `activate` نسخهٔ سالم؛ خطا قبل از cutover (نسخهٔ فعال دست‌نخورده) و بعد از cutover (DDL drop در حین `activating` → health آن را می‌گیرد و ۴B هرگز `active` نمی‌شود)، rollback از ۴B به قدیم، رد قرارداد نامعتبر/ناسازگار در ساخت artifact، و ماتریس اعتماد metadata (manifest↔contract). این آزمون‌ها ثابت می‌کنند `verification` هیچ‌گاه migration اجرا نکرده است (ستون بعد از شکست همچنان غایب می‌ماند).
  - `testCombinedPrArtifact` (**artifact واقعی ترکیب PR #65 + PR #66**): درخت ترکیبی فقط از اشیای commit گیت با `git merge-tree --write-tree` + `git archive` در یک پوشهٔ موقت ساخته می‌شود (هیچ branch ساخته/تغییر/merge نمی‌شود). digest فایل‌های کلیدی pin شده‌اند: `database/schema.sql` از PR #66 (`efaf02e2…`) با `inventory_version BIGINT UNSIGNED NOT NULL DEFAULT 0` بلافاصله بعد از `stock`؛ `database/schema-contract.json` از PR #65 (`7dd012c0…`، `storefront-baseline`، ۱۵ قاعده، **بدون** قاعدهٔ `inventory_version`)؛ migration عملگر `2026_12_12_0001_phase4b_inventory_version.sql` (`8204d12a…`)؛ و `src/config.php` نسخهٔ PR #65 (حرف `GISOO_SHARED_CONFIG`). تعارض واحد `src/helpers.php` (پیشوند asset سنجاق‌شده به SHA از #65 + مسیر upload محصول از #66) با resolver قطعی حل می‌شود و وجود هیچ conflict marker در کل درخت بررسی می‌شود. سپس روی DB دورریختنی: ستون غایب → `schema-check` رد با `column missing` **با اینکه contract قاعده‌ای برای آن ندارد**؛ `activate` رد پیش از cutover با حفظ baseline؛ `deploy` → `schema_check_failed`/`failed`/503 و بدون migration؛ نوع غلط `INT`، UNSIGNED غلط (`BIGINT`)، nullable غلط، default غلط `5` → همه رد از روی تعریف `schema.sql`؛ تعریف دقیق PR #66 → `schema-check` ok و deploy موفق (health ok, asset سنجاق‌شده, `schema_contract_sha256` برابر digest)؛ rollback به نسخهٔ قدیم روی DB دارای ستون اضافه سالم؛ نسخهٔ بدون فایل قرارداد هم با default غلط رد و با تعریف درست موفق. اگر شیء commit مربوط به PR #66 در checkout نباشد (clone کم‌عمق) این گروه **SKIP صادقانه** می‌شود (هرگز pass حساب نمی‌شود)؛ در CI با `GISOO_REQUIRE_COMBINED_FIXTURE=1` این حالت **FAIL** است. در `deploy/tests/support/mysql-schema-test.php` بخش G همین artifact واقعی روی MySQL 8.0 و MariaDB 10.11 واقعی (هنگام CI) آزموده می‌شود.

### race میان بررسی schema و DDL (تحلیل صریح)

بررسی schema سه بار و در سه نقطه انجام می‌شود: (۱) پیش‌پرواز پیش از ورود به `activating`، (۲) داخل health probe روی اتصال خود برنامهٔ کاندید، (۳) تأیید نهایی بلافاصله پیش از نوشتن atomic state (نقطهٔ `after_health`). با این حال **حذف کامل race بدون قفل‌کردن DDL ممکن نیست**:

- بین خواندنِ فقط‌خواندنی `information_schema`/`PRAGMA` در نقطهٔ (۳) و نوشتن atomic `state.json` یک پنجرهٔ کوچک (میلی‌ثانیه‌ای) باقی می‌ماند. اگر در همان پنجره شخصی DDL مخرب اجرا کند (مثلاً ستون را DROP کند)، نسخه `active` می‌شود ولی اولین درخواست واقعی برنامه خطا می‌دهد. ابزار انتشار ROLLBACK/DDL قفل نمی‌کند و در این مأموریت قفل metadata (مثل `LOCK TABLES`/advisory lock) اضافه نشده است؛ مسیرهای بدون تأیید هشدار: هر DDL باید بیرون پنجرهٔ maintenance و سپس `schema-check` دوباره انجام شود.
- پنجرهٔ بزرگ‌تر (بین health و نوشتن state) با تست deterministic پوشش داده شده است: hold در `after_health` + DROP ستون → `schema_check_failed` (تست `testSchemaContractMatrix` بخش F برای حذف در `activating` و بخش «تأیید نهایی»).
- writerهای دستی/اسکریپت‌های بیرون از ابزار (phpMyAdmin، cronهای دیگر، migration همزمان) خارج از کنترل این ابزارند. سیاست عملیاتی: هیچ DDL تغییردهنده (DROP/ALTER/RENAME) هم‌زمان با `deploy`/`activate`/`rollback` اجرا نشود؛ migration افزایشی پیش از deploy و بعد `schema-check` تأیید شود؛ MySQL host تنها با حسابی که `SELECT` روی `information_schema.COLUMNS` و جداول `settings/categories/products` را دارد اجرا شود (کاربر محدود بدون دسترسی متادیتا → شکست صریح fail-closed، مثل بخش D در `mysql-schema-test.php`).

## بررسی قابلیت‌های هاست (بدون فرض)

`php deploy/release.php capabilities` این‌ها را واقعاً تست می‌کند و در صورت کمبود، `init`/`deploy`/`activate` را رد می‌کند:

- PHP ≥ 8.1، افزونهٔ `zip` (`ZipArchive`)، `flock`، `rename`، JSON
- امکان atomic rename در `state/` و `releases/` (نوشتن فایل موقت + `rename` + خواندن مجدد)
- قابلیت `flock` واقعی در همان پوشه‌ها (قفل موقت گرفته و آزاد می‌شود)
- قابلیت نوشتن در `shared/`, `staging/`, `backup/` پس از init
- **بررسی سلامت**: در حالت فرزند `proc_open` + اجرای موفق `health.php ping` (نسخه/SAPI گزارش می‌شود)، یا در حالت درون‌پردازه‌ای هیچ پردازهٔ فرزندی لازم نیست (shutdown-guarded probe در خود CLI؛ `capabilities.health_check.mode` را ببینید). `proc_open` deficiency دیگر مانع `init`/`deploy`/`activate` نیست.
- برای دانلود از GitHub و provenance: وجود `curl` یا `allow_url_fopen` (اگر artifact را با `--artifact=PATH` بدهید، دانلود لازم نیست ولی provenance همچنان به HTTP نیاز دارد)

هیچ‌کدام از این‌ها به SSH، کنترل PHP-FPM، symlink، systemd یا تنظیمات وب‌سرور نیاز ندارد. `init`/`deploy`/`activate` با همان کاربر وب (همان کاربری که cron/CLI استفاده می‌کند) اجرا می‌شوند و فقط به نوشتن در پوشهٔ دامنه نیاز دارند. **حداقل دسترسی:** یک کاربر لینوکسی که مالک دامنه است و می‌تواند `php` را از خط فرمان (یا cron) اجرا کند؛ نیازی به root یا دسترسی خارج از دامنه نیست.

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
# گام ۱ — بررسی قابلیت‌ها (هیچ تغییری نمی‌دهد؛ child_php را هم ببینید)
$PHP $TOOL capabilities --root=$ROOT --json

# گام ۲ — یک‌بار: سد را نصب و اثبات کن، سپس config/uploads را منتقل کن، web root قدیمی را پشتیبان بگیر
# (اجباری: تأیید صریح اینکه workerهای قدیمی drain شده‌اند)
# (سایت بلافاصله به حالت closed/503 می‌رود — هنوز نسخه‌ای فعال نیست)
$PHP $TOOL init --root=$ROOT --legacy-drained-confirmed \
  --drain-note="چطور drain را تأیید کردید" --json

# اگر init در میانه قطع شد: همان دستور را دوباره بزنید؛ از همان مرحله ادامه می‌دهد
# یا اول وضعیت را ببینید و در صورت تمایل recover (سایت را باز نمی‌کند):
$PHP $TOOL status --root=$ROOT --json
$PHP $TOOL recover --root=$ROOT --json

# گام ۳ — انتشار اولین نسخهٔ ثابت با SHA کامل ۴۰ رقمی
# artifact از GitHub دانلود می‌شود، مگر --artifact بدهید (provenance در هر دو حالت بررسی می‌شود):
$PHP $TOOL deploy --root=$ROOT --sha=<40-hex-commit-sha> --json
# یا با artifact محلی که خودتان ساخته/بازبینی کرده‌اید:
$PHP $TOOL deploy --root=$ROOT --sha=<40-hex> --artifact=/path/to/gisoo-ahvaz-<sha>.zip --json

# گام ۴ — بررسی وضعیت و smoke (CLI، نه از وب)
$PHP $TOOL status --root=$ROOT --json
$PHP $TOOL smoke --root=$ROOT --url=https://gisooahvaz.ir --json
curl -fsS https://gisooahvaz.ir/deploy-status.json
```

تا وقتی گام ۳ (شامل provenance و health) موفق نشود، سایت 503 است. این عمدی است: سایت **به‌طور خودکار** به نسخهٔ قبلی باز نمی‌شود.

### ۳) انتشار نسخهٔ بعدی (بدون تعطیلی طولانی)

```bash
# آماده‌سازی در حالی که نسخهٔ فعلی در حال سرو است (سایت فعال می‌ماند؛ provenance+verify انجام می‌شود):
$PHP $TOOL prepare --root=$ROOT --sha=<new-sha> --json
$PHP $TOOL verify  --root=$ROOT --sha=<new-sha> --json

# سوییچ: بستن کوتاه → health check → نوشتن atomic state (درخواست‌ها یا نسخهٔ قبلی را می‌بینند یا جدید):
$PHP $TOOL activate --root=$ROOT --sha=<new-sha> --json
$PHP $TOOL status --root=$ROOT --json
$PHP $TOOL smoke --root=$ROOT --url=https://gisooahvaz.ir --json
```

توجه: `activate` هم قبل از بازکردن، verify و health check را اجرا می‌کند؛ در زمان اجرای آن سایت بسته (503) است.

یا یک‌مرحله‌ای با پنجرهٔ کوتاه تعمیر (close → prepare → health → activate):

```bash
$PHP $TOOL deploy --root=$ROOT --sha=<new-sha> --json
```

`deploy` اول سایت را closed می‌کند، سپس دانلود/provenance/verify/نصب/health را زیر همان قفل انجام می‌دهد. هر خطا از لحظهٔ close به بعد، وضعیت را `failed` و سایت را بسته نگه می‌دارد.

### ۴) rollback بررسی‌شده

```bash
$PHP $TOOL releases --root=$ROOT --json          # فهرست نسخه‌ها با valid و خلاصهٔ provenance
$PHP $TOOL verify --root=$ROOT --sha=<old-sha>   # بررسی صحت نسخهٔ قدیمی (manifest + provenance + hash همهٔ فایل‌ها)
$PHP $TOOL rollback --root=$ROOT --sha=<old-sha> --json   # verify + health + سوییچ
$PHP $TOOL status --root=$ROOT --json
$PHP $TOOL smoke --root=$ROOT --url=https://gisooahvaz.ir --json
```

- rollback همان مسیر `activate` است با ثبت `last_rollback`؛ **قبل از هر تغییری** نسخهٔ هدف verify می‌شود و پیش از بازکردن، health check اجرا می‌شود. اگر نسخهٔ قبلی ناقص/دست‌خورده باشد یا health شکست بخورد، rollback رد می‌شود و سایت بسته می‌ماند.
- `releases/<sha>` تغییرناپذیر است؛ `verify`/`status` هرگونه تغییر فایل (hash/size/فایل اضافه/کم/سیملینک) را تشخیص می‌دهد.
- اگر نسخهٔ هدف سالم باشد، سوییچ اتمیک است و درخواست‌های در حال اجرا روی نسخهٔ قبلی تمام می‌شوند.

### ۵) توقف دستی سایت

```bash
$PHP $TOOL close --root=$ROOT --json
```

سایت 503 می‌شود؛ `active_sha` از سرو خارج می‌شود (`last_active_sha` برای rollback می‌ماند).

### ۶) بازیابی پس از قطع عملیات (crash/kill)

اگر deploy، activate یا init در میانهٔ کار قطع شود (برق، kill، timeout کرون):

```bash
$PHP $TOOL status --root=$ROOT --json
# status «deploying»/«activating»/«initializing» را وقتی قفل آزاد است به‌صورت «interrupted» نشان می‌دهد.
$PHP $TOOL recover --root=$ROOT --json   # وضعیت را failed ثبت می‌کند و staging را پاک می‌کند؛ هرگز چیزی را فعال نمی‌کند
$PHP $TOOL releases --root=$ROOT --json
$PHP $TOOL rollback --root=$ROOT --sha=<last-good-sha> --json   # اگر می‌خواهید سرویس برگردد
# یا دوباره deploy کنید:
$PHP $TOOL deploy --root=$ROOT --sha=<sha> --json
```

- `recover` هیچ‌وقت خودکار باز نمی‌کند؛ فقط وضعیت را صادقانه `failed` می‌کند و leftovers را پاک می‌کند. اگر قطع در `init` رخ داده باشد، gate سر جایش می‌ماند و `init --legacy-drained-confirmed --drain-note=...` از همان مرحله ادامه می‌دهد.
- قفل `flock` با مرگ پردازه توسط کرنل آزاد می‌شود؛ قفل کهنهٔ دستی وجود ندارد.
- `deploy` بعدی روی وضعیت `failed`/`interrupted` کار می‌کند (قفل مانع نمی‌شود) و اگر نسخهٔ قبلی سالم باشد، `previous_sha` برای rollback حفظ می‌شود.

### ۷) بازگشت به چیدمان قدیمی (restore-legacy)

اگر بخواهید پیش از بازکردن فروش کاملاً به چیدمان قدیمی (`public_html/` + `app/`) برگردید:

```bash
$PHP $TOOL close --root=$ROOT --json
$PHP $TOOL restore-legacy --root=$ROOT --json
```

`restore-legacy` فقط وقتی مجاز است که نسخه‌ای فعال نباشد و init کامل شده باشد. پیش از هر جابه‌جایی، پشتیبان ثبت‌شده در state و وجود فایل‌های خواندنی `index.php` و `.htaccess` آن بررسی می‌شوند؛ نبود یا نامعتبر بودن آنها موجب توقف بدون تغییر در سایت می‌شود. بازیابی init ناقص خودکار نیست و نیاز به بررسی دستی دارد. سپس `config.local.php` و uploads به چیدمان قدیمی بازگردانده و پشتیبان ثبت‌شده `public_html` بازیابی می‌شود. `.well-known` در جای خود می‌ماند. تست round-trip در `deploy/tests/run.cjs` است.

**محدودیت مهم:** این بررسی وجود فایل‌های اصلی، سلامت کامل نسخهٔ پشتیبان یا بازیابی واقعی هاست را اثبات نمی‌کند. همچنین مراحل بعدی بازیابی در برابر قطع پردازه و خطای کپی کاملاً fail-closed نیستند. تا رفع و آزمودن این موارد و بررسی بکاپ مستقل، از این دستور برای انتقال واقعی استفاده نکنید.

## `deploy-status.json` — معنای صادقانهٔ وضعیت

| status | معنی | پاسخ `/` |
|---|---|---|
| `uninitialized` | state وجود ندارد (طرح اجرا نشده) | 503 (اگر gate نصب باشد) |
| `closed` | عمداً بسته (init/close) | 503 |
| `initializing` | init در جریان است و قفل گرفته شده | 503 |
| `deploying` | deploy در جریان است و قفل گرفته شده | 503 |
| `activating` | فعال‌سازی (verify/health) در جریان است و قفل گرفته شده | 503 |
| `interrupted` | نوشتهٔ state `initializing/deploying/activating` است ولی قفل آزاد است (قطع عملیات) | 503 |
| `failed` | آخرین عملیات شکست خورد | 503 |
| `active` | نسخهٔ `active_sha` فعال است، فایل‌هایش موجودند و health برای همان SHA ok است | 200 از همان SHA |
| `invalid` | فایل state ناقص/ناشناخته | 503 |

`serving` فقط وقتی `true` است که `status=active`, `active_sha` مقدار داشته باشد, فایل‌های نسخه و `shared/config.local.php` موجود باشند و `health.ok=true` برای همان SHA ثبت شده باشد. `health_ok` فقط همان شرط سلامت است (boolean).

`stage` مرحلهٔ دقیق آخرین عملیات است (مثلاً `downloading`, `verifying_provenance`, `provenance_verified`, `extracting`, `verifying`, `installing`, `activating`, `health_check`, `health_check_failed`, `provenance_failed`, `verification_failed`, `recovered_from_interruption`, `init_barrier`, `init_barrier_verify`, `init_config`, `init_uploads`, `init_legacy_webroot`, `init_verify`, `initialized`).

نکته: اگر بعد از توقف پردازه قفل آزاد شود ولی state هنوز `activating`/`initializing`/`deploying` باشد، gate خودش `interrupted` را محاسبه و اعلام می‌کند (بدون نوشتن state). `status`/`smoke` CLI هم همین را می‌بینند.

## محافظت در برابر deploy هم‌زمان

- هر عملیات تغییردهنده (`init`, `prepare`, `deploy`, `activate`, `rollback`, `close`, `recover`, `restore-legacy`) اول `state/deploy.lock` را با `flock(LOCK_EX | LOCK_NB)` می‌گیرد.
- عملیات دوم بلافاصله با پیام `lock_busy` و کد خروج ۳ رد می‌شود و **هیچ تغییری** در state یا فایل‌ها نمی‌دهد.
- `init` پیش از گرفتن قفل هم تأیید drain و وضعیت state را بررسی می‌کند تا رد شدن آن حتی فایل قفل نسازد.
- `status`/`releases`/`verify`/`smoke` قفل نمی‌گیرند و فقط می‌خوانند؛ `status` نشان می‌دهد `lock_held` true/false است.
- قفل با بستن پردازه/مرگ آن خودکار آزاد می‌شود (flock کرنل)؛ فایل قفل فقط محل قفل است و وجودش به‌تنهایی «قفل‌بودن» نیست.

## artifact و بررسی صحت

`prepare`/`deploy` با SHA کامل (یا ref که با GitHub API به SHA حل می‌شود):

1. artifact از `https://github.com/<repo>/archive/<sha>.zip` دانلود می‌شود (یا `--artifact=PATH`).
2. **provenance** با منبع مستقل (GitHub Git Data API) بررسی می‌شود: commit → tree، بازسازی و هش همهٔ tree objectها، مقایسهٔ git blob SHA-1 هر فایل آرشیو با commit tree، و برابری دقیق مجموعهٔ فایل‌ها. هر خطا/عدم تطابق → `provenance_failed`.
3. zip با `ZipArchive::CHECKCONS` باز و **همهٔ** ورودی‌ها بررسی می‌شوند:
   - ریشهٔ همهٔ ورودی‌ها دقیقاً `gisoo-ahvaz-<sha>/` است؛ هر ریشهٔ دیگر یا عدم تطابق SHA رد می‌شود.
   - نام امن (بدون `..`، مسیر مطلق، بک‌اسلش، کاراکتر NUL، ورودی تکراری)، بدون رمزنگاری، بدون symlink (از external attributes).
   - سقف تعداد ورودی (۲۰٬۰۰۰) و حجم بازشده (۲۵۶ MiB).
4. فقط `public/`, `src/`, `config/`, `database/`, `docs/` استخراج می‌شوند. `deploy/`، `.github/`، مستندات ریشه و... وارد انتشار نمی‌شوند. `public/uploads/` وارد انتشار نمی‌شود.
5. ممنوعیت‌ها: `config.local.php`، `.env*` (به‌جز `.env.example`)، `.git/.svn/.hg`، `*.log`، `storage/`، `logs/`، هر فایل واقعی در `public/uploads/`؛ هر کدام باعث رد artifact می‌شود.
6. فایل‌های لازم (`public/index.php`, `public/.htaccess`, `src/bootstrap.php`, `src/config.php`, `config/config.example.php`, `database/schema.sql`) باید موجود باشند.
7. هر فایل `.php` باید با `token_get_all(..., TOKEN_PARSE)` بدون خطای نگارشی باشد.
8. برای همهٔ فایل‌ها SHA-256 و اندازه گرفته و در `release.json` با `tree_hash` نوشته می‌شود.
9. پیش از نصب و پیش از فعال‌سازی و در `verify`/`status`، درخت روی دیسک دوباره با `release.json` مقایسه می‌شود (فایل کم/اضافه/تغییریافته/سیملینک → رد).

`releases/<sha>` دیگر بازنویسی نمی‌شود: اگر همان SHA با محتوای متفاوت موجود باشد، نصب رد می‌شود.

## رفتار در خطا و قطع عملیات

- از لحظه‌ای که `deploy` سایت را close می‌کند، هر استثنا/خطا وضعیت را `failed` با `stage` مربوطه ثبت می‌کند و `active_sha` را null نگه می‌دارد → سایت 503 می‌ماند و **خودکار باز نمی‌شود**.
- `close` قبل از دانلود نوشته می‌شود؛ پس حتی اگر پردازه در همان ابتدا kill شود، state روی `closed`/`deploying` است و gate 503 می‌دهد.
- اگر پردازه در `activating` (از جمله در حین health check یا بلافاصله بعد از آن) kill شود، state روی `activating` می‌ماند ولی قفل آزاد می‌شود → gate `interrupted` اعلام می‌کند و 503 می‌دهد.
- در `init`، هر قطعی پیش از نصب gate هیچ فایل قدیمی را تغییر نداده؛ قطعی بعد از نصب gate سایت را 503 نگه می‌دارد و با اجرای دوبارهٔ `init` (با تأیید drain) ادامه می‌یابد.
- خطاهای پیش از close (مثلاً SHA نامعتبر، قفل مشغول، «همین SHA فعال است») هیچ تغییری در سایت/state نمی‌دهند.
- rollback/activate ناموفق (نسخهٔ ناقص یا health ناموفق) وضعیت فعال را دست نمی‌زند اگر خطا پیش از ورود به `activating` باشد؛ پس از ورود، سایت بسته می‌ماند.

## تست‌ها

**CI:** گردش‌کار `.github/workflows/deploy-tests.yml` («Release deploy tests») در pull requestهای مربوط به `deploy/**`، `database/schema.sql`، `database/schema-contract.json` و `src/config.php`/`src/db.php` اجرا می‌شود: کار `wasm-suite` کل `deploy/tests/run.cjs` را با Apache httpd 2.4 سیستمی (نصب‌شده در runner) اجرا می‌کند (۴۴۳ بررسی پایه به‌علاوهٔ بررسی‌های apache در CI)؛ کار `native-mysql` (ماتریس `mysql:8.0` و `mariadb:10.11` به‌صورت سرویس دورریختنی) اسکریپت `deploy/tests/support/mysql-schema-test.php` را با **PHP بومی و `pdo_mysql`** اجرا می‌کند و مسیر MySQL/MariaDB قرارداد schema (خواندن `information_schema.COLUMNS`، فراخوانی `evaluateRelease` روی DB واقعی، `release.php schema-check` و `probe/health.php release` با CLI بومی) را می‌آزماید. هر دو کار شیء commit مربوط به PR #66 را فقط‌خواندنی (`git fetch` بدون ساخت branch/ref) و با `fetch-depth: 0` می‌گیرند و `GISOO_REQUIRE_COMBINED_FIXTURE=1` را ست می‌کنند تا آزمون artifact واقعی ترکیبی هیچ‌گاه بی‌صدا SKIP نشود. این CI فقط بررسی‌های خودکار است؛ نه deploy می‌کند و نه جای تأیید روی هاست را می‌گیرد.

`deploy/tests/run.cjs` یک مجموعهٔ خودکار است (**۴۴۳ بررسی** پایه بدون Apache واقعی؛ با Apache واقعی بررسی‌های `apache:` تست `support/apache-test.cjs` هم اضافه می‌شوند) — شامل ۵۳ بررسی `testSchemaContractMatrix`/`testCombinedPrArtifact` برای قرارداد schema وابسته به نسخه روی دامنه‌های موقت واقعی. برای اجرای واقعی PHP از `@php-wasm/node` استفاده می‌شود (بدون نیاز به PHP سیستمی؛ اجراکنندهٔ تست `support/php-exec.cjs` دستورهای PHP با نام نسخه‌دار مثل `/usr/bin/php8.5` را که از PATH هاست می‌آیند به `php` نگاشت می‌کند تا روی runnerهایی با PHP بومی نصب‌شده هم فرزند PHP شبیه‌سازی‌شده درست کار کند) و برای provenance یک سرور محلی سازگار با Git Data API (`support/provenance-server.cjs` + `support/git-tree.cjs` با محاسبهٔ واقعی git blob/tree SHA) به‌کار می‌رود. برای health check، دیتابیس با یک fixture SQLite از روی `database/schema.sql` ساخته می‌شود (`support/mkdb.php`) چون MySQL در این محیط نیست.

برای **اثبات سد با HTTP واقعی** در همهٔ `init`های تست، یک وب‌سرور جایگزین (`support/web-server.cjs`، Node HTTP با اجرای PHP از طریق `@php-wasm/node`) در طول تست‌ها بالا می‌ماند، `public_html/.htaccess` و `.htaccess`های فرزند سایت را در هر درخواست می‌خواند و همان تصمیم‌های Apache را برای قواعد تزریق‌شده می‌گیرد (gate/barrier/legacy، `no-rewrite`، `ignore-htaccess`). `init` در تست‌ها با `--web-url=http://127.0.0.1:<port>` به همین سرور اشاره می‌کند. **این یک شبیه‌سازی وفادار از Apache است، نه خود Apache.**

`deploy/tests/support/apache-test.cjs` همان قواعد را روی **Apache httpd 2.4 واقعی** می‌آزماید و فقط وقتی اجرا می‌شود که `GISOO_TEST_APACHE_BIN=/path/to/httpd` تنظیم شود (در این محیط ساخته و اجرا شد: ۳۸/۳۸ PASS). پوشهٔ ماژول‌ها خودکار پیدا می‌شود (`<ServerRoot>/modules`، Debian/Ubuntu `/usr/lib/apache2/modules`، RHEL `/usr/lib64/httpd/modules` و ...؛ قابل بازنویسی با `GISOO_TEST_APACHE_MODULES`)؛ اگر باینری MPM اشتراکی داشته باشد (بستهٔ Debian/Ubuntu) ماژول MPM مناسب (`mpm_event`/`mpm_prefork`) و `mod_cgi`/`mod_cgid` متناسب بارگذاری می‌شود و ماژول‌های کامپایل‌شده (`httpd -l`) دوباره load نمی‌شوند. خط `apache modules: ...` در خروجی، مسیر ماژول‌ها و وضعیت rewrite/mpm/cgi را نشان می‌دهد. Apache در این تست PHP را از طریق یک CGI wrapper با `@php-wasm/node` اجرا می‌کند (`support/php-cgi.cjs`، با `Action`/`AddType` روی mod_actions)؛ به PHP سیستمی نیاز ندارد.

پوشش تست‌ها:

- **init**: رد شدن بدون تأیید drain (بدون هیچ تغییری)، نصب سد پیش از هر مهاجرت، اثبات gate با probe (`/` → 503 و `/deploy-status.json` → JSON صادق)، شکست probe سد → **هیچ فایل قدیمی جابه‌جا نمی‌شود**، ادامهٔ init پس از شکست، حفظ config/uploads، پشتیبان web root، حفظ `.well-known`، حذف نسخهٔ قدیمی config فقط پس از verify نهایی، رد init دوم.
- **قطع init در هر مرحله**: crash بلافاصله بعد از سد (`crash_during_init`)، شکست بعد از config (`init_after_config`)، شکست بعد از uploads (`init_after_uploads`)، crash دیرهنگام (`crash_during_init_late`) — در همه: سایت 503، هیچ فایل قدیمی گم نمی‌شود، `status`/gate وضعیت `interrupted`/`initializing` را صادقانه نشان می‌دهند، `init` ادامه می‌دهد و کامل می‌شود؛ `recover` هم سایت را باز نمی‌کند و init همچنان قابل ادامه است.
- **موفق**: deploy با SHA، provenance تأییدشده (commit_sha/tree_sha/archive_sha256 در manifest)، health check موفق (app+DB+SHA)، سرو 200، asset سنجاق‌شده به SHA، مسیر پویا، 404/405، عدم افشای راز، عدم دسترسی عمومی به probe.
- **provenance**: artifact جعلی (نام/SHA درست، محتوای دست‌خورده) → `provenance_failed`، commit ناشناخته، خطای منبع provenance (404/500/JSON نامعتبر/tree truncated/tree ناسازگار)، شکست بعد از provenance در deploy، ریشهٔ اشتباه آرشیو.
- **health gate**: DB غیرقابل‌دسترس در زمان deploy → در `deploy` **پیش از بستن سایت** `schema_check_failed` و state/سرویس دست‌نخورده (نسخهٔ فعال همان‌طور سرو می‌کند)؛ شکست health به دلیل خطای غیر-DB برنامهٔ کاندید (مثلاً fatal) → `health_check_failed`، وضعیت `failed`، سایت 503، رکورد `health.ok=false`؛ gate با `state=active` ولی `health.ok=false` یا `health.sha` متفاوت → 503؛ شکست `before_health`/`after_health`، crash بعد از health (`crash_after_health`) → `interrupted`/503؛ مسیر `activate` بدون دانلود؛ مسیر موفق پس از رفع مشکل؛ عدم دسترسی عمومی probe. **حالت بدون `proc_open`** (گروه `testHealthWithoutProcOpen` با `disable_functions` واقعی PHP؛ شامل fallback به حالت درون‌پردازه‌ای وقتی `proc_open` هست ولی PHP CLI قابل اجرا نیست — `child_note`): `capabilities` با `proc_open` غیرفعال → `result=ok` و `health_check.mode=in_process` (نه خطا)؛ `deploy` کامل با probe درون‌پردازه‌ای موفق و رکورد `health.mode=in_process` با app+DB+SHA سالم؛ DB خراب → پیش از بستن `schema_check_failed` با حفظ نسخهٔ فعال (سایت 200)؛ برنامهٔ کاندید که بعد از رندر کامل صفحه `exit(0)` می‌زند → shutdown guard آن را fail-closed می‌کند (`health.ok=false`، هرگز active، سایت 503 — در هر دو حالت درون‌پردازه‌ای و فرزند)؛ برنامهٔ دارای fatal → همان fail-closed؛ `activate` بدون `proc_open` روی DB خراب هم fail-closed پیش از هر تغییر state (نسخهٔ فعال حفظ) و با DB سالم موفق است.
- **خطا/قطع در deploy**: artifact با ریشهٔ اشتباه، artifact حاوی `config.local.php`/upload/`.env`/ورودی traversal/zip خراب، فعال‌سازی نسخهٔ دست‌خورده، symlink در انتشار، و ماتریس failpoint هر مرحلهٔ deploy (`after_download`, `after_provenance`, `during_extract`, `after_verify`, `after_install`, `before_activate`, `during_activate`) که در همه سایت بسته می‌ماند.
- **قطع در activating**: exit ناگهانی، تشخیص `interrupted`، `recover` (بدون بازکردن خودکار)، سپس rollback با health.
- **deploy هم‌زمان**: قفل باعث `lock_busy` (کد ۳) برای دومی می‌شود و اولی سالم تمام می‌شود؛ در حین deploy درخواست‌ها 503 و status صادقانه‌اند.
- **درخواست هم‌زمان**: درخواست در حال اجرا روی نسخهٔ قدیمی کامل می‌شود و assetهای همان SHA را سرو می‌کند، در حالی که فعال‌سازی نسخهٔ جدید رخ می‌دهد.
- **rollback/بازیابی**: rollback بررسی‌شده، رد rollback به نسخهٔ ناقص، operator close، restore-legacy round-trip و re-init.
- **مسیرهای پویا و استاتیک**: `/`, `/category/perfume`, `/malek/login`, `/does-not-exist`, `/health` (404), `/assets/<sha>/...`, `/uploads/...`, `/deploy-status.json`.
- **smoke**: بررسی HTTP روی سرور محلی (active + سنجاق asset + `local_serving`) و حالت closed.
- **اثبات سد از طریق وب‌سرور واقعی (شبیه‌سازی Apache)**: وب‌سرور در دسترس نیست → init پیش از هر تغییری رد می‌شود؛ `AllowOverride None` (`.htaccess` نادیده گرفته شود) → اثبات شکست می‌خورد، هیچ فایل قدیمی جابه‌جا نمی‌شود، فایل‌های probe پاک می‌شوند، پیام خطا صریح است، و بعد از اصلاح سرور init ادامه می‌دهد؛ `mod_rewrite` نبودن → 403 به‌جای 503 و شکست اثبات (`home_returns_maintenance`)، سپس ادامه؛ `.htaccess` فرزند با `RewriteEngine Off` یا `RewriteOptions IgnoreInherit` → رد پیش از هر نوشتن؛ `.htaccess` قدیمی uploads که فقط PHP را منع می‌کند قبول می‌شود.
- **قطع بین نوشتن‌های نصب gate**: `crash_after_barrier_htaccess` (فقط barrier .htaccess + index.php قدیمی) و `crash_between_gate_writes` (barrier .htaccess + gate index.php) — در هر دو، وب‌سرور همهٔ URLها را 503 می‌دهد و هیچ محتوای قدیمی سرو نمی‌شود؛ init ادامه می‌دهد و کامل می‌شود.
- **اتصال endpoint و پیش‌بررسی `.htaccess` (گروه `testEndpointBindingAndPreflight`، ۷ گروه)**:
  1. **endpoint اشتباه**: `--web-url` به وب‌سروری اشاره می‌کند که توکن nonce نوشته‌شده در `public_html` همین نود را برنمی‌گرداند (یا پاسخ عمومی ۲۰۰ HTML می‌دهد) → `init` **پیش از هر نوشتن** رد می‌شود (هیچ `state/`/`releases/`/`shared/` ساخته نمی‌شود)، سپس با endpoint درست همان `init` موفق است؛
  2. **چند نود روی یک هاست**: نود A و B هر یک `public_html`/`state.json`/`instance_id` جدا دارند؛ `init` نود A با `--web-url` نود B رد می‌شود؛ `init` نود B وقتی endpoint در واقع gate نود A است (۵۰۳ با `instance_id` نود A) رد می‌شود؛ سپس init هر دو با endpoint خودشان موفق و `instance_id`ها متفاوت‌اند؛
  3. **وب‌سرور عمومی که برای هر مسیر ۲۰۰ HTML می‌دهد** (صفحهٔ پیش‌فرض/پارک‌شده) → رد می‌شود چون بدنهٔ پاسخ باید **دقیقاً** توکن nonce باشد؛
  4. **`.htaccess` قدیمی بدون `RewriteRule` یا بدون `.htaccess` ریشه** → پیش‌بررسی `htaccess_rewrite_applied_root` شکست می‌خورد و `init` پیش از اولین نوشتن با پیام صریح رد می‌شود (مانع اجرا، بدون ادعای تضمین)؛
  5. **قطع بعد از نصب gate و پیش از اولین اثبات (`crash_after_gate_install`)**: state `initializing`، `/` و `/assets/legacy.css` از طریق وب‌سرور ۵۰۳ با هدر `X-Gisoo-Instance` همین نود (سایت بسته)، سپس `init` ادامه‌دار با همان `instance_id` موفق؛
  6. **قطع در خود پیش‌بررسی (`crash_during_preflight`)**: هیچ پوشهٔ `state/`/`releases/`/`shared/`/`backup/` ساخته نشده، فایل‌های قدیمی دست‌نخورده، فقط یک `__gisoo-pre-*` بی‌اثر زیر `.well-known` که اجرای بعدی پاکش می‌کند؛ web root نهایی دقیقاً `[.htaccess, .well-known, index.php]`؛
  7. **دستکاری `instance_id` در `state.json` هنگام اثبات (`init_barrier_verify`)**: پاسخ gate هدر نود دیگر را دارد → `Barrier verification through the web server failed` با `instance_bound=false`، هیچ فایل قدیمی جابه‌جا نمی‌شود و سایت ۵۰۳ می‌ماند.
- **پاسخ‌های proof به‌صورت مثبت گره‌خورده**: در `proveThroughWebServer()` هر پاسخ gate باید هدر `X-Gisoo-Instance` دقیقاً برابر `state.instance_id` داشته باشد؛ استاتیک موجود باید به gate همین نود rewrite شود (۵۰۳ + صفحهٔ نگهداری + هدر instance، نه فقط «توکن نیست»)؛ PHP مستقیم باید ۴۰۳ دقیق بگیرد؛ و `smoke` هم هدر `X-Gisoo-Instance` را با state مقایسه می‌کند.
- **Apache واقعی (`support/apache-test.cjs`، با `GISOO_TEST_APACHE_BIN`)**: قواعد gate (مسیر پویا → gate، استاتیک موجود مستقیم سرو نمی‌شود، PHP مستقیم 403، `/.htaccess` 403، `.well-known` مستقیم 200، پوشهٔ فرزند با .htaccess rewrite خودش نمی‌تواند gate را دور بزند)، قواعد barrier (همه 503 در سطح وب‌سرور بدون اجرای PHP، ACME 200)، ریسک‌های `.htaccess` فرزند (`RewriteEngine Off` + `Require all granted` → PHP اجرا می‌شود؛ `IgnoreInherit` → استاتیک مستقیم — دلیل رد شدن در scan)، نبودن mod_rewrite (403 fail closed برای gate و barrier)، و `AllowOverride None` (استاتیک مستقیم و PHP اجرا می‌شود — همان چیزی که اثبات HTTP تشخیص می‌دهد)؛ **سناریوی ۱b/۱c: فیکسچرهای پیش‌بررسی** — توکن nonce زیر `.well-known` مستقیم ۲۰۰، `RewriteRule` پوشهٔ فرزند پروب موجود را به هدف ناموجود می‌برد (۴۰۴، نه خام)، rewrite ریشهٔ قدیمی مسیر ناموجود را به front controller می‌رساند، و زیر gate مسیر تصادفی ریشه ۵۰۳ با هدر `X-Gisoo-Instance` می‌دهد (۳۸ بررسی، همه PASS روی 2.4.72).

اجرا:

```bash
cd deploy/tests
npm install          # فقط ابزار توسعه: @php-wasm/node برای اجرای PHP بدون نصب سیستمی
node run.cjs         # یا: npm test

# اختیاری: همین قواعد روی Apache واقعی (اگر httpd 2.4 در دسترس است)
GISOO_TEST_APACHE_BIN=/usr/sbin/httpd node run.cjs
# یا فقط تست Apache:
GISOO_TEST_APACHE_BIN=/usr/sbin/httpd node support/apache-test.cjs
```

نتیجهٔ اجرای اخیر روی همین شاخه: `TOTAL: 443 checks | PASS: 443 | FAIL: 0 | SKIP: 0` (حدود ۶.۵ دقیقه) در محیط WASM/SQLite بدون Apache واقعی (SKIP: تست Apache). بررسی‌های apache فقط در CI با Apache سیستمی اجرا می‌شوند (اجرای قبلی با Apache 2.4.72: `APACHE TESTS: 38 passed, 0 failed`).

اجرای دستی همان آزمون MySQL با PHP بومی (بدون Docker/MySQL در محیط توسعه): `php deploy/tests/support/mysql-schema-test.php` با متغیرهای `GISOO_CI_MYSQL_HOST/PORT/DB/USER/PASSWORD` (پیش‌فرض‌های 127.0.0.1:3306/gisoo_deploy_schema_ci/root)؛ در پایان یک خط `MYSQL SCHEMA TESTS: N passed, M failed, K skipped` چاپ می‌کند و با هر شکست کد خروج ۱ برمی‌گرداند. این اسکریپت در همین محیط توسعه (که MySQL/PDO بومی ندارد) اجرا نشده؛ اولین اجرای آن از طریق همین گردش‌کار CI روی PR است (شامل بخش G برای artifact واقعی ترکیبی PR #65+#66).

> **محدودیت‌های صریح تست‌های خودکار:**
> - PHP از طریق `@php-wasm/node` (PHP 8.3 CLI در WebAssembly) اجرا می‌شود؛ نسخه/SAPI وب‌سرور واقعی و رفتار Apache/LiteSpeed/DirectAdmin بررسی نشده است.
> - بیشتر درخواست‌های تست هنوز با صدا زدن مستقیم `public_html/index.php` (شبیه‌سازی superglobalها در `support/cgi-bin.php`) انجام می‌شوند. اثبات سد در `init` از طریق یک وب‌سرور HTTP واقعی اما **شبیه‌سازی‌شده** (`support/web-server.cjs` با مدل Apache) است؛ قواعد `.htaccess` روی **Apache 2.4.72 واقعی** هم آزموده شد (`support/apache-test.cjs`: ۳۸/۳۸ PASS روی 2.4.72، شامل rewrite خاموش، `.htaccess` نادیده گرفته‌شده، قواعد پوشهٔ فرزند، و فیکسچرهای پیش‌بررسی) ولی روی **LiteSpeed/DirectAdmin خود هاست** اجرا نشده؛ آنجا باید بعد از `init` (که خودش اثبات HTTP دارد) با `smoke` و چند درخواست دستی تأیید شود.
> - **تضمین «اولین تغییر» مشروط به اعمال `.htaccess` توسط وب‌سرور هاست است.** پیش‌بررسی `init` اعمال‌شدن واقعی `.htaccess` را برای همین web root با HTTP مثبت اثبات می‌کند (توکن nonce، rewrite پوشهٔ فرزند، rewrite ریشه) و اگر `.htaccess` ریشه وجود نداشته باشد یا `RewriteRule` فعال نداشته باشد، `init` **پیش از اولین نوشتن** با مانع اجرا رد می‌شود. اما اگر پیکربندی هاست `.htaccess` **ریشه** را نادیده بگیرد در حالی که زیرپوشه‌ها را اعمال کند (ترکیب ناسازگار `AllowOverride`)، اثباتی پیش از اولین نوشتن ممکن نیست؛ در آن حالت **هیچ تضمین fail-closed ادعا نمی‌شود** و تنها راه حذف ریسک، کنترل/تأیید تنظیمات وب‌سرور (وجود `AllowOverride`/`mod_rewrite` فعال و `.htaccess` ریشه با rewrite) است. رفتار نادیده‌گرفتن `.htaccess` روی Apache 2.4.72 واقعی تست شده (`AllowOverride None` → استاتیک مستقیم و PHP اجرا می‌شود و اثبات `init` آن را می‌گیرد) ولی روی LiteSpeed/DirectAdmin خود هاست اجرا نشده.
> - **پاسخ‌های proof فقط به نود خودشان گره خورده‌اند اگر gate واقعاً نصب باشد**: پیش از نصب gate، اتصال endpoint با توکن nonce در همین `public_html` اثبات می‌شود (نه هدر instance)؛ از لحظهٔ نصب gate، هر پاسخ gate باید هدر `X-Gisoo-Instance` برابر `state.instance_id` داشته باشد. اگر `state.json` نود دیگر یا gate دست‌کاری‌شده جواب دهد، `instance_bound=false` می‌شود و اثبات شکست می‌خورد (تست‌شده).
> - provenance با یک سرور محلی سازگار با Git Data API آزمایش شده است، نه با `api.github.com` واقعی؛ مسیر کد PHP یکی است ولی اتصال واقعی شبکه/rate limit هاست باید یک بار با `prepare` روی هاست بررسی شود.
> - دیتابیس تست محلی SQLite است (fixture از schema)؛ رفتار MySQL/MariaDB (PDO، جدول‌ها، حذف `UNIX_TIMESTAMP` در sqlite) باید روی هاست با دیتابیس واقعی تأیید شود. health probe در MySQL باید همان `ok:true` را بدهد. **بررسی قرارداد schema در MySQL/MariaDB** از `information_schema.COLUMNS` استفاده می‌کند (`TABLE_SCHEMA = DATABASE()`، `COLUMN_TYPE`، `IS_NULLABLE`، `COLUMN_DEFAULT`)؛ منطق مسیر sqlite و mysql در `SchemaContract::fetchColumns()` جداست و مسیر mysql در محیط توسعهٔ محلی (SQLite/WASM) اجرا نشده است — این مسیر با `deploy/tests/support/mysql-schema-test.php` روی سرویس‌های واقعی `mysql:8.0` و `mariadb:10.11` در CI (`.github/workflows/deploy-tests.yml`) آزموده می‌شود و باید یک بار روی خود هاست هم با `schema-check` تأیید شود (نسخه/پیکربندی هاست ممکن است متفاوت باشد). نوع‌ها به‌صورت canonical مقایسه می‌شوند (عرض نمایش اعداد مثل `bigint(20)` نادیده گرفته می‌شود؛ `BOOLEAN`≈`TINYINT`؛ `TINYINT(1)`≈`TINYINT`).
> - `proc_open`/پردازهٔ فرزند در wasm با یک spawn handler شبیه‌سازی می‌شود؛ حالت درون‌پردازه‌ای (نبودن `proc_open`) در تست‌ها با `disable_functions` واقعی PHP اجرا می‌شود (`GISOO_TEST_DISABLE_PROC_OPEN=1`). روی هاست واقعی `capabilities` باید `child_php.ok=true` (حالت فرزند) یا `health_check.mode="in_process"` (حالت درون‌پردازه‌ای) را صادقانه نشان دهد.
> - `deploy/tests/` و `node_modules` هرگز وارد artifact/انتشار نمی‌شوند (هم در artifact فقط پوشه‌های مشخص استخراج می‌شوند و هم `deploy/` در انتشار نیست). این ابزار توسعه است و روی هاست لازم نیست.

## محدودیت انتقال نخست (باید صریح خوانده شود)

1. **کد جدید نمی‌تواند ثابت کند که workerهای قدیمی تمام شده‌اند.** بین لحظه‌ای که `init` فایل `public_html/index.php` قدیمی را با gate جایگزین می‌کند و لحظه‌ای که اولین درخواست با gate پردازش می‌شود، ممکن است درخواست‌های PHP قدیمی (که قبلاً `public/index.php`/`app/src/bootstrap.php` قدیمی را load کرده‌اند) هنوز در حال اجرا باشند. آن‌ها کد قدیمی را از مسیرهای قدیمی (`public_html/`/`app/`) می‌خوانند. `init` پوشهٔ `public_html` قدیمی را پشتیبان می‌گیرد، سد را می‌نشاند و **اثربخشی آن را با HTTP واقعی برای درخواست‌های جدید می‌سنجد**، اما **نمی‌تواند** با اطمینان ثابت کند هیچ پردازهٔ PHP قدیمی در حال اجرا نیست.
   - به همین دلیل `init` بدون `--legacy-drained-confirmed --drain-note="..."` اجرا نمی‌شود و اگر هاست نتواند سد را با HTTP اثبات کند (مثلاً وب‌سرور در دسترس نباشد یا `.htaccess` اعمال نشود)، `init` به‌طور صریح **مسدود** می‌شود.
   - **انتظار ثابت یا خاموش بودن cron مدرک drain نیست.** خاموش‌بودن cron فقط یعنی دیگر deploy قدیمی زمان‌بندی نمی‌شود؛ دربارهٔ درخواست‌های وب در حال اجرا یا پردازه‌های PHP-FPM چیزی اثبات نمی‌کند.
   - برای انتقال نخست، یکی از این‌ها را انجام دهید: (الف) در پنجرهٔ کم‌ترافیک `init` کنید و چند ثانیه/دقیقه بر اساس `max_execution_time` و ترافیک واقعی صبر کنید، یا (ب) اگر دسترسی دارید، بعد از `init` سرویس PHP را restart/graceful reload کنید یا در صورت پشتیبانی هاست، workerها را drain کنید. **ما این دسترسی‌ها را فرض نمی‌کنیم.** اگر نمی‌دانید چه مدت طول می‌کشد، پیش از `init` سایت را از طریق close/نگهداری متوقف کنید و مطمئن شوید ترافیک وب قطع است.
   - در حین `init`، ترتیب عمدی است: **اول** gate نصب و اثبات می‌شود؛ فقط بعد از آن config/uploads/web-root قدیمی جابه‌جا یا حذف می‌شوند. اگر سد اثبات نشود، هیچ فایل قدیمی جابه‌جا نمی‌شود (تست‌شده).
   - **دربارهٔ «تضمین fail-closed اولین تغییر» ادعای مطلق نمی‌کنیم.** `init` پیش از اولین نوشتن ثابت می‌کند که وب‌سرور در حال حاضر `.htaccess` را اعمال می‌کند (توکن nonce از همین `public_html`، rewrite پوشهٔ فرزند، rewrite ریشه — بخش ۱.۶). اگر این اثبات ممکن نباشد (مثلاً `.htaccess` ریشه وجود ندارد یا `RewriteRule` فعال ندارد)، `init` **پیش از هر نوشتن** به‌عنوان مانع اجرا رد می‌شود و هیچ تغییری انجام نمی‌دهد. اما اگر پیکربندی هاست به‌گونه‌ای باشد که `.htaccess` ریشه را در لحظهٔ بررسی اعمال کند و بعد (به‌دلیل تنظیمات vhost یا تغییر روی هاست) اعمال نکند، هیچ کد PHP نمی‌تواند آن را تضمین کند؛ حذف کامل این ریسک فقط با کنترل وب‌سرور (تأیید `AllowOverride`/`mod_rewrite` در vhost) یا نظارت پس از init ممکن است.
2. **`init` خودش نسخه‌ای را فعال نمی‌کند**؛ تا اولین `deploy` موفق (با provenance و health) سایت 503 است. این پنجرهٔ قطعی عمدی است تا هیچ درخواستی با ترکیب قدیم/جدید سرو نشود.
3. **پشتیبان‌گیری از `public_html` قدیمی** فقط یک snapshot در `backup/legacy-public_html-<ts>` است؛ restore-legacy آن را برمی‌گرداند، ولی خودکار انجام نمی‌شود.
4. **اولین artifact باید از commit شما باشد** که gate و `deploy/` را دارد. اگر هنوز چیزی در GitHub با این تغییرات نیست، اول این شاخه باید بازبینی/ادغام شود و سپس SHA آن commit را deploy کنید. (تست‌ها artifact را از فایل‌های همین شاخه می‌سازند.)
5. **سلامت برنامه با CLI SAPI سنجیده می‌شود، نه با PHP-FPM/Apache**: probe همان کد برنامه را در PHP CLI — در حالت پیش‌فرض یک پردازهٔ فرزند، و اگر `proc_open` غیرفعال باشد در خود پردازهٔ CLI با shutdown guard — اجرا می‌کند. این برنامه+DB+SHA را پیش از بازکردن اثبات می‌کند. (اثبات اینکه وب‌سرور واقعی سد/gate را درست اجرا می‌کند در `init` با HTTP واقعی انجام می‌شود، ولی رندر برنامهٔ فعال از طریق وب‌سرور واقعی فقط با `smoke` و بررسی دستی بعد از بازشدن تأیید می‌شود.) در حالت درون‌پردازه‌ای (نبودن `proc_open`) **مهلت سخت جداگانه وجود ندارد**؛ اگر برنامهٔ کاندید معلق بماند پردازهٔ deploy هم معطل می‌ماند، اما state در `activating`/`health_check` می‌ماند و سایت بسته (503) است (با `recover`/`activate` ادامه‌پذیر). همچنین اگر PHP CLI هاست نسخه‌ای متفاوت از PHP وب داشته باشد (DirectAdmin چند نسخه دارد)، `capabilities` نسخهٔ child را نشان می‌دهد و باید با نسخهٔ وب یکی باشد؛ در غیر این صورت `GISOO_PHP_BIN` را روی همان نسخه تنظیم کنید (این نکته فقط برای حالت فرزند است؛ در حالت درون‌پردازه‌ای همان PHP ای است که ابزار را اجرا می‌کند).

## محدودیت‌های حل‌نشده / نیازمند تصمیم یا بررسی روی هاست

- **اعمال‌شدن `.htaccess` ریشه روی وب‌سرور هاست (LiteSpeed/DirectAdmin/nginx+htaccess)**: پیش‌بررسی `init` اعمال‌شدن واقعی `.htaccess` را پیش از اولین نوشتن با HTTP اثبات می‌کند و در صورت شکست (یا نبودن `.htaccess`/`RewriteRule` ریشه) **پیش از هر نوشتن** با مانع اجرا رد می‌شود؛ ولی این خودِ وب‌سرور هاست است که باید `.htaccess` را اعمال کند. رفتار روی Apache 2.4.72 واقعی (شامل `AllowOverride None` و نبودن mod_rewrite) تست شده؛ اگر پیکربندی هاست ترکیب ناسازگاری داشته باشد (`.htaccess` ریشه نادیده ولی زیرپوشه‌ها اعمال) این پیش‌بررسی پیش از اولین نوشتن نمی‌تواند آن را تشخیص دهد، و در آن حالت **هیچ تضمین fail-closed ادعا نمی‌شود** — باید تنظیمات vhost (`AllowOverride`/`mod_rewrite`) روی هاست تأیید شود. `smoke` بعد از بازشدن هم هدر `X-Gisoo-Instance` را با state می‌سنجد.
- **دسترسی و مسیر واقعی PHP در cron/CLI هاست** و **حالت اجرای health**: باید روی هاست با `capabilities` بررسی شود (`child_php.ok`, `child_php.version`, `child_php.binary`, `health_check.mode`). ما فرض نکرده‌ایم `/usr/local/bin/php` همان است؛ ولی اگر `proc_open` نباشد یا PHP CLI اجرا نشود، ابزار به حالت درون‌پردازه‌ای (بدون مهلت سخت) می‌رود و رد نمی‌شود.
- **دسترسی خروجی هاست به GitHub** برای دانلود artifact و **provenance** (`api.github.com`): باید بررسی شود. اگر مسدود بود، `prepare`/`deploy` رد می‌شود؛ برای دانلود می‌شود `--artifact=PATH` داد ولی provenance هم به HTTP نیاز دارد (یا آینهٔ API محلی با `GISOO_RELEASE_API_BASE` روی CLI). این DESIGN عمدی است (بدون اثبات مستقل، آرشیو پذیرفته نمی‌شود).
- **`opcache` / `realpath_cache` روی هاست**: gate با `require` مسیر مطلق `releases/<sha>/public/index.php` را load می‌کند؛ نسخه‌ها مسیر یکتا دارند پس cache بین نسخه‌ها مخلوط نمی‌شود. `state.json` با `file_get_contents` خوانده می‌شود، نه opcache. با این حال تست روی webserver واقعی هاست هنوز انجام نشده و باید smoke روی همان هاست انجام شود.
- **اجرای tool از کجا**: در چیدمان فعلی، `deploy/` در `app/` است. برای اجرای امن، `deploy/` را از جایی که می‌خواهید نگه دارید (بیرون web root) اجرا کنید. اگر `app/deploy` قدیمی بعد از init باقی بماند، خودش ضرری ندارد (بیرون web root است) اما بهتر است بعد از انتقال پاک یا به‌روز شود.
- **health probe و DB در MySQL**: probe `SELECT 1` و `SELECT 1 FROM settings/categories/products LIMIT 1` را اجرا می‌کند؛ اگر جدولی در هاست نام دیگری داشته باشد یا دیتابیس در دسترس نباشد، health شکست می‌خورد و سایت بسته می‌ماند (fail closed). این را باید یک بار با `capabilities`/`deploy` روی خود هاست تأیید کنید.
- **هنگام deploy با DB از کار افتاده**: سایت بسته می‌ماند (حتی اگر نسخهٔ فعال قبلی سالم بود، چون `deploy` قبل از هر کار سایت را می‌بندد و خودکار بازنمی‌کند). بازیابی: رفع مشکل DB و `activate --sha=<last-good>` یا `rollback`. این رفتار عمدی (fail closed) است و باید در رویهٔ عملیاتی در نظر گرفته شود.
- **فلک آپلود در uploads واقعی**: در این فاز آپلود واقعی هنوز در کد پیاده‌سازی نشده؛ `shared/uploads` آماده است و gate فقط پسوندهای inert را سرو می‌کند. اگر بعداً آپلود واقعی اضافه شد، باید در کد به `GISOO_SHARED_UPLOADS`/URL `/uploads/...` توجه شود.
- **state.json و `/deploy-status.json` عمومی**: طبق خواسته، وضعیت/SHA/مرحله/سلامت(bool) عمومی و صادقانه است. این شامل SHA فعال است که معمولاً افشای حساسی نیست ولی آگاهانه انتخاب شده. اگر بخواهید می‌توان آن را فقط برای IP/احراز هویت خاص کرد (تغییر کوچک در gate)، ولی پیش‌فرض فعلی ساده و قابل بررسی است.
- **پاک‌سازی نسخه‌های قدیمی**: retention/پاک‌سازی خودکار نیست؛ `releases/` با زمان پر می‌شود. می‌توان بعداً `release.php prune` اضافه کرد؛ عمداً در این PR اضافه نشد تا حذف نسخهٔ rollback به‌صورت ناخواسته رخ ندهد.
- **`deploy_bootstrap.php` قدیمی** که از main نسخهٔ `deploy_pull.php` را می‌گیرد: بعد از init/انتقال، دیگر نباید اجرا شود (cron را خودتان خاموش کنید). فایل‌های قدیمی را حذف نکرده‌ایم چون خارج از محدودهٔ این PR/محافظت از رفتار فعلی است، ولی guard داخلشان اضافه شده.
- **فروش و تنظیمات تولید**: هیچ تغییری در تنظیمات فروش/پرداخت/دیتابیس/سایت زنده داده نشده و فروش باز نشده است.

## فایل‌های این تغییر

- `deploy/release.php` — CLI اصلی (init/prepare/deploy/activate/rollback/close/recover/status/releases/verify/smoke/schema-check/events/restore-legacy/capabilities)
- `deploy/gate/index.php`، `deploy/gate/.htaccess` (قواعد gate، `gisoo-gate-mode: gate`) و `deploy/gate/barrier.htaccess` (قواعد سد موقت، `gisoo-gate-mode: barrier`) — gate ثابت web root (با شرط سلامت برای سرو، و استثنای `.well-known` برای ACME)؛ روی **همهٔ** پاسخ‌ها (نگهداری ۵۰۳، `/deploy-status.json`، ۴۰۴، ۳۰۴، استاتیک، پاسخ برنامهٔ فعال) هدر `X-Gisoo-Instance: <instance_id>` را می‌فرستد (اتصال مثبت پاسخ به همین نود؛ `instance_id` تصادفی ۳۲-هگزا در `state.json`).
- `deploy/probe/health.php` + `deploy/lib/HealthProbe.php` — probe فقط-CLI: بررسی سلامت انتشار (`release`: app+DB+SHA؛ منطق مشترک در `HealthProbe::runInProcess()`، در دو حالت فرزند و درون‌پردازه‌ای با shutdown guard) و `ping` قابلیت PHP CLI (اثبات سد دیگر از این‌جا نیست؛ با HTTP واقعی در `WebProbe`/`proveThroughWebServer` انجام می‌شود)
- `deploy/lib/{Util,Layout,State,Capabilities,Http,WebProbe,PhpProcess,SchemaContract,HealthProbe,Provenance,Artifact,ReleaseManager}.php` — `SchemaContract.php`: تجزیهٔ `database/schema.sql` و قرارداد `database/schema-contract.json` و مقایسهٔ فقط‌خواندنی با متادیتای دیتابیس (information_schema / PRAGMA table_info) — منطق انتشار (شامل provenance، health gate و اثبات سد از طریق وب‌سرور واقعی) (v4: `WebProbe.php` پاسخ‌ها را با هدرهایشان برمی‌گرداند و `instanceOf()` هدر `X-Gisoo-Instance` را می‌خواند؛ `Http::get()` هدرهای پاسخ را برمی‌گرداند؛ `ReleaseManager::proveWebServerPreconditions()` پیش از هر نوشتن اجرا می‌شود، `proveThroughWebServer(Layout, WebProbe, $expectedInstance)` همهٔ پاسخ‌های gate را به `instance_id` همین نود گره می‌زند، `State::blank()`/`load()` `instance_id` دارند).
- `src/config.php` — خواندن `shared/config.local.php` (ثابت `GISOO_SHARED_CONFIG`) با حفظ رفتار قبلی + `sourceFile()`
- `src/db.php` — امکان `db.dsn` (برای تست/توسعه) و timeout اتصال MySQL
- `database/schema-contract.json` — قرارداد schema پایهٔ همین شاخه (جدول‌ها و ستون‌های واقعی که کد فعلی می‌خواند؛ `products.inventory_version` در آن نیست چون این شاخه ۴B نیست؛ PR #66 قرارداد خودش را همراه ستون اضافه می‌کند)
- `src/helpers.php` — `asset()` در چیدمان انتشار، URL سنجاق‌شده به `/assets/<sha>/...`
- `deploy/deploy_pull.php`, `deploy/deploy.sh` — guard رد اجرای deploy قدیمی وقتی چیدمان انتشار فعال است
- `.github/workflows/deploy-tests.yml` — گردش‌کار CI «Release deploy tests»: `wasm-suite` (کل `run.cjs` با Apache 2.4 سیستمی) و `native-mysql` (ماتریس MySQL 8.0 / MariaDB 10.11 با `mysql-schema-test.php` و PHP بومی + `pdo_mysql`)؛ نه deploy می‌کند نه چیزی منتشر می‌کند
- `deploy/tests/` — تست‌های خودکار و ابزار توسعه (وارد artifact نمی‌شوند): `run.cjs`, `support/{php-exec.cjs,web-server.cjs,apache-test.cjs,php-cgi.cjs,router.php,cgi-bin.php,mkdb.php,dbfix.php,schema-eval.php,mysql-schema-test.php,provenance-server.cjs,git-tree.cjs}`؛ v4: `testEndpointBindingAndPreflight` (۷ گروه در `run.cjs`)، سناریوهای ۱b/۱c در `apache-test.cjs`، مدل merge پیشرفته‌تر در `web-server.cjs` (نرمال‌سازی RewriteEngine/RewriteOptions/NONE).
- `.gitignore` — نادیده‌گرفتن `node_modules` ابزار تست
