# سند مشخصات پروژه — گیسو بیوتی (Gisoo Beauty)

> نسخه: 0.1 (پیش‌نویس)
> تاریخ: 2026-12-12
> ریپو: `sarmad9281/gisoo-ahvaz`
> دامنه: `gisooahvaz.ir` (فرض اولیه؛ در صورت تفاوت اصلاح شود)

---

## 1) خلاصه پروژه
طراحی و پیاده‌سازی یک **فروشگاه اینترنتی اختصاصی** برای فروش محصولات آرایشی، بهداشتی، عطر و اکسسوری با نام برند **گیسو بیوتی**.  
هدف: سایتی مدرن، دخترپسند، ترند و متمایز (نه ساده/قالبی) با تجربه کاربری سریع و روان روی موبایل و دسکتاپ، قابل دیپلوی روی **هاست اشتراکی Netafraz (cPanel + PHP/MySQL)**.

### نمونه‌کارهای مرجع (از نظر کیفیت/سبک اجرا)
- https://sarmadfallahzadeh.ir/
- https://cafe.sarmadfallahzadeh.ir/
- https://clinic.sarmadfallahzadeh.ir/
- https://zibaei.sarmadfallahzadeh.ir/

نکته: مرجع یعنی «سطح کیفیت، سفارشی بودن، RTL تمیز، ریسپانسیو و حس پریمیوم»؛ نه کپی بصری.

---

## 2) محدودیت‌های فنی/میزبانی (بسیار مهم)
- هاست: **اشتراکی لینوکس Netafraz (cPanel)** → PHP و MySQL در دسترس؛ **Node.js runtime روی سرور ندارد**.
- دیپلوی باید با آپلود فایل یا Git روی cPanel انجام شود (بدون نیاز به پروسه همیشه‌روشن Node).
- نتیجه: استک پیشنهادی **PHP 8.x + MySQL 8.x (یا MariaDB)** + فرانت استاتیک/SSR سبک با PHP.
- زبان/لوکال: فارسی (fa-IR)، راست‌به‌چپ کامل، اعداد/قیمت تومان.
- واحد پول: تومان (نمایش با جداکننده هزارگان فارسی/لاتین یکدست).

---

## 3) استک پیشنهادی
- **Backend:** PHP 8.1+ (ساختار ماژولار، بدون فریم‌ورک سنگین؛ قابل اجرا روی shared hosting)
  - PDO برای دیتابیس (prepared statements)
  - Routing ساده (front controller: `public/index.php` یا ساختار مشابه)
  - CSRF token، XSS escaping، validation
- **Database:** MySQL/MariaDB
- **Frontend:** HTML5 + CSS3 + Vanilla JS (ES6)
  - بدون وابستگی به build step سمت سرور
  - امکان استفاده از کتابخانه سبک (مثلاً Swiper برای اسلایدر) به صورت bundle محلی
- **Assets:** فونت فارسی (مثلاً Vazirmatn خودمیزبان)، آیکن/المان 3D (PNG/WebP/SVG با استایل 3D)، تصاویر بهینه WebP
- **پیکربندی:** `.env` (یا `config.local.php` خارج از webroot) برای DB/زرین‌پال/SMS

> دلیل انتخاب: سازگاری ۱۰۰٪ با هاست فعلی، سرعت بالا، نگهداری ساده، و امکان رسیدن به UI لوکس بدون پیچیدگی دیپلوی.

---

## 4) هویت بصری و جهت طراحی
**برند:** گیسو بیوتی (Gisoo Beauty) — فروشگاه آرایشی/بهداشتی/عطر/اکسسوری.

**شخصیت بصری:** دخترپسند، ترند، پریمیوم، پرانرژی اما شیک. «ساده/مینیمال خشک» نباشد.

### دستورالعمل‌های طراحی
- پالت پیشنهادی (قابل تغییر بعد از لوگو):
  - پس‌زمینه روشن کرمی/صورتی خیلی ملایم (`#FFF8FA` / `#FFF7F2`)
  - رنگ اصلی: صورتی-بنفش/سرخابی ترند (مثلاً `#E84C88` تا `#D94F8A`)
  - رنگ ثانویه: طلایی/هلویی ملایم برای accent (`#F2C6A0` / `#D9A46A`)
  - متن تیره گرم (`#2B1E24`) نه مشکی خالص
- **آیکن‌ها و المان‌ها 3D:** استفاده از آیکن‌های 3D (PNG/WebP) با سایه نرم، هایلایت براق، حس ژله‌ای/گلاسه؛ کارت‌های محصول با depth (shadow چندلایه، hover با lift). می‌توان از پک آیکن 3D رایگان/سازگار با لایسنس استفاده کرد و در `assets/icons/3d/` نگه داشت.
- المان‌های تزئینی: بلاب/گرادینت نرم، حباب شیشه‌ای (glassmorphism ملایم)، ستاره/اسپارکل کوچک، شکل‌های ارگانیک.
- تایپوگرافی: عنوان‌ها بولد و شخصیت‌دار، بدنه خوانا؛ استفاده از Vazirmatn (Variable) خودمیزبان.
- عکس محصول: کارت تمیز با پس‌زمینه روشن، گوشه گرد، سایه نرم، دکمه افزودن به سبد برجسته.
- موشن: hoverهای ظریف، ورود ملایم (fade/slide)، میکرواینترکشن روی دکمه و سبد. بدون انیمیشن سنگین.
- موبایل‌اول: ناوبری پایین/همبرگر تمیز، دکمه خرید چسبان (sticky CTA) در صفحه محصول.

### کامپوننت‌های UI کلیدی
- هدر با لوگو، جستجو، دسته‌بندی، سبد، ورود/حساب
- بنر هیرو بزرگ (کمپین/محصول ویژه)
- کارت محصول (عکس، نام، قیمت، تخفیف، افزودن به سبد، badge «جدید/پرفروش/تخفیف»)
- کارت دسته‌بندی با آیکن 3D
- سبد خرید کشویی (mini-cart) + صفحه سبد
- چک‌اوت چندمرحله‌ای ساده
- فوتر کامل (اطلاعات تماس، شبکه اجتماعی، نماد اعتماد/اینماد جایگاه، لینک‌ها)

---

## 5) معماری اطلاعات (صفحات)
### عمومی (فروشگاه)
- `/` خانه (هیرو، دسته‌بندی‌ها، پرفروش‌ها، جدیدها، بنر تبلیغاتی، برند/مزایا)
- `/category/{slug}` لیست محصولات دسته + فیلتر/مرتب‌سازی
- `/product/{slug}` صفحه محصول (گالری، قیمت، موجودی، توضیحات، ویژگی‌ها، افزودن به سبد، محصولات مرتبط)
- `/cart` سبد خرید
- `/checkout` تسویه‌حساب
- `/order/success/{order_no}` نتیجه سفارش
- `/order/track` پیگیری سفارش (با کد سفارش + موبایل)
- `/about` درباره گیسو بیوتی
- `/contact` تماس با ما
- `/faq` سوالات متداول
- `/policy/shipping` ارسال و تحویل
- `/policy/returns` مرجوعی
- `/policy/privacy` حریم خصوصی

### حساب کاربری
- `/auth` ورود/ثبت‌نام (شماره موبایل + OTP؛ در فاز اول می‌تواند رمز عبور هم داشته باشد، ولی OTP هدف نهایی)
- `/account` داشبورد
- `/account/orders` سفارش‌ها
- `/account/orders/{id}` جزئیات سفارش
- `/account/addresses` آدرس‌ها
- `/account/profile` پروفایل

### پنل مدیریت
- `/admin/login`
- `/admin` داشبورد (فروش امروز، سفارش‌های جدید، موجودی کم)
- `/admin/products` (CRUD)
- `/admin/categories`
- `/admin/orders` (لیست + تغییر وضعیت + جزئیات)
- `/admin/users`
- `/admin/coupons`
- `/admin/banners`
- `/admin/settings` (اطلاعات فروشگاه، هزینه ارسال، کارت به کارت، درگاه، SMS)

---

## 6) دسته‌بندی‌های اولیه (Seed)
1. عطر و ادکلن (`perfume`)
2. مراقبت پوست (`skincare`)
3. مراقبت مو (`haircare`)
4. آرایش صورت (`makeup`)
5. اکسسوری زیبایی (`accessories`)

> قابل ویرایش از پنل ادمین.

---

## 7) مدل داده (پیشنهادی)
- `users` — id, name, mobile, email, password_hash, role(customer/admin/staff), is_active, created_at
- `otp_codes` — id, mobile, code_hash, expires_at, attempts, used_at
- `addresses` — id, user_id, province, city, district, postal_code, address_line, receiver_name, receiver_mobile, is_default
- `categories` — id, parent_id, name, slug, description, image, sort_order, is_active
- `products` — id, category_id, name, slug, sku, description, short_description, price_toman, sale_price_toman, stock, brand, is_active, is_featured, created_at
- `product_images` — id, product_id, path, alt, sort_order
- `product_attributes` — id, product_id, name, value (مثلاً حجم/رنگ/بو)
- `carts` — id, user_id(nullable), session_id, updated_at
- `cart_items` — id, cart_id, product_id, quantity, unit_price_toman
- `orders` — id, order_no, user_id, status, payment_method, payment_status, subtotal_toman, discount_toman, shipping_toman, total_toman, shipping_method, recipient_name, recipient_mobile, province, city, address_line, postal_code, note, created_at
- `order_items` — id, order_id, product_id, product_name, quantity, unit_price_toman, line_total_toman
- `payments` — id, order_id, gateway(zarinpal/card_transfer), authority/ref_id, amount_toman, status, receipt_image, meta_json, created_at
- `coupons` — id, code, type(percent/fixed), value, min_order_toman, max_uses, used_count, starts_at, ends_at, is_active
- `banners` — id, title, image, link, position, sort_order, is_active
- `settings` — key, value_json
- `sms_logs` — id, mobile, template, payload_json, provider, status, response_json, created_at

---

## 8) قوانین کلیدی کسب‌وکار
### پرداخت
- روش ۱: **زرین‌پال** (درگاه آنلاین) — وقتی Merchant ID آماده شد فعال می‌شود.
- روش ۲: **کارت‌به‌کارت** — نمایش شماره کارت/نام صاحب کارت، کاربر مبلغ را واریز می‌کند و **تصویر رسید** آپلود می‌کند؛ سفارش با وضعیت «در انتظار تایید پرداخت» ثبت می‌شود و ادمین رسید را تایید/رد می‌کند.
- هر دو روش باید در معماری از ابتدا پشتیبانی شوند (feature flag در settings).

### ارسال
- **داخل اهواز:** اسنپ/پیک — تحویل همان روز یا تا ۲۴ ساعت. (هزینه: ثابت یا تنظیمی از پنل)
- **سایر شهرها:** پست — (هزینه: ثابت/پله‌ای/تنظیمی از پنل)
- منطق انتخاب روش ارسال در checkout بر اساس شهر/استان.

### پیامک (فعلاً غیرفعال)
- زیرساخت کد آماده شود ولی با feature flag خاموش.
- رویدادها: OTP ورود، ثبت سفارش، تایید پرداخت، ارسال سفارش.

---

## 9) فازبندی و تحویل
### فاز 0 — اسکلت و طراحی (اولین تحویل)
- ساختار پروژه، کانفیگ، DB migration/SQL، layout، هدر/فوتر، صفحه خانه (با محتوای نمونه)، سیستم دیزاین (رنگ/فونت/کامپوننت).
- خروجی: سایت قابل مشاهده روی لوکال/هاست + ریپو تمیز.

### فاز 1 — کاتالوگ
- دسته‌بندی‌ها، لیست محصول، فیلتر/مرتب‌سازی، صفحه محصول، داده نمونه (۵ دسته، 10-15 محصول نمونه).

### فاز 2 — سبد خرید و تسویه‌حساب
- سبد (افزودن/حذف/تغییر تعداد)، checkout، ثبت سفارش، کارت‌به‌کارت + آپلود رسید.

### فاز 3 — حساب کاربری
- ورود/ثبت‌نام، پروفایل، آدرس، تاریخچه سفارش، پیگیری سفارش.

### فاز 4 — پنل مدیریت
- مدیریت محصولات/دسته/سفارش/کاربر/کوپن/بنر/تنظیمات، تغییر وضعیت سفارش، تایید رسید.

### فاز 5 — یکپارچه‌سازی و Polish
- زرین‌پال، SMS، سئو، سرعت، امنیت، صفحه‌های خطا، راهنمای دیپلوی cPanel.

**تعریف Done هر فاز:** کد روی برنچ push شده، قابل اجرا، بدون خطای fatal، ریسپانسیو، و چک‌لیست تست دستی پاس شده.

---

## 10) معیارهای پذیرش (کیفیت)
- RTL کامل و بدون شکستگی در موبایل/دسکتاپ.
- سرعت لود خوب (تصاویر بهینه، CSS/JS سبک).
- امنیت پایه: PDO prepared statements، CSRF، escape خروجی، اعتبارسنجی ورودی، محافظت آپلود فایل.
- کد تمیز و ساختار پوشه واضح.
- نصب‌پذیر روی cPanel با راهنمای کوتاه (`README`/`docs/DEPLOY.md`).

---

## 11) موارد باز (نیاز به تصمیم/اطلاع کارفرما)
- دامنه دقیق (تأیید نهایی): `gisooahvaz.ir` ؟
- لوگو و نام انگلیسی دقیق برند روی لوگو (Gisoo Beauty / GisooBeaty / ...).
- پالت رنگی نهایی (بعد از لوگو).
- شماره کارت/نام صاحب حساب برای کارت‌به‌کارت.
- Merchant ID زرین‌پال.
- پنل پیامک و API Key.
- هزینه ارسال (ثابت/پله‌ای) و محدوده پیک اهواز.
- اطلاعات تماس/شبکه اجتماعی واقعی.
- محتوای واقعی محصولات (عکس، قیمت، توضیحات).
- اینماد/نماد اعتماد (در صورت داشتن). 
