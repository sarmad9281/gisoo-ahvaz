# Phase 7B — Advanced Catalog Filters & Removable Chips (`/products` & `/category/{slug}`)

## 1. Goal & Scope
Add fast, clean, bookmarkable **advanced catalog filtering** on the two existing storefront listing pages — **`/products`** (`ProductController::index`) and **`/category/{slug}`** (`CategoryController::show`) — with **zero database changes**:
1. **Filter controls** (driven by real active catalog data only):
   - **Availability:** `فقط کالاهای موجود` (`in_stock=1`)
   - **Discounts:** `فقط کالاهای تخفیف‌دار` (`on_sale=1`)
   - **Category** *(shown on `/products` only; ignored on `/category/{slug}`)*: multi-select checkboxes (`category[]`) with active product counts
   - **Brand:** multi-select checkboxes (`brand[]`) with active product counts
   - **Price range (Toman):** `min_price` & `max_price` numeric inputs (accepting Persian/Arabic-Indic & Latin digits + commas), with min/max scope hints
   - **Product attributes (`product_attributes`):** dynamically grouped multi-select checkboxes (`attr[<name>][]=<value>`, e.g. `جنسیت`, `رایحه`, `حجم`, `نوع پوست`, `پوشش‌دهی`) with `COUNT(DISTINCT p.id)` counts
2. **Removable active filter chips:** whenever at least one filter is active, render a clean row of soft-lilac pill chips (`برند: شنل ×`, `جنسیت: زنانه ×`, `قیمت: ۵۰۰٬۰۰۰ تا ۱٬۵۰۰٬۰۰۰ تومان ×`, `فقط موجود ×`, …) + a `پاک کردن همه` link. Clicking a chip's `×` removes **only** that filter while preserving all other filters and the current `sort`.
3. **Responsive UX matching the approved editorial design (`gisoo-catalog.png`):**
   - **Mobile (`< 900px`):** compact 2-column toolbar with `فیلترها` button (sliders icon + active count badge) on the RTL start and `مرتب‌سازی` dropdown on the RTL end; tapping `فیلترها` opens a clean slide-over drawer (sticky header, scrollable body, sticky footer with `اعمال فیلتر` & `پاک کردن همه`) positioned above the sticky header, mobile bottom nav, and support FAB.
   - **Desktop (`>= 900px`):** persistent sticky sidebar (`260px`) on the RTL start beside the product grid (3 columns inside `.catalog-main` so cards stay spacious with inline `+ ۱ −` steppers).
   - **Progressive enhancement:** works with standard `GET` form submission even if JavaScript is disabled.
4. **Zero database changes & strict preservation:**
   - Do **not** add any migration file or edit `database/schema.sql`, `database/seed.sql`, or `database/schema-contract.json`.
   - Do **not** modify `.announcement-bar` (stays gold), `.site-header`, `.desktop-nav`, `.catalog-search`, `.bottom-nav--glassy`, `.support-fab`, `HomeController`, `home.php`, `product-card.php` buy button / `+ ۱ −` stepper, `cart.php`, `checkout.php`, `/admin/*`, or `/malek/*`.
   - Keep `Product::allActive()` and `Product::byCategory()` signatures and behavior unchanged.
   - Keep `body.storefront` font-size `<= 14.5px` and admin `>= 14.5px`.
   - Keep `Review::primeSummaries()` and `ProductVariant::primeCardSummaries()` primed on the returned `$products` in both controllers (zero N+1).

---

## 2. Model — `src/models/CatalogFilter.php`
Create **`src/models/CatalogFilter.php`** and register it with `require_once $basePath . '/src/models/CatalogFilter.php';` in **`src/bootstrap.php`** (right after `ProductVariant.php`).
- Keep `Product.php` untouched (so legacy tests that `require src/models/Product.php` standalone are unaffected).
- Guard `mb_strlen` / `mb_substr` with `function_exists(...)` and a `preg_match_all('/./us', ...)` fallback (do not assume `mbstring` is loaded).
- Use **positional `?` placeholders only** in all SQL queries (the repo uses `PDO::ATTR_EMULATE_PREPARES => false`, so never reuse a named parameter).
- Ensure every `GROUP BY` query obeys MySQL 5.7 **`ONLY_FULL_GROUP_BY`** (every non-aggregated column in `SELECT` appears in `GROUP BY`; avoid aliasing `TRIM(p.brand)` as `brand` — use `brand_name` so `ORDER BY` is never ambiguous).
- Guard calls to `fa_num()` and `final_price()` with `function_exists(...)` fallbacks so `CatalogFilter.php` can be tested standalone without `src/helpers.php`.

### 2A. Effective Price SQL Expression
Match `final_price()` in `src/helpers.php` verbatim:
```sql
CASE
    WHEN p.sale_price_toman IS NOT NULL
         AND p.sale_price_toman > 0
         AND p.sale_price_toman < p.price_toman
    THEN p.sale_price_toman
    ELSE p.price_toman
END
```
Reuse this expression for `min_price`, `max_price`, facet min/max price, and `cheapest` / `expensive` sorting so filtered results and sort order always agree with card prices (and ignore invalid `sale_price_toman >= price_toman` rows).

### 2B. Parsing & Sanitization — `CatalogFilter::parse(array $query, bool $allowCategory = true): array`
Return a normalized state array:
```php
[
    'sort'       => 'newest', // newest | popular | cheapest | expensive
    'categories' => [],       // list<string> (active slugs; always [] when !$allowCategory)
    'brands'     => [],       // list<string>
    'min_price'  => null,     // ?int (0..999_999_999_999)
    'max_price'  => null,     // ?int (0..999_999_999_999)
    'in_stock'   => false,    // bool
    'on_sale'    => false,    // bool
    'attributes' => [],       // array<string, list<string>> (name => values)
    'has_active' => false,    // bool (true if ANY filter above is active; sort does NOT count!)
]
```
Validation rules (must never emit PHP warnings/notices on malformed query strings like `brand[0][]=x`, `min_price[]=1`, or invalid UTF-8):
- `sort`: accept only string in `['newest', 'popular', 'cheapest', 'expensive']`; otherwise `'newest'`.
- Helper for safe UTF-8 text: must satisfy `is_string($v)`, `preg_match('//u', $v) === 1`, strip/reject ASCII control chars (`/[\x00-\x1F\x7F]/`), `trim()`, and check UTF-8 character length within `[1, $maxLen]`.
- `category` (only when `$allowCategory === true`; accept both single string `?category=perfume` and array `?category[]=perfume`): validate length `1..180`, deduplicate, cap at **20** items.
- `brand` (accept single string or array): validate length `1..160`, deduplicate, cap at **30** items.
- `min_price`, `max_price`: accept only scalar (`is_string` or `is_int`). Convert Persian (`۰-۹`) and Arabic-Indic (`٠-٩`) digits to ASCII `0-9`, strip spaces, `,`, `٬`, and `_`. Must match `/\A[0-9]+\z/` and validate as integer in `0..999_999_999_999`; otherwise `null`. If both are non-null and `min_price > max_price`, **swap them**.
- `in_stock`, `on_sale`: `true` strictly when the raw value is `'1'` or `1`; otherwise `false`.
- `attr`: must be an `array`. Iterate `$name => $rawValues` (accept single string or array for `$rawValues`):
  - Validate `$name` (length `1..120`) and each value (length `1..255`).
  - Deduplicate values per attribute name; preserve multi-word Persian names and ZWNJ (e.g. `نوع پوست`, `پوشش‌دهی`).
  - Cap at **15** distinct attribute names, **25** values per attribute name, and **60** total attribute values across all groups (to prevent query-string DoS).
- `has_active`: `true` iff `categories !== [] || brands !== [] || min_price !== null || max_price !== null || in_stock || on_sale || attributes !== []`.

### 2C. Facets & Query — `CatalogFilter::search(?int $categoryId, array $state): array`
Returns:
```php
[
    'products'   => [...], // same column shape as Product::allActive() / Product::byCategory()
    'base_total' => 0,     // total active products in scope BEFORE user filters
    'facets'     => [
        'price'      => ['min' => null, 'max' => null], // ?int
        'categories' => [], // list<array{slug:string, name:string, count:int}> (only when $categoryId === null)
        'brands'     => [], // list<array{value:string, count:int}>
        'attributes' => [], // list<array{name:string, values:list<array{value:string, count:int}>}>
    ],
]
```
**Base scope** (never leak inactive products or inactive categories into results OR facets!):
- `p.is_active = 1 AND c.is_active = 1`
- If `$categoryId !== null`: `AND p.category_id = ?` (matches existing `Product::byCategory()` semantics).

**4 fixed facet queries (zero N+1; computed from base scope so sibling options stay visible while selecting):**
1. **Base count & price range:**
   `SELECT COUNT(*) AS total, MIN(<eff>) AS min_price, MAX(<eff>) AS max_price FROM products p JOIN categories c ON c.id = p.category_id WHERE <base>`
2. **Categories** *(only when `$categoryId === null`)*:
   `SELECT c.slug, c.name, COUNT(*) AS product_count FROM products p JOIN categories c ON c.id = p.category_id WHERE p.is_active = 1 AND c.is_active = 1 GROUP BY c.id, c.slug, c.name, c.sort_order ORDER BY c.sort_order ASC, c.id ASC`
3. **Brands:**
   `SELECT TRIM(p.brand) AS brand_name, COUNT(*) AS product_count FROM products p JOIN categories c ON c.id = p.category_id WHERE <base> AND p.brand IS NOT NULL AND TRIM(p.brand) <> '' GROUP BY TRIM(p.brand) ORDER BY product_count DESC, brand_name ASC LIMIT 100`
4. **Attributes:**
   `SELECT pa.name, pa.value, COUNT(DISTINCT p.id) AS product_count FROM product_attributes pa JOIN products p ON p.id = pa.product_id JOIN categories c ON c.id = p.category_id WHERE <base> AND TRIM(pa.name) <> '' AND TRIM(pa.value) <> '' GROUP BY pa.name, pa.value ORDER BY pa.name ASC, product_count DESC, pa.value ASC LIMIT 1000`
   - Group rows in PHP by `name`, capping at **20** attribute groups and **40** values per group.

**Filtered products query (AND across dimensions, OR within each multi-select dimension):**
- Select the exact same columns as `Product::COLUMNS` (`p.*, c.slug AS category_slug, c.name AS category_name` + first `product_images.path` ordered by `sort_order ASC, id ASC` as `image`).
- Apply base scope, then append:
  - `categories` (when `$categoryId === null` and non-empty): `AND c.slug IN (?, ...)`
  - `brands` (when non-empty): `AND TRIM(COALESCE(p.brand, '')) IN (?, ...)`
  - `min_price !== null`: `AND (<eff>) >= ?`
  - `max_price !== null`: `AND (<eff>) <= ?`
  - `in_stock`: `AND p.stock > 0`
  - `on_sale`: `AND p.sale_price_toman IS NOT NULL AND p.sale_price_toman > 0 AND p.sale_price_toman < p.price_toman`
  - For **each** `$attrName => $attrValues` in `attributes`:
    ```sql
    AND EXISTS (
        SELECT 1 FROM `product_attributes` pa
        WHERE pa.product_id = p.id
          AND pa.name = ?
          AND pa.value IN (?, ...)
    )
    ```
    *(Using `EXISTS` prevents duplicate product rows without needing `DISTINCT` or `GROUP BY p.id`, and uses `idx_product_attributes_name_value`!)*
- `ORDER BY`:
  - `cheapest` → `(<eff>) ASC, p.id DESC`
  - `expensive` → `(<eff>) DESC, p.id DESC`
  - `popular` → `p.is_featured DESC, p.created_at DESC, p.id DESC`
  - `newest` (default) → `p.created_at DESC, p.id DESC`

**No-DB fallback (`Database::connection() === null`):**
- Filter `SampleData::products()` (if `class_exists('SampleData')`, else `[]`) in PHP using the exact same rules (active products, optional `$categoryId`, `categories`, `brands`, `min_price`, `max_price` via `final_price`, `in_stock`, `on_sale`, `sort`; if `$state['attributes'] !== []`, return `[]` since sample data has no attributes). Compute `base_total`, `price`, `categories`, and `brands` facets from the active sample scope, and `attributes => []`.

### 2D. URL, Chip & Hidden-Input Helpers
- `CatalogFilter::buildUrl(string $basePath, array $state): string` — builds a relative path (caller wraps in `url(...)` inside views) using `http_build_query($params, '', '&', PHP_QUERY_RFC3986)`. Omit default/empty values (`sort === 'newest'`, `false`, `null`, `[]`) so removing the last filter returns the clean `$basePath` without a trailing `?`.
- `CatalogFilter::clearUrl(string $basePath, array $state): string` — clears all filters while preserving non-default `sort`.
- `CatalogFilter::activeChips(string $basePath, array $state, array $facets): array` — returns `list<array{label:string, remove_url:string, remove_aria:string}>`:
  - Category: `دسته: <name>` (look up friendly name in `$facets['categories']`, fall back to slug); removes only that slug.
  - Brand: `برند: <brand>`; removes only that brand (note: even an unknown `?brand=foo` with 0 results **must** appear as a chip so the user can see and remove it!).
  - Price (single combined chip when either bound is set):
    - Both: `قیمت: <min> تا <max> تومان`
    - Min only: `قیمت: از <min> تومان`
    - Max only: `قیمت: تا <max> تومان`
    - *(Format integers with thousands separator & Persian digits; removing clears both `min_price` and `max_price`.)*
  - In stock: `فقط موجود`
  - On sale: `فقط تخفیف‌دار`
  - Attributes: `<name>: <value>` for each selected `(name, value)`; removes only that single value (keeping sibling values of the same attribute and all other filters).
  - Every `remove_url` preserves `sort` and all other active filters.
- `CatalogFilter::hiddenInputs(array $state, array $exclude = []): array` — returns `list<array{name:string, value:string}>` (data only — **never** raw HTML; views escape with `e()`) so `form.toolbar__sort` preserves all active filters (`exclude: ['sort']`) and the filter form preserves non-default `sort`.

---

## 3. Controllers — `ProductController` & `CategoryController`
1. **`src/controllers/ProductController.php` (`index()`):**
   - `$basePath = '/products';`
   - `$filterState = CatalogFilter::parse($_GET, true);`
   - `$result = CatalogFilter::search(null, $filterState);`
   - Keep `Review::primeSummaries(...)` and `ProductVariant::primeCardSummaries(...)` on `$result['products']`.
   - Pass `products`, `sort` (`$filterState['sort']`), `filterState`, `filterFacets` (`$result['facets']`), `baseTotal` (`$result['base_total']`), `activeChips` (`CatalogFilter::activeChips($basePath, $filterState, $result['facets'])`), `clearFilterUrl` (`CatalogFilter::clearUrl($basePath, $filterState)`), `filterBasePath` (`$basePath`), and `metaRobots` (`($filterState['has_active'] || $filterState['sort'] !== 'newest') ? 'noindex, follow' : null`). Keep `canonicalUrl => url('/products')`.
2. **`src/controllers/CategoryController.php` (`show(string $slug)`):**
   - `$basePath = '/category/' . rawurlencode((string) $category['slug']);`
   - `$filterState = CatalogFilter::parse($_GET, false);`
   - `$result = CatalogFilter::search((int) $category['id'], $filterState);`
   - Prime `Review` and `ProductVariant` summaries on `$result['products']`.
   - Pass the same filter view variables + `metaRobots` (`noindex, follow` when filtered or non-default sort). Keep `canonicalUrl => url('/category/' . $slug)`.

---

## 4. Views & Shared Partials
Create **`src/views/partials/catalog-filters.php`** (shared by both `category.php` and `products.php` — no duplicated markup) and optionally **`src/views/partials/catalog-chips.php`** (or render chips cleanly in both pages from the same helper partial):
1. **When to show the filter sidebar/drawer:** render when `$baseTotal > 0 || !empty($filterState['has_active'])` (`$showFilters`). If a category is genuinely empty and unfiltered, do not render an empty sidebar.
2. **Filter form (`method="get"`, `action="<?= e(url($filterBasePath)) ?>"`, `data-catalog-filter-form`):**
   - Include hidden `sort` input when `$sort !== 'newest'`.
   - **Mobile drawer header** (`.catalog-filters__head`, hidden on desktop via CSS; or compact `فیلترها` + close `×` button `[data-filter-close]` with `aria-label="بستن فیلترها"`). On desktop, show a subtle `فیلترها` heading + `پاک کردن همه` link (when `activeChips !== []`).
   - **Scrollable body (`.catalog-filters__body`):**
     - Quick toggles (always visible at top): checkboxes for `in_stock` (`1`) `فقط کالاهای موجود` and `on_sale` (`1`) `فقط کالاهای تخفیف‌دار`.
     - Collapsible `<details class="filter-group">` sections (native HTML, zero JS needed):
       - **Categories** (only when `$filterFacets['categories'] !== []`, `open` by default): `category[]` checkboxes showing name + `(fa_num(count))`.
       - **Brands** (only when `$filterFacets['brands'] !== []`, `open` by default): `brand[]` checkboxes showing brand + `(fa_num(count))`.
       - **Price range** (only when `$baseTotal > 0` or a price filter is set, `open` by default): two labeled inputs (`از (تومان)`, `تا (تومان)`), `type="text" inputmode="numeric" dir="ltr" autocomplete="off"`, prefilled with `min_price` / `max_price` when active, and using `$filterFacets['price']['min']` / `['max']` formatted with Persian digits as placeholders.
       - **Attributes** (one `<details class="filter-group">` per group in `$filterFacets['attributes']`; `open` if that group has at least one selected value OR is one of the first 2 attribute groups): `attr[<?= e($group['name']) ?>][]` checkboxes showing value + `(fa_num(count))`.
     - Give long checkbox lists (`> 6` options) a subtle scrollable max-height (`max-height: 210px; overflow-y: auto;`).
     - Ensure every `<input>` and `<label>` is cleanly linked (wrapping `<label class="filter-option"><input ...><span>...</span><small>...</small></label>` avoids duplicate-ID headaches on Persian attribute names!).
   - **Footer (`.catalog-filters__foot`):** primary submit button `اعمال فیلتر` + quiet `پاک کردن همه` link (`url($clearFilterUrl)`) when `!empty($activeChips)`.
3. **Overlay (mobile):** `<div class="catalog-filter-overlay" id="catalogFilterOverlay" hidden></div>` (placed alongside `#catalogFilterDrawer`).
4. **Update `src/views/pages/category.php` & `src/views/pages/products.php`:**
   - Keep `.catalog-search`, `.catalog-head`, `.breadcrumb`, and `<h1>` intact. In `.catalog-head__title span`, display `(<?= e(fa_num(count($products))) ?> از <?= e(fa_num($baseTotal)) ?> محصول)` when `$filterState['has_active']`, otherwise `(<?= e(fa_num(count($products))) ?> محصول)`.
   - Wrap the listing area in `<div class="catalog-layout<?= $showFilters ? '' : ' catalog-layout--full' ?>">`:
     - When `$showFilters`: render `src/views/partials/catalog-filters.php` (`<aside class="catalog-filters" id="catalogFilterDrawer" aria-label="فیلتر محصولات">...</aside>`).
     - `<div class="catalog-main">`:
       - **Toolbar (`.toolbar`):**
         - On mobile (`< 900px`), show `<button type="button" class="catalog-filter-trigger" data-filter-open aria-expanded="false" aria-controls="catalogFilterDrawer">` (sliders SVG + `فیلترها` + optional count badge).
         - Keep `.toolbar__count` visible on desktop (`>= 900px`).
         - Keep `form.toolbar__sort` with `select#sort` (`category.php`) / `select#products-sort` (`products.php`) and `onchange="this.form.submit()"`, **plus** hidden inputs from `CatalogFilter::hiddenInputs($filterState, ['sort'])` so changing sort never drops active filters!
       - **Active chips strip** (when `$activeChips !== []`): render each chip as `<a class="catalog-chip" href="<?= e(url($chip['remove_url'])) ?>" aria-label="<?= e($chip['remove_aria']) ?>"><span><?= e($chip['label']) ?></span><span class="catalog-chip__x" aria-hidden="true">×</span></a>`, followed by `<a class="catalog-chips__clear" href="<?= e(url($clearFilterUrl)) ?>">پاک کردن همه</a>`.
       - **Product grid:** unchanged loop requiring `../partials/product-card.php`.
       - **Filtered empty state:** when `$products === [] && !empty($filterState['has_active'])`, show a clean `.empty-state`: `محصولی با این فیلترها پیدا نشد` + helpful line + primary button `پاک کردن همه فیلترها` (`url($clearFilterUrl)`). When unfiltered and empty, keep the exact existing empty state!
   - Escape **all** dynamic values with `e(...)` (including attribute names/values, `href`, `aria-label`, and hidden input `name`/`value`).

---

## 5. Styling (`public/assets/css/style.css`) & JS (`public/assets/js/app.js`)
### 5A. CSS (`public/assets/css/style.css`)
Append concise, scoped styles using the approved Phase 5A plum palette (`#FAF8FC`, `#F2ECF8`, `#7E4FB8`, `#633599`, `#4E2278`, `#1F1826`, `#685D73`, `#E8E0F0`):
- **Do not** set `overflow: hidden` or `overflow: clip` on `.catalog-layout`, `.category-page`, or `.products-page` (so desktop `position: sticky` works).
- **Mobile (`< 900px`):**
  - `.catalog-main .toolbar` displays a crisp 2-column grid (`repeat(2, minmax(0, 1fr))`, `gap: 10px`) when `.catalog-filter-trigger` is present; both `.catalog-filter-trigger` and `.toolbar__sort` are equal-height (`min-height: 44px`), white background, `1px solid #E4DAEE`, `border-radius: 12px`, `min-width: 0; width: 100%;` (hide `.toolbar__count` on `< 900px` and keep `.toolbar__sort label` compact/concise so nothing overflows at `360px`!).
  - `.catalog-filter-overlay`: `position: fixed; inset: 0; z-index: 410; background: rgba(30,20,36,.42); backdrop-filter: blur(4px);` (above header `300`, bottom nav `350`, support FAB `360`; below modals `1100` and toasts `1200`).
  - Under `html.has-js`: `.catalog-filters` is `display: none;` on `< 900px`; `.catalog-filters.is-open` is `display: flex; flex-direction: column; position: fixed; inset-block: 0; inset-inline-start: 0; z-index: 420; width: min(360px, 92vw); background: #fff; box-shadow: 0 20px 60px rgba(23,12,30,.24);` (using `display: none` when closed guarantees zero offscreen horizontal overflow and zero trapped tab stops on iOS Safari/Firefox).
  - Without `html.has-js`: `.catalog-filters` remains visible inline above `.catalog-main` so filters still work without JS.
  - Sticky drawer header & footer inside `.catalog-filters`, with `padding-bottom: calc(14px + env(safe-area-inset-bottom))` on `.catalog-filters__foot` and `flex: 1; overflow-y: auto;` on `.catalog-filters__body`.
  - `body.filter-open { overflow: hidden; }` (separate from `body.menu-open`).
- **Desktop (`>= 900px`):**
  - `.catalog-layout { display: grid; grid-template-columns: 260px minmax(0, 1fr); gap: 22px; align-items: start; }` (with `.catalog-main { min-width: 0; }` and `.catalog-layout--full { display: block; }`).
  - `.catalog-filters { display: flex; flex-direction: column; position: sticky; top: 96px; max-height: calc(100vh - 116px); background: #fff; border: 1px solid #E8E0F0; border-radius: 18px; box-shadow: 0 2px 8px rgba(31,24,38,.04); }` (with `.catalog-filters__body { overflow-y: auto; }`).
  - Hide `.catalog-filter-trigger`, `.catalog-filter-overlay`, and `[data-filter-close]` on `>= 900px`.
  - Set `body.storefront .catalog-main .product-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; }` at `>= 900px` (and `gap: 18px` at `>= 1080px`) so cards remain spacious beside the 260px sidebar. Leave `.wishlist-page` and `.product-page` grids unchanged!
- **Chips & Filter Controls:**
  - `.catalog-chips { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 0 0 14px; }`
  - `.catalog-chip`: pill (`border-radius: 999px`), `background: #F2ECF8; border: 1px solid #C9B2E3; color: #4E2278; font-size: 12px; font-weight: 700; padding: 5px 11px; max-width: 100%; overflow-wrap: anywhere;`, with subtle hover `#E6DAF3`.
  - `.catalog-chips__clear`: plain subtle link in `#685D73` (hover `#4E2278`), `font-size: 12px; font-weight: 700;`.
  - `.filter-option input[type="checkbox"] { accent-color: #7E4FB8; width: 16px; height: 16px; flex: none; }`.
  - `.filter-option` flex row with `justify-content: space-between`, label `min-width: 0; overflow-wrap: anywhere;`, and muted count `<small>`.
  - `.filter-price__row`: 2-column grid `repeat(2, minmax(0, 1fr)); gap: 8px;`, inputs `min-width: 0; width: 100%;`.
  - Zero horizontal overflow at `360px`, `390px`, `768px`, `1280px`.

### 5B. JS (`public/assets/js/app.js` — zero `innerHTML`!)
- Mirror the existing `openMenu` / `closeMenu` pattern for `#catalogFilterDrawer` and `#catalogFilterOverlay`:
  - `openFilterDrawer()` / `closeFilterDrawer(restoreFocus = false)`: toggles `.is-open` on drawer, `hidden` on overlay, `body.filter-open`, `aria-expanded` on `[data-filter-open]`, `role="dialog"` & `aria-modal="true"` on mobile (`< 900px`, cleared on close), and moves focus to `[data-filter-close]` (returning focus to `[data-filter-open]` on close **only** when the drawer was actually open!).
  - Note: in `closeFilterDrawer`, do not call `filterOpenBtn.focus()` if `!wasOpen` (so pressing `Escape` elsewhere on the page never jumps focus).
  - Close on `[data-filter-close]` click, `#catalogFilterOverlay` click, `Escape` key (add `closeFilterDrawer(true)` inside the existing `keydown` handler), and when viewport resizes to `>= 900px` (`matchMedia('(min-width: 900px)')` change listener) so `body.filter-open` is never stuck!
- **Clean GET submit:** on `form[data-catalog-filter-form]` `submit`, temporarily disable empty `input[name="min_price"]` / `input[name="max_price"]` (where `value.trim() === ''`) so the resulting URL doesn't carry empty `min_price=&max_price=` params; re-enable them on `setTimeout(..., 0)` and `pageshow` (bfcache safety).

---

## 6. Integration Test & Verification
1. Add **`tests/integration/phase7b-catalog-filters.php`** (same disposable MySQL pattern as `tests/integration/phase7a-variants.php`: `PHASE4A_TEST_ALLOW_DESTRUCTIVE === 'YES'`, `PHASE4B_MYSQL_DSN`, `PDO::ATTR_EMULATE_PREPARES => false`, create temp DB `gisoo_phase7b_test_*` from `database/schema.sql`, drop in `finally`).
2. Add one line `run_test tests/integration/phase7b-catalog-filters.php` in **`.github/workflows/phase4a-tests.yml`** (right after `phase7a-variants.php`; no new workflow files!).
3. Cover:
   - Unfiltered query on `/products` and `/category/{slug}` excludes inactive products and products in inactive categories; `has_active === false`, `activeChips === []`.
   - Brand filter: single string, multi-brand OR, whitespace-trimmed deduplication in facets, inactive product brand excluded from facets.
   - Category filter: works on `/products`, ignored when `$allowCategory === false` / `$categoryId !== null`.
   - Price filter: `min_price`, `max_price`, effective sale price vs regular price, invalid `sale_price_toman >= price_toman` ignored, Persian/Arabic-Indic digits + commas (`۳۰۰٬۰۰۰`, `1,000,000`), swapped `min > max` auto-swapped, invalid strings become `null`.
   - `in_stock=1` and `on_sale=1` (valid discount only).
   - Attribute filter: multi-word Persian name & ZWNJ (`نوع پوست`, `پوشش‌دهی`), OR within same attribute, AND across different attributes, zero duplicate product rows, `COUNT(DISTINCT p.id)` in facets even with duplicate `(product_id, name, value)` rows, inactive product attributes excluded from facets/results.
   - Combined filters + all 4 sorts (`newest`, `popular`, `cheapest`, `expensive`) + invalid sort fallback.
   - Malicious/oversized input safety: nested array params (`brand[0][]=x`, `attr[a][0][]=x`, `min_price[]=1`, `sort[]=x`), invalid UTF-8 (`"\xFF\xFE"`), SQL-injection strings, and >15 attribute groups / >25 values capped cleanly without warnings or SQL errors.
   - `buildUrl()`, `clearUrl()`, `activeChips()`, and `hiddenInputs()`: removing one chip keeps all others + `sort`; removing the last chip returns the clean base path (no `?`); unknown filter value still renders a removable chip; `clearUrl()` keeps `sort` and clears filters.
   - `Database::$connection === null` fallback (after requiring `src/sample_data.php`) filters sample products without throwing.
4. **Checklist before opening PR:**
   - [ ] Zero DB migration or `database/schema.sql` edits.
   - [ ] `php -l` passes on all new/modified PHP files; `node --check public/assets/js/app.js` passes; zero `innerHTML` added.
   - [ ] Check mobile (`360px` / `390px`) and desktop (`1280px`) layouts: zero horizontal overflow, drawer opens above bottom nav & support FAB, closes on `×` / backdrop / `Escape`, and sticky desktop sidebar works.
   - [ ] **`Phase 4A verification` (`phase4a`) CI is green** (all existing `phase4a`–`phase7a` tests, `phase7b-catalog-filters.php`, and Playwright `admin-cart-session.cjs`).
