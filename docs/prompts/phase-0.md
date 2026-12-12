# فاز ۰ — اسکلت پروژه و صفحه خانه (Gisoo Beauty)

## وضعیت
- فاز: 0 (Foundation)
- خروجی مورد انتظار: اسکلت قابل اجرای فروشگاه + طراحی صفحه خانه + دیتابیس اولیه
- وابستگی: ندارد (اولین فاز)

## پرامپت آماده برای اکانت کدنویس
متن زیر را عیناً به اکانت کدنویس بده:

```text
You are implementing Phase 0 (Foundation) of an e-commerce project in the existing GitHub repo `sarmad9281/gisoo-ahvaz`.

## Context
- Repo currently contains only `README.md` and `docs/PROJECT_SPEC.md`. Read `docs/PROJECT_SPEC.md` first.
- Brand: Gisoo Beauty (گیسو بیوتی)
- Domain: gisooahvaz.ir
- Product domain: cosmetics, beauty, perfume, accessories (Iranian online shop)
- Language/UI: Persian (fa), full RTL, Toman prices.
- Target hosting: Netafraz shared Linux hosting (cPanel), PHP 8.x + MySQL/MariaDB. NO Node.js runtime on the server. The project MUST run as plain PHP + static assets on shared hosting.

## Design direction (critical)
- Feminine, trendy, premium, and NOT plain/minimal-boring.
- Use 3D-feel visual elements: 3D-style category/feature icons (PNG/WebP/SVG), glossy product cards, soft layered shadows, rounded corners, subtle glassmorphism, gradient blobs/sparkles.
- Suggested palette (tunable): warm creamy-pink background #FFF8FA, primary rose/magenta #E84C88, secondary peach/gold accent #D9A46A, dark warm text #2B1E24.
- Typography: self-host Vazirmatn (variable) if feasible; otherwise include a safe local/fallback setup and document it.
- Mobile-first and fully responsive.
- Avoid generic template look. It should feel like a real modern Iranian beauty brand.

## What to build in Phase 0
1. **Project skeleton** (clean, cPanel-friendly) that runs locally with PHP built-in server:
   - `public/` as web root
     - `public/index.php` (front controller / entry)
     - `public/assets/css/`
     - `public/assets/js/`
     - `public/assets/img/`
     - `public/assets/fonts/`
     - `public/assets/icons/3d/`
     - `public/uploads/` (keep empty, gitignored contents except .gitkeep)
   - `src/` (app code)
     - `src/bootstrap.php` (or equivalent)
     - `src/config.php`
     - `src/db.php` (PDO)
     - `src/helpers.php` (escape, toman formatting, url, csrf helpers)
     - `src/router.php`
     - `src/controllers/`
     - `src/views/layouts/`
     - `src/views/pages/`
     - `src/views/partials/`
   - `database/schema.sql`
   - `database/seed.sql`
   - `config/config.example.php` (DB, base_url, payment/sms feature flags, shipping settings)
   - `docs/DEPLOY.md` (short cPanel deployment notes)
   - `README.md` (run/import instructions)
   - `.gitignore`

2. **Database schema (MySQL/MariaDB, utf8mb4)** including at least:
   - `users` (role: customer/admin/staff)
   - `otp_codes`
   - `addresses`
   - `categories` (parent_id, slug, image, sort_order, is_active)
   - `products` (category_id, slug, sku, description, price_toman, sale_price_toman, stock, brand, is_active, is_featured)
   - `product_images`
   - `carts` (user_id nullable, session_id)
   - `cart_items`
   - `orders` (order_no, status, payment_method, payment_status, shipping_method, totals, recipient/address fields)
   - `order_items`
   - `payments` (gateway supports `zarinpal` and `card_transfer`, receipt_image, authority/ref_id, status, meta_json)
   - `coupons`
   - `banners`
   - `settings` (key/value_json)
   - `sms_logs`
   Use sensible primary keys, foreign keys, indexes, timestamps, and statuses.

3. **Seed data**:
   - 5 categories: عطر و ادکلن (`perfume`), مراقبت پوست (`skincare`), مراقبت مو (`haircare`), آرایش صورت (`makeup`), اکسسوری زیبایی (`accessories`)
   - ~10-15 realistic sample products (Persian names, Toman prices, stock, some discounted/featured)
   - Sample banners/settings rows (shop name Gisoo Beauty, contact placeholders, shipping rules for Ahvaz same-day/snap and nationwide post, feature flags: zarinpal off, card_transfer on, sms off)

4. **UI pages (server-rendered PHP views, real design)**:
   - Home page: header (logo/name, search, nav, cart/account), hero banner, 3D category cards, featured/new products grid, benefits strip (authentic products, fast Ahvaz delivery, secure checkout), promo banner, footer (contact/social/placeholders).
   - Category listing page: product grid + basic sort/filter UI (can be minimal but wired to data).
   - Product detail page: gallery placeholder, title, price/sale price, stock state, short/long description, add-to-cart button (UI can post/placeholder for now).
   - Shared layout for placeholder pages: cart, checkout, auth/login — simple shells that use the same layout and are clearly marked "next phase".
   - 404 page.

5. **Backend plumbing**:
   - Config loader (from `config/config.local.php` if exists, else example/defaults; never commit secrets)
   - PDO connection with safe defaults
   - Simple router supporting clean URLs
   - Base layout/view renderer
   - Helpers: `e()` escaping, Toman formatting, asset/url helpers, CSRF token helper
   - Minimal controllers/models to render the pages above from DB/seed data

6. **3D icon assets**:
   - Include a small local set of 3D-style icons for the 5 categories/benefits (free-license safe). Put them in `public/assets/icons/3d/` and document source/license in `README.md` or `docs/`.

## Business rules to encode now (even if full flow comes later)
- Payment methods: Zarinpal (disabled until merchant id configured) + card-to-card with receipt upload (enabled/available in design/schema).
- Shipping: inside Ahvaz = Snapp/courier same-day or within 24h; other cities = Post. Configurable in settings.
- SMS/OTP: feature flag off for now.

## Constraints / quality bar
- No WordPress. No Node.js server requirement in production.
- No hardcoded secrets. Provide `config/config.example.php`.
- Use PDO prepared statements everywhere DB is used.
- Escape output (`htmlspecialchars`) to prevent XSS.
- RTL must be correct on mobile and desktop.
- Keep code organized and readable.

## Acceptance criteria
- `php -S localhost:8000 -t public` runs and the home page renders without fatal errors.
- Home, category, and product pages render with real sample data.
- SQL files import cleanly into MySQL/MariaDB.
- Design clearly matches the Gisoo Beauty feminine/trendy/3D direction (not generic).
- README explains local run + DB import + deploy notes.

## Handoff (required in your final message)
- List of created/changed files
- How to run locally
- How to import DB
- Assumptions and TODOs for Phase 1
- Any known limitations
```

## معیار پذیرش برای من (PM)
وقتی کدنویس گفت «تمام شد»، من این‌ها را بررسی می‌کنم:
- اجرا بدون fatal error با `php -S localhost:8000 -t public`
- کیفیت UI (دخترپسند/ترند/۳بعدی، نه جنریک) و RTL درست
- ساختار پوشه و تمیزی کد
- schema درست (به‌خصوص orders/payments برای کارت‌به‌کارت + زرین‌پال)
- نبود راز/کانفیگ حساس در ریپو
- قابل دیپلوی بودن روی cPanel

## نکته برای شما (کارفرما)
بعد از تحویل کدنویس، فقط همین را به من بفرست:
`فاز ۰ آماده بررسی است. برنچ: <نام برنچ> / کامیت: <هش>`
(یا بگویید روی کدام برنچ پوش شده)
