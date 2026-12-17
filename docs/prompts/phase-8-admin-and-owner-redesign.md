# Phase 8 — Formal, Advanced Redesign of `/admin` and `/malek` Panels with Stronger Control

## 1. Goal & Scope
Upgrade both back-office panels — **Store Admin (`/admin/*`)** and **Owner Panel (`/malek/*`)** — from plain single-column forms into a **formal, executive, high-control management workspace** matching Gisoo Beauty's deep-plum and antique-gold brand identity, with **zero database changes** and **zero regressions** to storefront pages, security boundaries, or existing tests.

### Strict Guardrails
- **Zero database changes:** Do **not** add any migration file or edit `database/schema.sql`, `database/seed.sql`, or `database/schema-contract.json`.
- **Zero storefront edits:** Do **not** modify `public/assets/css/style.css`, `public/assets/js/app.js`, `src/views/layouts/main.php`, or any storefront page/partial/controller.
- **Admin font size preserved:** Keep `body.admin-body` (and `body.owner-body`) at `font-size: 15px` (**must remain `>= 14.5px`** — asserted by Playwright!). Do **not** add the `storefront` class to admin or owner `<body>`.
- **Strict session & CSRF separation:**
  - `/admin/*` keeps `admin_csrf_field()` / `admin_csrf_verify()`, `$_SESSION['admin_authenticated']`, and `AdminController::privateHeaders()`.
  - `/malek/*` keeps `csrf_field()` / `csrf_verify()`, `$_SESSION['owner_authenticated']`, and its `7200s` idle timeout in `public/index.php`.
  - Do **not** change `public/index.php` routing or site-lock logic (including that `/malek` site lock blocks `/admin`).
  - **Never link `/malek` from `/admin`** (keep the owner path private/unlisted).
  - Never expose credentials, password hashes, file paths, or raw config values in HTML.
- **Zero `innerHTML` / external CDNs:** Use only self-hosted `Vazirmatn` font, crisp inline SVGs, dedicated `public/assets/css/admin-panel.css`, and minimal vanilla JS `public/assets/js/admin-panel.js` (no `innerHTML`, `outerHTML`, `insertAdjacentHTML`, or `eval`).

### Critical Existing Test Contracts (Do NOT Break!)
1. `tests/browser/admin-cart-session.cjs`:
   - `form[action="/admin/login"]` with `input[name="username"]`, `input[name="password"]`, `button[type="submit"]`.
   - On `/admin`: `parseFloat(getComputedStyle(document.body).fontSize) >= 14.5`, and body text matches `/فروش فعلاً بسته است/` when sales are disabled (keep exact Persian wording!).
   - **`form[action="/admin/logout"] button[type="submit"]` (CRITICAL!):** At viewport `390×844` on `/admin`, Playwright clicks `.first().click()`. The **very first** `form[action="/admin/logout"]` in DOM order **must be visible and clickable at `390px` AND `1280px`** — place a single logout form inside the persistent top bar rendered *before* the collapsible mobile sidebar drawer (never inside a `display: none` mobile drawer as the first occurrence!).
   - On `/admin/coupons/new` & `/admin/coupons` at `390×844`: keep `.jwp-dialog` (`z-index: 9999`) above admin chrome (keep admin topbar/overlay/sidebar `z-index <= 450`), keep each coupon wrapped in **`<section class="admin-card">`** (Playwright locates `section.admin-card` containing `BROWSER-12`!), and keep `form[action$="/delete"] button` with native `confirm(...)` dialog.
   - On `/admin/products` (`h1` matches `/محصولات/`) and `/admin/categories` (`h1` matches `/دسته/`) at `390×844`: each page must have **strictly one `<h1>`** (never use `<h1>` for the sidebar/topbar brand!) and **zero page-level horizontal overflow** (`scrollWidth <= innerWidth + 1`).
   - On `/admin/categories`: keep the **`<table><tbody><tr>`** structure (Playwright queries `tbody tr` containing the category name!), inside an `overflow-x: auto` wrapper.
   - On `/admin/products/new` & `/admin/products/{id}`: keep all existing form `action`s, `input`/`select`/`textarea`/`button` `name` & `value` attributes (`inventory_version`, `category_id`, `image_action="keep"`, `image_action="delete"`, `is_active`, `stock`, variant/attribute field names), and conflict notice wording (`/تعارض ویرایش/`).
   - On `/admin/categories/{id}` & `/admin/settings`: keep all existing form `action`s, field `name`s, `value`s (`card_action="replace"`, `sales_enabled`, etc.), and submit buttons.
2. `tests/integration/phase4d-admin.php`:
   - `AdminManagement::stats($pdo)` **must** keep returning all 5 existing keys (`reviewCount`, `processingCount`, `lowStockCount`, `activeProductsCount`, `customersCount`) with their exact integer values. Keep `reviewCount` strictly for pending payment receipts (`pendingReviewsCount` for product reviews).
   - `phase4d-admin.php` requires `Checkout`, `ProductImageStorage`, `ProductImageWriteTransaction`, and `AdminManagement` standalone (without `Review` or `Order`), so all new methods in `AdminManagement` must be **self-contained SQL** with zero dependency on other model classes.
3. `src/views/owner/login.php` & `dashboard.php`:
   - Keep `form[action="/malek/login"]`, `form[action="/malek/site-lock"]`, `form[action="/malek/support"]`, `form[action="/malek/logout"]`, all existing input `id`/`name`/`value` attributes, and the exact string `owner access is not configured` when `!$configured`.

---

## 2. Backend Control & Data Additions (Zero DB Changes)

### 2A. `src/models/AdminManagement.php`
Keep `stats(PDO $pdo)` untouched. Add two small, self-contained, read-only methods (each query wrapped in `try/catch` returning safe defaults, `ONLY_FULL_GROUP_BY`-safe, positional `?` or static SQL):

1. **`dashboardInsights(PDO $pdo): array`** — returns:
   - `paidRevenueTotal` (`int`): `COALESCE(SUM(total_toman), 0)` from `orders` WHERE `payment_status = 'paid' AND status NOT IN ('cancelled','refunded')`
   - `paidRevenue30d` (`int`): same + `AND created_at >= (NOW() - INTERVAL 30 DAY)`
   - `paidOrders30d` (`int`): `COUNT(*)` for the same 30-day predicate
   - `shippedCount` (`int`): `COUNT(*)` from `orders` WHERE `status = 'shipped'`
   - `outOfStockCount` (`int`): `COUNT(*)` from `products` WHERE `is_active = 1 AND stock = 0`
   - `activeCouponsCount` (`int`): `COUNT(*)` from `coupons` WHERE `is_active = 1 AND (starts_at IS NULL OR starts_at <= NOW()) AND (ends_at IS NULL OR ends_at >= NOW())`
   - `recentOrders` (`list<array>`): latest **6** orders ordered by `o.created_at DESC, o.id DESC LIMIT 6`, selecting `o.id, o.order_no, o.recipient_name, o.total_toman, o.status, o.payment_status, o.created_at` plus:
     ```sql
     EXISTS (
         SELECT 1 FROM `payments` p
         WHERE p.`order_id` = o.`id`
           AND p.`gateway` = 'card_transfer'
           AND p.`receipt_image` IS NOT NULL
           AND p.`receipt_image` <> ''
     ) AS `has_receipt`
     ```
     *(Note: `payment_receipt_image` is **not** a column on `orders` — receipt paths live in `payments.receipt_image`!)*
   - `lowStockProducts` (`list<array>`): up to **6** active products with `stock <= 5`, ordered by `stock ASC, id DESC LIMIT 6`, selecting `id, name, sku, stock, price_toman, sale_price_toman`.

2. **`orderFilterCounts(PDO $pdo): array`** — single `GROUP BY status, payment_status` query returning exact counts matching `Order::pageForAdmin()` for all 7 keys (`all`, `review`, `awaiting_payment`, `processing`, `shipped`, `completed`, `cancelled`):
   - `all`: sum of all rows
   - `review`: `status === 'awaiting_payment' && payment_status === 'pending'`
   - `awaiting_payment`: `status === 'awaiting_payment' && in_array($payment, ['unpaid', 'rejected'], true)`
   - `processing`, `shipped`, `completed`: matching `status`
   - `cancelled`: `in_array($status, ['cancelled', 'refunded'], true)`

### 2B. `src/controllers/AdminController.php`
1. **`renderPage(string $page, array $data, int $status = 200): void`:**
   - Pass `$adminPage = $page` and `$useShell = !in_array($page, ['login', 'unavailable'], true)`.
   - Only when `$useShell === true` (never query DB on `login` or `unavailable`!):
     - Compute `$salesEnabled` (via `Checkout::salesEnabled()`, wrapped in `try/catch`).
     - Compute `$navBadges = ['review' => 0, 'reviews' => 0, 'low_stock' => 0]` (reusing `AdminManagement::stats($pdo)` + `Review::pendingCount($pdo)` inside `try/catch` so there are no duplicate queries when on `dashboard`!).
     - Compute `$currentJalaliDate = fa_date(gmdate('Y-m-d\TH:i:s\Z'), true)`.
     - On `$page === 'dashboard'`, also pass `'insights' => AdminManagement::dashboardInsights($pdo)` (with safe defaults when DB is unavailable).
2. **`orders()`:** pass `'filterCounts' => $pdo ? AdminManagement::orderFilterCounts($pdo) : []` (inside `try/catch` returning zeros on failure) to `orders-list`.
3. **`products()`:**
   - Support concise status/inventory filter via `$_GET['filter']` (`all`, `low_stock`, `out_of_stock`, `inactive`), **while keeping legacy `?low_stock=1` working identically** as an alias for `low_stock`!
   - Include `p.sale_price_toman` in the `SELECT` so discounted prices show clearly in the table.
   - Pass `'productFilter' => $filter` and `'total' => $total` (keep `'lowStock' => $filter === 'low_stock'` for compatibility).

### 2C. `src/controllers/OwnerController.php`
1. In `renderOwnerPage()`: emit the same private security headers as `/admin` (`Cache-Control: private, no-store, max-age=0`, `Pragma: no-cache`, `X-Robots-Tag: noindex, nofollow`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: same-origin`).
2. Add a private helper `systemSnapshot(): array` and pass `'snapshot' => $this->systemSnapshot()` + `'ownerUsername' => (string) ($_SESSION['owner_username'] ?? 'مالک')` in **both** `dashboard()` and the `422` re-render inside `updateSupport()`:
   - `dbConnected` (`bool`), `salesEnabled` (`bool`), `activeProducts` (`?int`), `pendingOrders` (`?int`), `adminConfigured` (`bool` — check `config('admin.username')` and `password_get_info(config('admin.password_hash'))['algoName'] !== 'unknown'`; **boolean only, never expose values!**), `serverTime` (`fa_datetime(gmdate('Y-m-d\TH:i:s\Z'), true, true)`).

---

## 3. Shared Executive Design System — `public/assets/css/admin-panel.css` & `public/assets/js/admin-panel.js`

### 3A. Visual Identity (`public/assets/css/admin-panel.css`)
Replace the inline `<style>` blocks in `layouts/admin.php`, `owner/login.php`, and `owner/dashboard.php` with `public/assets/css/admin-panel.css` (loaded right after `style.css` via `asset()` so `Vazirmatn` and `.review-badge` / `.variant-label-pill` stay available and cache-busted).
- **Formal palette (distinct from the playful storefront, anchored to Gisoo's deep plum + gold):**
  - Canvas: `#F4F2F7`
  - Admin sidebar (dark executive plum-charcoal): `#1F132B`, divider `#302042`, muted text `#C9BDD8`, active item `#35224A` with `#FFFFFF` text and a `3px` gold inline-start indicator (`#D9A46A`).
  - Owner panel (`body.owner-body`): deeper obsidian-plum `#16121D` header/accents with antique gold `#D9A46A` (so `/malek` is visually unmistakable from `/admin`).
  - Cards: `#FFFFFF`, `1px solid #E2DCE9`, `border-radius: 14px`, crisp subtle shadow `0 1px 3px rgba(24,16,36,.05), 0 6px 18px rgba(24,16,36,.03)`.
  - Primary button: `#5B308F` (hover `#472173`, text `#FFFFFF`).
  - Quiet/secondary button: `#F2EEF7`, text `#3D2459`, `1px solid #DDD4E8` (hover `#E7DFF1`).
  - Danger button (`.admin-button--danger`): `#FDF2F2`, text `#A32929`, `1px solid #F2CACA` (hover `#FBE3E3`).
  - Semantic badges (`.admin-badge--success`, `--warning`, `--danger`, `--info`, `--neutral`, `--plum`) with crisp pill shape, small status dot, and WCAG AA+ contrast (`>= 4.5:1`):
    - success `#E8F6EE` / `#16653B`, warning `#FFF4DE` / `#8A4B00`, danger `#FDECEC` / `#9E2A2A`, info `#EAF2FF` / `#1D4ED8`, neutral `#F1EFF5` / `#52495E`, plum `#F2ECF8` / `#4E2278`.
- **Typography & layout:**
  - `body.admin-body, body.owner-body { font-size: 15px; line-height: 1.75; background: #F4F2F7; color: #1F1826; overflow-x: hidden; }`
  - `font-variant-numeric: tabular-nums;` on KPI numbers, prices, stock, dates, and table numbers.
  - Widen `.admin-wrap` inside `.panel-shell` to `width: min(1220px, calc(100% - 32px));` (`calc(100% - 20px)` on `< 560px`).
  - Desktop (`>= 960px`): fixed `256px` RTL-start sidebar (`inset-block: 0; inset-inline-start: 0; width: 256px; z-index: 400;`), `.panel-shell` gets `padding-inline-start: 256px;`.
  - Mobile (`< 960px`): under `html.has-panel-js`, `.panel-sidebar` is `display: none;` until `.is-open` (`display: flex; flex-direction: column; position: fixed; inset-block: 0; inset-inline-start: 0; width: min(280px, 86vw); z-index: 400;`), `.panel-overlay` at `z-index: 390` (with `[hidden] { display: none; }`), `body.panel-menu-open { overflow: hidden; }`. Without `html.has-panel-js`, hide `.panel-menu-btn` and show `.panel-sidebar` inline above `<main>` so navigation still works without JS.
  - Sticky `.panel-topbar` (`position: sticky; top: 0; z-index: 300; background: rgba(255,255,255,.94); backdrop-filter: blur(8px); border-bottom: 1px solid #E2DCE9;`).
  - Reusable components: `.admin-kpi-grid` (2 cols mobile, 4 cols desktop), `.admin-kpi`, `.admin-two-col` (1 col mobile, 2 cols `>= 1024px`), `.admin-detail-grid` (`minmax(0, 1.35fr) minmax(300px, 1fr)` on `>= 1024px`), `.admin-table-wrap` (`overflow-x: auto; border: 1px solid #E2DCE9; border-radius: 12px;`), `.admin-table` (hover rows, `#F6F3FA` header), `.admin-tabs`, `.admin-search-row`, `.admin-meta-grid`, `.admin-alert-strip`, `.admin-gallery-grid`, `.admin-variant-row`, `.admin-accordion` (`details`), `.admin-attr-list`, `.panel-auth` (centered executive login/unavailable shell).
  - Compact `@media print` rules hiding `.panel-topbar`, `.panel-sidebar`, `.panel-overlay`, `.admin-no-print`, and forms so printing an order invoice from `/admin/orders/{id}` is clean.
  - Keep `min-width: 0` and `overflow-wrap: anywhere` on flex/grid containers and cards; zero page-level horizontal overflow at `360px`, `390px`, `768px`, `1280px`.

### 3B. Minimal Vanilla JS (`public/assets/js/admin-panel.js` — zero `innerHTML`!)
- Add `document.documentElement.classList.add('has-panel-js')`.
- Mobile sidebar drawer: toggle `.is-open`, `#panelOverlay` `hidden`, `body.panel-menu-open`, `aria-expanded`, `role="dialog"` / `aria-modal="true"` on `< 960px`; close on `[data-panel-menu-close]`, `#panelOverlay`, `Escape` (restore focus to `[data-panel-menu-open]` **only** when `wasOpen === true`), and `matchMedia('(min-width: 960px)')` change listener.
- Copy buttons (`[data-copy-text]`): call `navigator.clipboard?.writeText(...)` and temporarily update `textContent` to `کپی شد ✓` for 1.8s (guard against overlapping clicks).
- Print buttons (`[data-print-page]`): call `window.print()`.
- Owner lock-message live preview: if `#site-lock-message` and `[data-lock-preview]` exist, sync `textContent` on `input` (fallback to default maintenance message when empty).

---

## 4. Layout & View Updates

### 4A. `src/views/layouts/admin.php`
- Remove inline `<style>`; load `style.css`, `admin-panel.css`, `jalali-wheel-picker.css`, `jalali-wheel-picker.js`, `admin-panel.js`.
- Add `class="admin-body<?= $useShell ? '' : ' admin-body--auth' ?>"` on `<body>`.
- When `!$useShell` (`login`, `unavailable`): render `<main class="panel-auth"><?php require $file; ?></main>`.
- When `$useShell`:
  - Wrap in `<div class="panel-shell">`.
  - **1st in DOM — `<header class="panel-topbar">`:**
    - Mobile drawer button `[data-panel-menu-open]` (hidden on `>= 960px`).
    - Compact brand text (`<span>` — **not** `<h1>`!) + live sales status badge (`فروش فعال` / `فروش بسته`) + Jalali date (hidden on `< 640px`).
    - Quick link `مشاهده سایت` (`/` `target="_blank" rel="noopener"`).
    - **Single visible `form[action="/admin/logout"]`** with `admin_csrf_field()` and `<button type="submit">` (`خروج امن` — stays visible & clickable at `390px`!).
  - **2nd in DOM — `<div class="panel-overlay" id="panelOverlay" hidden></div>` + `<aside class="panel-sidebar" id="panelSidebar" aria-label="ناوبری پنل مدیریت">`:**
    - Header: `Gisoo` / `BEAUTY · مدیریت فروشگاه` + mobile close `×` `[data-panel-menu-close]`.
    - Grouped nav with inline SVG icons, active route state (`is-active` + `aria-current="page"`), and live count badges (when `> 0`):
      - **نمای کلی:** `داشبورد` (`/admin`)
      - **فروش و مشتریان:** `سفارش‌ها` (`/admin/orders`, badge `$navBadges['review']`), `مشتریان` (`/admin/users`), `دیدگاه‌ها` (`/admin/reviews`, badge `$navBadges['reviews']`)
      - **کاتالوگ و فروشگاه:** `محصولات و انبار` (`/admin/products`, badge `$navBadges['low_stock']`), `دسته‌بندی‌ها` (`/admin/categories`), `کدهای تخفیف` (`/admin/coupons`), `صفحه اصلی` (`/admin/homepage`)
      - **پیکربندی:** `تنظیمات پرداخت و ارسال` (`/admin/settings`)
    - Footer: `مشاهده فروشگاه` link + subtle `نشست امن و مستقل`. (**No link to `/malek`!**)
  - **3rd in DOM — `<main class="admin-wrap"><?php require $file; ?></main>`**.

### 4B. Admin Views (`src/views/admin/*.php`)
- **`dashboard.php`:**
  - Header (`<h1>پنل مدیریت</h1>`, quick action buttons: `افزودن محصول`, `تنظیمات فروش`; remove duplicate logout form since it is in `.panel-topbar`).
  - Store-control banner showing exact text **`فروش فعال است`** or **`فروش فعلاً بسته است`** + quick link to `/admin/settings` and `مدیریت سفارش‌ها`.
  - **Priority attention strip** listing any non-zero actionable queues (رسیدهای منتظر بررسی، دیدگاه‌های منتظر تأیید، سفارش‌های در حال آماده‌سازی، کالاهای ناموجود) with direct links — or a calm green summary when all are zero.
  - **KPI grid (8 clickable/informative tiles):** منتظر بررسی رسید (`$reviewCount`), در حال آماده‌سازی (`$processingCount`), دیدگاه‌های منتظر تأیید (`$pendingReviewsCount`), کم‌موجودی (`$lowStockCount` + `$outOfStockCount` ناموجود), فروش ۳۰ روز اخیر (`toman($paidRevenue30d)` + `$paidOrders30d` سفارش), کل فروش تاییدشده (`toman($paidRevenueTotal)`), محصولات فعال (`$activeProductsCount`), مشتریان (`$customersCount`).
  - **Two-column operational panel (`.admin-two-col`):**
    1. `آخرین سفارش‌ها` (table/rows from `$insights['recentOrders']` with order_no, recipient, amount, colored status badge, receipt pill, Jalali date, `مشاهده` link + header link `همه سفارش‌ها`).
    2. `هشدار انبار` (rows from `$insights['lowStockProducts']` with name, SKU, stock badge — red `ناموجود` for 0, amber for 1–5 — and `ویرایش` link + header link `همه کم‌موجودی‌ها`).
- **`catalog-list.php`:**
  - Keep `<h1>` (`محصولات` / `دسته‌ها`) and **`<table><tbody><tr>`** inside `.admin-table-wrap > table.admin-table`.
  - For products: styled `.admin-tabs` (`همه`, `کم‌موجودی`, `ناموجود`, `غیرفعال`), compact inline `.admin-search-row`, show total count, display discounted `sale_price_toman` (when valid `0 < sale < price`) alongside original price, colored badges for stock (`0` danger `ناموجود`, `1..5` warning, `>5` neutral/success) and active status, small `ویژه` pill, and preserve `$productFilter` in pagination links.
  - For categories: same formal table + colored active/inactive badges.
- **`orders-list.php`:**
  - `.admin-tabs` showing live counts from `$filterCounts` (e.g. `منتظر بررسی رسید (۳)`), crisp `.admin-search-row`, structured order cards with colored status & payment badges, receipt indicator badge, `tabular-nums` total, and clean pagination.
- **`order-detail.php`:**
  - Header with `<h1>جزئیات سفارش …</h1>`, `چاپ فاکتور` button (`data-print-page`, `.admin-no-print`), and `بازگشت به سفارش‌ها`.
  - `.admin-detail-grid`: main column with 4-cell status meta strip, receiver/shipping details (with compact `data-copy-text` buttons for full address & postal code when present), items rendered in `.admin-table` (preserving `.variant-label-pill`), and structured totals box; side column with `پرداخت و رسید` (danger-styled `رد رسید`) and `تغییر وضعیت سفارش`.
- **`reviews-list.php`:**
  - `.admin-tabs` with counts, refined card header with visual `★`/`☆` stars (`#D99B26`), colored status badge + existing `.review-badge--buyer` / `--nonbuyer`, style the reject `admin_note` input with `.admin-input`, and use `.admin-button--danger` for `حذف` (keeping `confirm()`).
- **`users-list.php`:**
  - Add `.admin-brand` eyebrow, inline `.admin-search-row`, colored active/inactive badge, structured meta row, and `.admin-button--danger` when deactivating (with `confirm()` on deactivation).
- **`coupons-list.php`:**
  - **Keep `<section class="admin-card">` for each coupon** and `onsubmit="return confirm('کد تخفیف حذف شود؟')"`! Upgrade layout with code badge + colored status pill + 4-cell `.admin-meta-grid` + `.admin-button--danger` for `حذف`.
- **`homepage.php`:**
  - Add `.admin-brand` eyebrow; **fix notice class from `admin-alert` to `admin-notice`** (green) since `homepage.php` only receives success messages. Style `.admin-tabs`, responsive 2-column grid for cards on desktop, colored status badges, and `.admin-button--danger` for `حذف`.
- **`product-form.php`, `category-form.php`, `coupon-form.php`, `homepage-*-form.php`, `settings.php`:**
  - Preserve **every** existing form field `name`, `value`, `action`, and CSRF field!
  - In `product-form.php`: pair SKU/Brand in `.admin-grid`, style `.admin-gallery-grid`, `.admin-variant-row` (with colored status badges and `.admin-accordion` on `<details>`), and `.admin-attr-list`; use `.admin-button--danger` on delete buttons (keeping `confirm()`).
  - In `settings.php`: show colored card-configuration and sales badges, clean `.admin-nav` button styles, and remove the duplicate bottom logout card (logout is always in `.panel-topbar`).
  - In `login.php` & `unavailable.php`: wrap in formal `.panel-auth__card` (removing inline styles) with `Gisoo BEAUTY` executive brand mark and subtle security note.

### 4C. Owner Panel Views (`src/views/owner/login.php` & `src/views/owner/dashboard.php`)
- Both use `body.owner-body` (`font-size: 15px`), load `style.css` + `admin-panel.css` (and `admin-panel.js` on `dashboard.php`), and remove inline `<style>`.
- **`owner/login.php`:** executive obsidian-plum + gold auth card, keeping exact `form[action="/malek/login"]`, `csrf_field()`, `input[name="username"]`, `input[name="password"]`, and exact text `owner access is not configured` when `!$configured`.
- **`owner/dashboard.php`:**
  - Dark-plum sticky `.owner-topbar` with `Gisoo BEAUTY · پنل مالک`, prominent status badge (`فروشگاه در دسترس است` / `قفل سایت فعال است`), `مشاهده سایت` link, and `form[action="/malek/logout"]` `خروج امن` (`csrf_field()`).
  - **System snapshot KPI strip (4 tiles):** وضعیت سایت (باز/قفل), وضعیت فروش (فعال/بسته), اتصال دیتابیس (متصل/قطع + تعداد محصولات فعال), رسیدهای منتظر بررسی + زمان تهران.
  - **`.admin-two-col`:**
    1. **قفل موقت فروشگاه** (`form[action="/malek/site-lock"]`, `csrf_field()`): colored top accent border, prominent checkbox row (`#site-lock-enabled`), textarea (`#site-lock-message`), clear warning that enabling the lock also blocks `/admin`, and a subtle live preview box (`[data-lock-preview]`).
    2. **پشتیبانی و شبکه‌های اجتماعی** (`form[action="/malek/support"]`, `csrf_field()`): preserve exact `id`/`name` fields (`support_phone`, `support_whatsapp`, `support_instagram_url`, `support_fab_enabled`), show compact `ثبت‌شده` / `خالی` status badge next to each channel, and `.admin-alert` for `$supportError`.
  - **امنیت نشست و دسترسی‌ها** card: signed-in owner username, `۲ ساعت عدم فعالیت` session note, isolation note (independent from `/admin` and customers), `پنل مدیریت: پیکربندی‌شده / پیکربندی‌نشده` badge, and a link to `/admin` (with subtle note when site lock is active that `/admin` is blocked until unlocked).

---

## 5. Integration Test & Verification
1. Add **`tests/integration/phase8-admin-owner.php`** (same disposable MySQL pattern as `phase7a`/`phase7b`: `PHASE4A_TEST_ALLOW_DESTRUCTIVE === 'YES'`, `PHASE4B_MYSQL_DSN`, `PDO::ATTR_EMULATE_PREPARES => false`, `SET SESSION sql_mode='ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'`, temp DB `gisoo_phase8_test_*` from `database/schema.sql`, dropped in `finally`) and add one line `run_test tests/integration/phase8-admin-owner.php` to **`.github/workflows/phase4a-tests.yml`**.
   - Verify `AdminManagement::stats($pdo)` returns exact 5 keys unchanged.
   - Verify `AdminManagement::dashboardInsights($pdo)`:
     - `paidRevenueTotal` excludes `cancelled`, `refunded`, `unpaid`, `pending`, `rejected`.
     - `paidRevenue30d` & `paidOrders30d` exclude paid orders older than 30 days.
     - `outOfStockCount` counts only active `stock = 0` products; `shippedCount` counts only `shipped`.
     - `activeCouponsCount` excludes inactive, future, and expired coupons.
     - `recentOrders` capped at 6, newest first, and `has_receipt` accurately reflects `payments.receipt_image` (`gateway = 'card_transfer'`).
     - `lowStockProducts` capped at 6, active `stock <= 5` only, ordered `stock ASC, id DESC`.
   - Verify `AdminManagement::orderFilterCounts($pdo)` returns exact counts across all 7 filter keys (including `rejected` under `awaiting_payment` and `refunded` under `cancelled`).
2. **Checklist before opening PR:**
   - [ ] Zero DB migration or `database/schema.sql` edits; zero storefront CSS/JS/view edits.
   - [ ] `php -l` passes on all new/modified PHP files; `node --check public/assets/js/admin-panel.js` passes; zero `innerHTML` added; `/admin` contains zero links/references to `/malek`.
   - [ ] Check `/admin/login`, `/admin`, `/admin/products`, `/admin/categories`, `/admin/orders`, `/admin/coupons`, `/admin/reviews`, `/admin/users`, `/admin/homepage`, `/admin/settings`, `/malek/login`, and `/malek` at **`390px` and `1280px`**: zero page-level horizontal overflow, `body` font-size `>= 14.5px`, first logout button visible at `390px`, sidebar drawer opens/closes cleanly (`×`, overlay, `Escape`), and `/malek` sends private security headers.
   - [ ] **`Phase 4A verification` (`phase4a`) CI is green** — all `phase4a`–`phase8` integration tests AND Playwright `admin-cart-session.cjs`!
