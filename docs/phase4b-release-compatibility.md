# سازگاری Phase 4B با طرح انتشار ثابت PR #65

این سند فقط برای بازبینی و staging است؛ هیچ cron، trigger، تنظیم هاست یا دیتابیس تولیدی را تغییر نمی‌دهد. PR #65 هنوز جدا از PR #66 است و هیچ‌کدام در این کار merge یا deploy نمی‌شوند.

## مرزبندی PRها و وابستگی

| تغییر/منبع | مالکیت منطقی | وابستگی و وضعیت گیت |
|---|---|---|
| immutable gate، `release.php`، state/health/rollback و harness با 345 بررسی | PR #65، head پایهٔ بررسی `aa080716f7594fde97b6ea149be99bc5fb51c999` | مستقل از featureهای پنل PR #66؛ برای استقرار کد PR #66 باید SHA آن کد را آماده/فعال کرد و migration را پیش از کد وابسته اجرا کرد. این head در این کار تغییر نکرده است. |
| guard و حفاظت deployهای legacy (`deploy.sh`, `deploy_pull.php`, helper و FTP workflow)، staging planner و تست‌هایشان | وصلهٔ سازگاری release/PR #65 از نظر موضوع | این فایل‌ها در working branch مربوط به PR #66 تغییر کرده‌اند؛ به head PR #65 اضافه نشده‌اند و خودبه‌خود وارد PR #65 نیستند. guard محلی، کپی قدیمی نصب‌شده روی هاست را به‌روزرسانی نمی‌کند. |
| resolver و writer برای `GISOO_SHARED_UPLOADS`، تست shared storage و MySQL/workflow تست‌های Phase 4B | PR #66، head پایهٔ بررسی `16325e527f4457b10d7e627552a38f707b262b19` | حالت release به ثابت تعریف‌شدهٔ gate در PR #65 وابسته است. بدون gate، مسیر legacy قبلی باقی می‌ماند. تغییرات این branch هنوز در PR #66 منتشر نشده‌اند تا commit/push انجام شود. |
| تست HTTP gate با sourceهای دو PR، و این سند سازگاری/migration | پوشش بین‌PR | آزمون ترکیبی در fixture موقت با دو SHA مستقل اجرا شد؛ این کار به معنی merge یا dependency ثبت‌شده در Git نیست. |

هر دو PR جداگانه باز و بر مبنای `main` هستند؛ در این کار PR #65 به PR #66 merge یا cherry-pick نشده و commitهای این branch فقط در شاخهٔ جاری PR #66 قرار خواهند گرفت.

## تفاوت مسیرهای انتشار

| روش | رفتار | وضعیت نسبت به release ثابت |
|---|---|---|
| `deploy/deploy_pull.php` | سرور `main.zip` متغیر را می‌گیرد و فایل‌های `public_html` و `app` را درجا عوض می‌کند؛ SHA ثابت، snapshot اتمیک، health-gate و rollback نسخه‌ای ندارد. | فقط مسیر قدیمی/انتقالی است. قبل از راه‌اندازی gate ممکن است اجرا شود؛ پس از نصب gate باید با guard رد شود. کپی protector اکنون در مخزن اتمیک و read-back-verified است؛ failure کد غیرصفر می‌دهد. اسکریپت مستقلی که از قبل روی هاست نصب شده ممکن است نسخهٔ قدیمی باشد و خودبه‌خود با تغییر این repository به‌روز نمی‌شود. |
| `deploy/deploy.sh` | از checkout محلی با `rsync` یا `cp`، webroot و app را درجا همگام می‌کند. config و uploads را مستثنا می‌کند، ولی به‌تنهایی انتشار نسخه‌ای یا health/rollback نیست. | مسیر قدیمی/انتقالی؛ اکنون protector را پیش‌اعتبارسنجی، اتمیک نصب و بررسی می‌کند و اگر release gate فعال باشد رد می‌شود. پس از init از آن استفاده نشود. |
| `.github/workflows/deploy-ftp.yml` | workflow دستی FTP چیدمان کپی می‌سازد؛ release CLI، قفل روی هاست، health check یا rollback را اجرا نمی‌کند. آماده‌سازی محلی اکنون وجود/محتوای protector و byte-copy را fail-closed بررسی می‌کند، اما نتیجهٔ انتقال remote را FTP action به‌تنهایی اثبات نمی‌کند. | **روش فعال‌سازی release ثابت نیست.** پس از init اجرا نشود؛ از workflow FTP نمی‌توان نتیجه گرفت gate remote حفظ شده است. |
| `php deploy/release.php` (PR #65) | CLI با SHA کامل، provenance، release immutable، `flock`، gate، health قبل از فعال‌سازی و rollback به SHA قبلی. config/uploads پس از اثبات barrier از webroot به `shared/` منتقل می‌شوند و gate آپلود را از آنجا می‌خواند. | روش پیشنهادی آینده، مشروط به موفقیت staging همان هاست و ثبت روش واقعی اجرای CLI/cron. اسکریپت `deploy_pull.php` و workflow FTP آن را فعال نمی‌کنند. |

## Fail-closed و حفاظت از داده

- در release path، `init` باید قبل از مهاجرت config/uploads، barrier را روی webroot نصب کند و اثر آن را از HTTP واقعی همان vhost/nود اثبات کند. اگر endpoint، `.htaccess` یا `mod_rewrite` اثبات نشود، اجرای init باید متوقف شود و دادهٔ قدیمی جابه‌جا نشود. `config.local.php` با نوشتن اتمیک و تطبیق بایت حفظ می‌شود؛ فایل‌های uploads با hash بررسی می‌شوند. فایل‌های آپلودی release را نمی‌سازند؛ release gate محتوا را از `shared/uploads` می‌خواند. بررسی سازگاری کد PR #66 نشان داد writer مسیر قدیمی را ترجیح می‌داد؛ اکنون `ProductImageStorage` در release mode از `GISOO_SHARED_UPLOADS` استفاده می‌کند و `public_upload_path()` نیز همان فایل را resolve می‌کند، بدون fallback به `public_html/uploads`. این مسیر در تست disposable پوشش داده شده است.
- برای مسیر قدیمی، protector گم‌شده، ناقص/اختیاری (`<IfModule mod_rewrite.c>`)، کپی ناموفق، یا read-back متفاوت نباید `status=ok` بسازد. helper مخزن اکنون فایل را پیش از تغییر نهایی در sibling temp می‌نویسد، `fsync` را در صورت وجود best-effort انجام می‌دهد، hash/bytes را چک می‌کند و با `rename` اتمیک نصب می‌کند. private config و hash فایل‌های uploads قبل/بعد بررسی می‌شوند. این کد فقط زمانی روی هاست قدیمی اثر دارد که همان فایل اجرایی از revision جدید نصب شده باشد؛ برای cron ناشناختهٔ فعلی چنین مدرکی نداریم.
- در PR #65 قفل release با `flock` است و تست رقابت دو CLI deploy دارد؛ دومین فرایند باید `lock_busy` بگیرد. این قفل، cron قدیمی `deploy_pull.php` یا FTP را قفل نمی‌کند. قبل از init باید مسیر قدیمی واقعاً متوقف/مهار شود؛ وجود guard نسخهٔ جدید، اسکریپت قدیمی نصب‌شده را به‌روزرسانی نمی‌کند.
- «`--legacy-drained-confirmed`» و `--drain-note` فقط تأیید/یادداشت اپراتور هستند، نه مشاهدهٔ اثبات‌شدهٔ پایان workerهای PHP قدیمی. هیچ drain واقعی برای production بررسی نشده است. پذیرش ریسک انتقال اولیهٔ Phase 4A، تأیید یا شاهد برای این انتقال نیست.

## ترتیب سازگاری schema و کد PR #66

`deploy/release.php` بسته را نصب می‌کند؛ migration را خودکار اجرا نمی‌کند. health probe فعلی PR #65 اتصال DB و جدول‌های اصلی را می‌سنجد، اما به‌تنهایی تضمین نمی‌کند ستون `products.inventory_version` وجود دارد. در نتیجه health سبز به‌تنهایی سازگاری schema با admin کد PR #66 را ثابت نمی‌کند.

ترتیب پیشنهادی در staging و سپس در یک انتشار آینده:

1. از دیتابیس staging backup/fixture مستقل بگیرید و مطمئن شوید config آزمایشی فقط به همان DB وصل است.
2. migration افزایشی `database/migrations/2026_12_12_0001_phase4b_inventory_version.sql` را روی DB staging اجرا کنید و وجود `products.inventory_version` را از `information_schema` بررسی کنید.
3. فقط پس از آن SHA شامل کد PR #66 را با `release.php prepare/deploy` یا `activate` نصب کنید؛ health و آزمون admin/concurrency را اجرا کنید.
4. اگر rollback لازم شد، ابتدا با `release.php rollback --sha=<SHA قدیمی>` کدی را فعال کنید که `inventory_version` را نمی‌خواند. ستون را تا وقتی نسخهٔ قدیمی فعال و بررسی نشده حذف نکنید. فقط پس از اثبات عدم استفادهٔ کد فعال، rollback schema (`ALTER TABLE products DROP COLUMN inventory_version`) قابل بررسی است. حذف ستون هم‌زمان با کد PR #66 ناسازگار است.

این ترتیب صرفاً طرح عملیاتی است؛ migration یا rollback روی production اجرا نشده است.

## staging همان هاست، بدون دیتابیس production

این طرح عمداً root و نام DB را ثابت می‌کند تا اجرای دستورها با حذف/اشتباه‌گرفتن متغیر به default production نرود. default کدهای فعلی `deploy.sh`/`deploy_pull.php` برابر `/home/gisooahv/domains/gisooahvaz.ir` است؛ این مقدار فقط default مخزن است و مسیر واقعی production در هاست مستقلاً تأیید نشده. مسیر مجاز این طرح staging برابر `/home/gisooahv/domains/gisooahvaz-phase4b-staging` و DB مجاز `gisoo_phase4b_staging` است. اگر مالک هاست نتواند vhost آزمایشی را دقیقاً به `STAGE_ROOT/public_html` و user محدود را فقط به همان DB وصل کند، **staging متوقف می‌شود**؛ این مسیرها را با مسیر production جایگزین نکنید.

### جداسازی و پیش‌بررسی ثابت

```bash
bash deploy/staging-preflight.sh
```

این planner هیچ init، migration، HTTP request یا deploy اجرا نمی‌کند؛ فقط دستورهای دارای `--root` صریح را چاپ می‌کند. root/URL/DB/user در خود فایل ثابت‌اند، هیچ argument یا environment override پذیرفته نمی‌شود، canonical path/symlink و رابطه با default production رد می‌شوند، و config PHP و MySQL option file بررسی می‌شوند. `--self-test` تنها روی pathهای رشته‌ای fixture کار می‌کند و برای CI است. پیش از هر دستور عملیاتی، مالک هاست باید جداگانه ثابت کند vhost آزمایشی دقیقاً به `STAGE_ROOT/public_html` وصل است؛ user DB باید فقط به `gisoo_phase4b_staging` دسترسی داشته باشد. فایل option باید فقط credential همین user را داشته باشد و mode `0600` باشد. config/password production را کپی نکنید.

### آزمون پیشنهادی — فقط پس از عبور از پیش‌بررسی

1. `php deploy/release.php capabilities --root="$STAGE_ROOT" --json` را اجرا کنید؛ اگر root چاپ‌شده دقیقاً staging نیست، ادامه ندهید.
2. فقط پس از بازبینی دستورهای literal چاپ‌شده، schema و migration را با option file staging اجرا کنید: `mysql --defaults-extra-file=/home/gisooahv/.config/gisoo-phase4b-staging.cnf --database=gisoo_phase4b_staging < database/schema.sql` و سپس `mysql --defaults-extra-file=/home/gisooahv/.config/gisoo-phase4b-staging.cnf --database=gisoo_phase4b_staging < database/migrations/2026_12_12_0001_phase4b_inventory_version.sql`. پیش از DDL، اتصال باید به همان user/host محدود باشد؛ migration یا rollback به production ممنوع است.
3. روی root staging تازه و بدون ترافیک/workers قدیمی، `php deploy/release.php init --root="$STAGE_ROOT" --web-url="$STAGE_URL" --legacy-drained-confirmed --drain-note="isolated disposable staging; no old workers configured"` اجرا کنید. note فقط اظهار اپراتور است، نه اثبات خودکار drain. بررسی کنید probe HTTP به همان vhost وصل شده، gate بسته است، config hash ثابت است، و تصویر fixture مطابق manifest به `shared/uploads` منتقل شده است.
4. روی همین staging، `php deploy/release.php deploy --root="$STAGE_ROOT" --sha=<full-40-hex>` اجرا کنید. `/deploy-status.json` باید همان SHA، `serving=true` و health همان SHA گزارش کند. fixture تصویر باید از HTTP همان gate قابل دریافت باشد؛ PHP/HTML و dotfile زیر uploads نباید اجرا/سرو شوند.
5. پس از prepare کردن SHA دوم، دو CLI deploy/activate را هم‌زمان فقط با همان literal `--root="$STAGE_ROOT"` اجرا کنید؛ یکی باید lock بگیرد و دیگری `lock_busy` شود. هیچ دستور staging بدون `--root` اجرا نشود.
6. روی fixture filesystem جدا، قطع پیش از rename، policy نامعتبر و مقصد غیرقابل‌نوشتن را بیازمایید؛ CLI باید non-zero باشد، `status=ok` ساخته نشود و hash config/image حفظ شود. این موارد خودکار روی temp filesystem آزموده می‌شوند.
7. `php deploy/release.php rollback --root="$STAGE_ROOT" --sha=<previous-full-sha>` اجرا و health/status و hash تصویر/config را دوباره بررسی کنید. سپس فقط در همان staging یک deploy موفق دیگر تمرین شود.

هیچ‌یک از دستورهای بالا در این کار اجرا نشده‌اند؛ rootها و DB production دست‌نخورده‌اند.

آزمون 345-check در `deploy/tests` محیط دورریختنی و SQLite fixture دارد و به DB production وصل نمی‌شود. Apache واقعی اختیاری است (`GISOO_TEST_APACHE_BIN`); آن را روی staging یا CI نصب‌شده اجرا کنید تا قانون‌های واقعی Apache سنجیده شوند. همان suite در این بازبینی 345/345 بررسی پایه را گذراند، اما شاخهٔ PR #65 فعلاً به صورت جداگانه در این branch merge نشده است.

## وضعیت عملیات واقعی

هیچ دسترسی/شاهدی به cron panel، process list، PHP-FPM pool، active vhost، FTP job یا مقصد واقعی deploy در این کار استفاده نشده است. بنابراین نمی‌توان گفت اکنون کدام مسیر فعال است، چه زمانی cron اجرا می‌شود، `deploy_pull.php` نصب‌شده چه SHAای دارد، workerهای قبلی drain شده‌اند، یا چه کسی FTP/workflow را می‌تواند اجرا کند. پیش از هر rollout آینده باید مالک هاست این موارد را مستند کند و staging بالا را پاس کند. تا آن زمان deploy ثابت **پیشنهاد کدنویسی است، نه روش فعال‌شده یا production-ready**.
