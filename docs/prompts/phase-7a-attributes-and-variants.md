# Phase 7A — Product Attributes & Selectable Product Variants (Color / Size / Volume with Separate Price & Stock)

## 1. Goal & Scope
Implement full support for:
1. **Product Display/Filter Attributes** using the **existing** `product_attributes` table (`name`, `value`, `sort_order`) — managed per product in `/admin/products/{id}` and rendered in a clean specification table on `/product/{slug}` (also indexed for Phase 7B catalog filtering).
2. **Selectable Product Variants** (`product_variants` — e.g. color with optional hex swatch `#RRGGBB`, volume/size, model/shade) with **separate price, optional sale price, stock, SKU, and active flag** — working end-to-end across `/admin/products/{id}`, product cards, `/product/{slug}` (live switcher + per-variant `+ ۱ −` cart stepper), `/cart` (two variants of the same product appear as separate lines!), guest-to-user cart merge, `/checkout`, atomic `Order::createFromCart()`, `OrderManagement::changeStatus()` stock restoration, order success, customer order detail, and admin order detail.
3. **100% backward compatibility for simple products (0 variants):** every existing product without variants must behave identically to before, with **zero** breakage to any existing `phase4a`–`phase6` integration test or Playwright browser test!

*(Note: Keep admin forms in `/admin/products/{id}` clean using existing `.admin-card` / `.admin-input` / `.admin-button` classes — full admin/owner visual redesign happens in Phase 8. Advanced catalog filter UI happens in Phase 7B.)*

---

## 2. Database Migration & Schema (MySQL 5.7 + MariaDB 10.11 compatible)
1. Create **`database/migrations/2026_12_17_0002_phase7a_attributes_and_variants.sql`** (idempotent, rerunnable, no `DELIMITER` required, using `CREATE TABLE IF NOT EXISTS` and the exact repository pattern from `2026_12_12_0001_phase4b_inventory_version.sql` — `information_schema.COLUMNS` / `STATISTICS` / `TABLE_CONSTRAINTS` + `PREPARE`/`EXECUTE` — because MySQL 5.7 does **not** support `ADD COLUMN IF NOT EXISTS` or `ADD INDEX IF NOT EXISTS`):
   - **a) Index on existing `product_attributes` for fast Phase 7B filtering:**
     - Add `KEY idx_product_attributes_name_value (name(80), value(80))` (note: keep prefix `<= 191` chars for MySQL 5.7 `utf8mb4` 767-byte index compatibility on any row format!).
   - **b) New table `product_variants`:**
     ```sql
     CREATE TABLE IF NOT EXISTS `product_variants` (
       `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
       `product_id` BIGINT UNSIGNED NOT NULL,
       `option_name` VARCHAR(80) NOT NULL DEFAULT 'نوع',
       `label` VARCHAR(120) NOT NULL,
       `color_hex` VARCHAR(7) NULL DEFAULT NULL,
       `sku` VARCHAR(80) NULL DEFAULT NULL,
       `price_toman` BIGINT UNSIGNED NOT NULL,
       `sale_price_toman` BIGINT UNSIGNED NULL DEFAULT NULL,
       `stock` INT UNSIGNED NOT NULL DEFAULT 0,
       `is_active` TINYINT(1) NOT NULL DEFAULT 1,
       `sort_order` INT NOT NULL DEFAULT 0,
       `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
       `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
       PRIMARY KEY (`id`),
       UNIQUE KEY `uq_product_variants_sku` (`sku`),
       UNIQUE KEY `uq_product_variants_product_label` (`product_id`, `label`),
       KEY `idx_product_variants_product_active` (`product_id`, `is_active`, `sort_order`, `id`),
       CONSTRAINT `fk_product_variants_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
     ```
   - **c) Alter `cart_items` (CRITICAL: NULL-safe uniqueness & FK index order!):**
     - Why `variant_key`? In MySQL 5.7 / MariaDB, `UNIQUE (cart_id, product_id, variant_id)` allows duplicate `(cart_id, product_id, NULL)` rows because `NULL != NULL`, breaking `ON DUPLICATE KEY UPDATE` and existing simple-product tests!
     - Add `variant_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER product_id`.
     - Add `variant_key BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER variant_id` (`0` for simple products, `variant_id` for variant lines — so legacy `INSERT INTO cart_items (cart_id, product_id, quantity, unit_price_toman)` automatically defaults to `NULL` / `0`!).
     - Backfill `UPDATE cart_items SET variant_key = COALESCE(variant_id, 0) WHERE variant_key <> COALESCE(variant_id, 0);`.
     - **BEFORE** dropping `uq_cart_items_product`, add `KEY idx_cart_items_cart (cart_id)` (otherwise MySQL/MariaDB throws error `1553: Cannot drop index needed in a foreign key constraint` for `fk_cart_items_cart`!).
     - Drop `uq_cart_items_product` (if exists) and add `UNIQUE KEY uq_cart_items_product_variant (cart_id, product_id, variant_key)`.
     - Add `KEY idx_cart_items_variant (variant_id)` and `CONSTRAINT fk_cart_items_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE CASCADE` (so deleting a variant removes orphaned cart rows cleanly instead of turning them into mismatched `variant_id=NULL, variant_key=42` rows!).
   - **d) Alter `order_items`:**
     - Add `variant_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER product_id`.
     - Add `variant_label VARCHAR(160) NULL DEFAULT NULL AFTER product_name` (permanent snapshot, e.g. `رنگ: قرمز مخملی`, preserved even if the variant is later edited or deleted).
     - Add `KEY idx_order_items_variant (variant_id)` and `CONSTRAINT fk_order_items_variant FOREIGN KEY (variant_id) REFERENCES product_variants (id) ON DELETE SET NULL`.
2. Update **`database/schema.sql`** so fresh installs match the exact migrated schema (same table, columns, indexes, and foreign keys).
3. Do **not** alter `database/seed.sql` or `database/schema-contract.json`.

---

## 3. Models — `src/models/ProductAttribute.php` & `src/models/ProductVariant.php`
Register both via `require_once` in **`src/bootstrap.php`**.
**Important for legacy tests:** Legacy `phase4a`–`phase4f` integration tests directly require only `Cart.php`, `Checkout.php`, `Order.php`, etc. without loading `src/bootstrap.php`! Therefore, inside `Cart.php`, `Order.php`, and `OrderManagement.php`, keep simple-product paths self-contained (use inline SQL for checking `product_variants` or `require_once __DIR__ . '/ProductVariant.php'` / guard only when needed) so no legacy test fails with `Class "ProductVariant" not found`.

### 3A. `ProductAttribute`
- `forProduct(int $productId): array` — returns `id, name, value, sort_order` ordered by `sort_order ASC, id ASC`.
- `distinctNames(PDO $pdo): array` — returns distinct attribute `name` values merged with helpful default suggestions (`['نوع پوست', 'نوع مو', 'رایحه', 'حجم', 'جنسیت', 'مناسب برای', 'پوشش‌دهی', 'کشور سازنده']`) for the admin `<datalist>`.
- `add(PDO $pdo, int $productId, string $name, string $value, int $sortOrder = 0): array` — validates UTF-8 (`function_exists('mb_strlen')` guard with `preg_match_all('/./us', ...)` fallback!), `name` `1..120`, `value` `1..255`, max 30 attributes per product, verifies product exists, inserts.
- `delete(PDO $pdo, int $productId, int $attributeId): bool` — deletes scoped by `id = ? AND product_id = ?`.

### 3B. `ProductVariant`
- Format helper: `formatLabel(string $optionName, string $label): string` → `trim($optionName) . ': ' . trim($label)` (truncated safely to 160 UTF-8 chars).
- Color helper: validates optional `color_hex` — empty string → `null`; otherwise must match `/^#[0-9A-Fa-f]{6}$/` (stored uppercase).
- `activeForProduct(int $productId): array` — `is_active = 1` ordered by `sort_order ASC, id ASC`.
- `allForProduct(PDO $pdo, int $productId): array` — all variants for admin, ordered by `sort_order ASC, id ASC`.
- `findById(PDO $pdo, int $variantId): ?array`
- `hasAny(PDO $pdo, int $productId): bool`
- `primeCardSummaries(array $productIds): void` & `cardSummary(int $productId): array` (plus `resetCache(): void`):
  - Batched single `IN (...)` query (zero N+1!) on `product_variants WHERE is_active = 1 AND product_id IN (...) ORDER BY sort_order ASC, id ASC`.
  - Returns `['count' => int, 'has_variants' => bool, 'min_price' => int, 'max_price' => int, 'swatches' => array<int, array{hex:string, label:string}>]` (up to 4 unique non-null `color_hex` swatches).
- **`syncProductSummary(PDO $pdo, int $productId): void` (CRITICAL):**
  - Call inside the **same transaction** whenever a variant is created/updated/toggled/deleted, or when variant stock is deducted/restored!
  - Queries all rows of `product_variants WHERE product_id = :pid`. If count is `0`, do **nothing** (simple product keeps its own `price_toman` / `sale_price_toman` / `stock`!).
  - Otherwise:
    - `$totalStock` = sum of `stock` across variants where `is_active = 1` (0 if none active).
    - Pick `$representative`: among `is_active = 1` variants with `stock > 0`, choose the one with the lowest `final_price` (i.e. `sale_price_toman` if `> 0 && < price_toman`, else `price_toman`); if all active variants are out of stock, pick the lowest-priced active variant; if no active variants exist, keep `products.price_toman`/`sale_price_toman` unchanged and set `stock = 0`.
    - `UPDATE products SET stock = :stock, price_toman = :price, sale_price_toman = :sale, inventory_version = inventory_version + 1 WHERE id = :pid` (matching existing optimistic-lock discipline!).
- Admin CRUD (each transactional + calling `syncProductSummary`):
  - `save(PDO $pdo, int $productId, array $input): array` (create or update when `id > 0`; validates `option_name` `1..80`, `label` `1..120`, optional `color_hex`, optional `sku` `<= 80` unique when non-null — empty → `null`, `price_toman >= 0`, optional `sale_price_toman` `null` or `>= 0` and `< price_toman` when set, `stock >= 0`, `sort_order` int, `is_active` `0|1`; catches duplicate `label` or duplicate `sku` SQLSTATE `23000` with clear Persian message).
  - `toggleActive(PDO $pdo, int $productId, int $variantId): ?bool`
  - `delete(PDO $pdo, int $productId, int $variantId): bool` (after delete, calls `syncProductSummary` if other variants remain; if the last variant was deleted, product returns to simple-product mode cleanly with `inventory_version + 1`).

---

## 4. Cart, Checkout, Order & Stock Restoration
Keep all existing method signatures **backward compatible** (optional `?int $variantId = null` default!):

1. **`src/models/Cart.php`:**
   - `items()`: `LEFT JOIN product_variants pv ON pv.id = ci.variant_id AND pv.product_id = ci.product_id`.
     - If `ci.variant_id !== null`:
       - `is_catalog_visible` requires product visible **and** `$pv['id']` exists **and** `(int) $pv['is_active'] === 1`.
       - `stock` = `(int) ($pv['stock'] ?? 0)`.
       - `current_price` = `final_price(['price_toman' => $pv['price_toman'], 'sale_price_toman' => $pv['sale_price_toman']])` when visible, else `0`.
       - `variant_label` = `$pv['option_name'] . ': ' . $pv['label']` (or `null` if simple).
     - Else (simple product): also check if product now has active variants? If `has_active_variants` is `1` on a legacy `variant_id IS NULL` cart row, treat `is_catalog_visible = false` (so a customer cannot checkout a stale variant-less line for a product that now has variants; otherwise identical to before!).
     - Always expose `variant_id` (`int|null`) and `variant_label` (`string|null`).
   - `add(int $productId, int $quantity = 1, ?int $variantId = null): array`:
     - Normalize `$variantId = ($variantId !== null && $variantId > 0) ? $variantId : null`.
     - Check whether product has active variants (`SELECT COUNT(*) FROM product_variants WHERE product_id = ? AND is_active = 1`):
       - If `> 0` and `$variantId === null`: return `['ok' => false, 'message' => 'لطفاً ابتدا رنگ یا گزینه محصول را انتخاب کنید.']`.
       - If `=== 0` and `$variantId !== null`: return `['ok' => false, 'message' => 'گزینه انتخاب‌شده برای این محصول معتبر نیست.']`.
       - If `$variantId !== null`: load `product_variants WHERE id = ? AND product_id = ? AND is_active = 1` (if missing, return invalid message); use variant's `price_toman`/`sale_price_toman`/`stock`, and set `$variantKey = $variantId`.
       - Else: use product's `price_toman`/`sale_price_toman`/`stock`, `$variantKey = 0`.
     - Insert/update `cart_items` including `variant_id` and `variant_key` (matching `uq_cart_items_product_variant`).
     - Include `'variant_id' => $variantId ?? 0` in returned array.
   - `setProductQuantity(int $productId, int $quantity, ?int $variantId = null): array`:
     - Same variant validation & `$variantKey = ($variantId !== null && $variantId > 0) ? $variantId : 0`.
     - `DELETE`/`SELECT`/`UPDATE`/`INSERT` scoped by `cart_id = :cart_id AND product_id = :product_id AND variant_key = :variant_key`.
     - Include `'variant_id' => $variantKey` in returned array.
   - `updateItem(int $itemId, int $quantity)` (the `/cart/update` path on `/cart`):
     - Join `LEFT JOIN product_variants pv ON pv.id = ci.variant_id AND pv.product_id = ci.product_id`; validate against variant stock/price/active when `ci.variant_id !== null`!
   - `quantitiesForCurrentKey()` & `quantityForProduct(int $productId)`:
     - Keep `quantityForProduct($productId)` returning the `variant_key = 0` quantity (so simple-product callers and `countForCurrentKey()` sum stay exact!).
     - Add `variantQuantitiesForProduct(int $productId): array` returning `array<int, int>` (`variant_id => quantity` for `variant_id IS NOT NULL`), and `quantityForProductVariant(int $productId, ?int $variantId = null): int`.
     - Note: in `quantitiesForCurrentKey()`, make sure `$total` (cached into `self::$countCache[$key]`) still sums **all** rows (including variant rows!), while `$map[$pid]` only stores `variant_key === 0` (or track separately so `count()` is never wrong!).
   - Guest-to-customer **cart merge**:
     - Update the merge query/match on `cart_items` to match by **`(product_id, variant_key)`** instead of `product_id` alone, and when merging stock cap & unit price, read from `product_variants` if `variant_id IS NOT NULL`! Preserve existing `ON DUPLICATE KEY` / `cart_items` insert/update and `phase4b-cart-merge.php` semantics 100%!
2. **`src/controllers/CartController.php`:**
   - In `add()` and `setQuantity()`: accept optional `variant_id` (`$_POST['variant_id'] ?? null` — empty/omitted → `null`, otherwise validate positive int), pass to `Cart::add()` / `Cart::setProductQuantity()`, and include `'variant_id' => (int) ($result['variant_id'] ?? 0)` in JSON response.
3. **`src/models/Checkout.php`:**
   - In `cartItemSnapshot(array $items)`: include `'variant_id' => $variantId` (where missing/`null`/`0` normalizes to `0`, negative/non-int throws `InvalidArgumentException`) and sort snapshot by `product_id`, then `variant_id`, then `quantity`, then `unit_price_toman`. Because missing `variant_id` normalizes to `0`, all legacy `phase4c`/`phase4f` snapshots match identically!
   - In `cartSummary()`: carry `variant_id` and `variant_label` through each purchasable item row.
4. **`src/models/Order.php`:**
   - In `createFromCart()`:
     - `LEFT JOIN product_variants pv ON pv.id = ci.variant_id AND pv.product_id = ci.product_id`
     - `ORDER BY ci.product_id ASC, ci.variant_key ASC FOR UPDATE` (consistent lock ordering to prevent deadlocks!).
     - For `ci.variant_id !== null`: verify `pv.id` exists and `pv.is_active === 1`, use `pv.stock` and `final_price` of `pv`, record `variant_id` and `variant_label` (`option_name: label`).
     - For `ci.variant_id === null`: also skip if product now has active variants (same safety check as `Cart::items()`).
     - Stock deduction:
       - If `item['variant_id'] !== null`: `UPDATE product_variants SET stock = stock - :qty WHERE id = :vid AND stock >= :qty` (throw `DomainException` on `rowCount() !== 1`), collect `$touchedVariantProducts[] = $item['product_id']`.
       - Else: existing `UPDATE products SET stock = stock - :qty, inventory_version = inventory_version + 1 WHERE id = :id AND stock >= :minimum`.
       - After loop, for each unique `$pid` in `$touchedVariantProducts`, call `ProductVariant::syncProductSummary($pdo, $pid)` (inside the same transaction!).
     - `INSERT INTO order_items` also persists `variant_id` and `variant_label`.
   - In `findByOrderNo()` and `findByIdForUser()` (lines ~219 and ~278): also select `variant_id` and `variant_label` from `order_items`.
5. **`src/models/OrderManagement.php`:**
   - In `changeStatus()` when transitioning to `cancelled` / `refunded` with `stock_state === 'deducted'`:
     - Select `product_id, variant_id, quantity FROM order_items WHERE order_id = :id AND product_id IS NOT NULL ORDER BY product_id ASC, variant_id ASC FOR UPDATE`.
     - For rows with `variant_id !== null`: restore stock to `product_variants SET stock = stock + :qty WHERE id = :vid` and call `ProductVariant::syncProductSummary($pdo, $productId)` (inside the same transaction!).
     - For rows with `variant_id === null`: exact existing restore to `products`!

---

## 5. Admin UI & Routes (`/admin/products/{id}`)
1. Add routes in `public/index.php` (inside `/admin`):
   ```php
   $router->post('/admin/products/{id}/attributes/add', [AdminController::class, 'addProductAttribute']);
   $router->post('/admin/products/{id}/attributes/{attrId}/delete', [AdminController::class, 'deleteProductAttribute']);
   $router->post('/admin/products/{id}/variants/save', [AdminController::class, 'saveProductVariant']);
   $router->post('/admin/products/{id}/variants/{variantId}/toggle', [AdminController::class, 'toggleProductVariant']);
   $router->post('/admin/products/{id}/variants/{variantId}/delete', [AdminController::class, 'deleteProductVariant']);
   ```
2. In `src/controllers/AdminController.php`:
   - All handlers verify `privateHeaders()`, `requireAdmin()`, and `admin_csrf_verify()` (419 with Persian message), validate positive int IDs, redirect back to `/admin/products/{id}` with `$_SESSION['_admin_notice']`.
   - In `productForm()`: when editing (`$id > 0`), load and pass `attributes`, `attributeNameSuggestions`, `variants`, `hasVariants` (`count($variants) > 0`), and `successNotice` (from `$_SESSION['_admin_notice']` — unset after reading).
   - In `saveProduct()`: when updating an existing product that has variants (`ProductVariant::hasAny($pdo, $id)`), after updating product metadata (or by keeping `price_toman`/`sale_price_toman`/`stock` synchronized), call `ProductVariant::syncProductSummary($pdo, $id)` inside the same transaction so saving a product name/description **never** accidentally wipes out variant total stock or lowest price! *(And ensure `inventory_version` optimistic-lock check still works cleanly for all simple products and `phase4b-inventory-concurrency.php`!)*
3. In `src/views/admin/product-form.php`:
   - If `$hasVariants` is true, display a clear hint above the price/stock inputs explaining that price & stock are automatically calculated from active variants below.
   - Below the gallery card, add **two** clean `.admin-card` sections (showing «ابتدا محصول را ذخیره کنید» when creating a new product, matching the gallery card pattern):
     - **«تنوع‌های محصول (رنگ، سایز، حجم و...)»:**
       - Table/list of existing variants showing: swatch dot (if `color_hex`), `option_name`, `label`, `sku`, `price_toman`, `sale_price_toman`, `stock`, active status, plus inline **ویرایش** (either clean inline `<details>` form posting to `/variants/save` with `variant_id`, keeping JS-free and simple!), **فعال/غیرفعال**, and **حذف** (with `confirm()`).
       - «افزودن تنوع جدید» form: `نام ویژگی تنوع` (e.g. `رنگ` / `حجم` / `سایز`, default `رنگ`), `عنوان گزینه` (e.g. `قرمز مخملی` / `۵۰ میل`), `کد رنگ (اختیاری)` (`#RRGGBB` text input + `<input type="color">` helper — note: `<input type="color">` always submits `#000000` if named directly, so let a checkbox/separate text input control whether `color_hex` is sent, avoiding accidental black swatches on volume variants!), `SKU (اختیاری)`, `قیمت (تومان)`, `قیمت فروش/تخفیف (اختیاری)`, `موجودی`, `ترتیب نمایش`.
     - **«مشخصات محصول»:**
       - List of existing attributes (`name: value`) with delete button.
       - «افزودن مشخصه» form with `name` (attached to `<datalist id="attr-name-suggestions">`), `value`, `sort_order`.
   - Keep admin `body` font-size `>= 14.5px`.

---

## 6. Storefront UI & JS
1. **Prime variant summaries (zero N+1!):**
   - In `HomeController`, `CategoryController`, `ProductController` (`index` & `show` for `$related`), and `WishlistController`, call `ProductVariant::primeCardSummaries($ids)` right next to `Review::primeSummaries($ids)`.
2. **Product cards (`src/views/partials/product-card.php` & `src/views/partials/home-product-card.php`):**
   - Look up `$variantSummary = class_exists(ProductVariant::class, false) ? ProductVariant::cardSummary((int) $product['id']) : ['has_variants' => false];`.
   - **When `$variantSummary['has_variants'] === false` (simple product):** output **100% unchanged** HTML (keeps inline `+ ۱ −` stepper!).
   - **When `$variantSummary['has_variants'] === true`:**
     - If `$variantSummary['swatches'] !== []`, render up to 4 tiny `12px × 12px` circular color dots (with `border: 1px solid rgba(31,24,38,.18)` so white swatches stay visible!) + `+N` if more.
     - If `$variantSummary['min_price'] < $variantSummary['max_price']`, prefix/label the price subtly with `از ` (e.g. `از ۲۵۰٬۰۰۰ تومان`).
     - When `$stock > 0`, replace the add-to-cart/stepper control with a crisp link button **`«انتخاب گزینه»`** pointing to `url('/product/' . $product['slug'])` (styled like `.btn--outline` or `.btn--primary` matching card button height!).
3. **Product page (`src/views/pages/product.php`):**
   - In `ProductController::show()`, pass:
     - `'attributes' => ProductAttribute::forProduct($productId)`
     - `'variants' => ProductVariant::activeForProduct($productId)`
     - `'variantCartQuantities' => Cart::variantQuantitiesForProduct($productId)`
   - **When `$variants !== []`:**
     - Pick `$defaultVariant`: first variant with `stock > 0`, else first variant in `$variants`.
     - Above `.product-info__price`, render `<div class="variant-picker" data-variant-picker>` showing `انتخاب <?= e($defaultVariant['option_name']) ?>: <strong data-variant-selected-label><?= e($defaultVariant['label']) ?></strong>` and one `<button type="button" class="variant-chip">` per variant carrying safe `data-*` attributes (`data-variant-id`, `data-label`, `data-option-name`, `data-price`, `data-orig-price`, `data-discount`, `data-stock`, `data-sku`, `data-cart-qty`). Show a `16px` swatch dot when `color_hex` is set. Mark out-of-stock variants with `.is-out` (muted/dashed, still clickable to inspect price, or labeled `(ناموجود)`).
     - Add `data-product-price-now`, `data-product-price-old`, `data-product-discount`, `data-product-sku`, `data-product-stock` hooks on the existing price/SKU/stock elements so clicking a chip updates them cleanly.
     - Inside `.cart-action--lg[data-cart-control]`, add `data-variant-id="<?= (int) $defaultVariant['id'] ?>"`, add `<input type="hidden" name="variant_id" value="<?= (int) $defaultVariant['id'] ?>">` inside **both** `form.add-to-cart--lg` and `src/views/partials/cart-stepper.php` (pass optional `$stepperVariantId`), and initialize `$detailMaxQty` / `$detailInCart` from `$defaultVariant`!
     - Also keep a hidden/toggled disabled button (or disabled submit button) when the user switches to an out-of-stock variant!
   - **When `$variants === []` (simple product):** render **zero** variant markup and keep exact existing DOM (with `data-variant-id` omitted or `0`) so Playwright tests pass untouched!
   - **Attributes table:** below `.product-desc` (before `#reviews`), **only when `$attributes !== []`**, render `<section class="product-specs"><h2>مشخصات محصول</h2><dl class="product-specs__list">...</dl></section>` (clean two-column bordered list matching `.product-desc`).
4. **JavaScript (`public/assets/js/app.js` — zero `innerHTML`!):**
   - Update `getProductControls(productId, variantId = '0')` and `syncProductCartControls(productId, quantity, stock, variantId = '0')` to match `(control.dataset.productId === String(productId)) && (String(control.dataset.variantId || '0') === String(variantId || '0'))`. Also update `data-cart-qty` on the matching `.variant-chip` when a variant's quantity changes so switching away and back shows the updated cart quantity!
   - Pass `variant_id` (when present) from the form/control to `/cart/add` and `/cart/set` requests (and read `data.variant_id` back).
   - Add a small, clean click handler on `[data-variant-picker] .variant-chip` that updates active chip (`is-active` + `aria-pressed`), selected label, formatted Persian price (with `toLocaleString('fa-IR')` + ` تومان` or simple Persian digit helper using `textContent` only — zero `innerHTML`!), original price/discount badge visibility, SKU, stock badge text/class, hidden `variant_id` inputs, and `.cart-action--lg` stepper/add-button/out-of-stock state!
5. **Show `variant_label` everywhere cart/order items appear:**
   - `src/views/pages/cart.php` (below/beside item name when `!empty($item['variant_label'])`)
   - `src/views/pages/checkout.php` (tiny display-only `<?php if (!empty($item['variant_label'])): ?><small class="checkout-line__variant">...</small><?php endif; ?>` — do **not** change any checkout form fields, layout geometry, or `data-*` attributes!)
   - `src/views/pages/order-success.php`
   - `src/views/pages/account-order-detail.php`
   - `src/views/admin/order-detail.php`
6. **Styling (`public/assets/css/style.css`):**
   - Append concise, editorial styles for `.variant-swatches-mini`, `.variant-picker`, `.variant-chip`, `.variant-chip__dot`, `.variant-chip.is-active`, `.variant-chip.is-out`, `.variant-label-pill`, `.product-specs`, `.product-specs__list`.
   - Zero horizontal overflow at `360px`, `390px`, `768px`, `1280px`.

---

## 7. Integration Test & Verification
1. Add **`tests/integration/phase7a-variants.php`** and add one line `run_test tests/integration/phase7a-variants.php` to **`.github/workflows/phase4a-tests.yml`** (no new workflow files!).
   - Test on disposable MySQL 5.7 DB:
     1. Running `database/migrations/2026_12_17_0002_phase7a_attributes_and_variants.sql` twice succeeds (idempotent) — **including** when executed on a pre-7A `cart_items` table with `uq_cart_items_product`!
     2. Simple product (0 variants): add, duplicate insert updates quantity (no duplicate `NULL` rows!), `setProductQuantity`, and order deduct/restore work identically to before.
     3. Adding attributes (add, list, delete, UTF-8 length validation, fallback-safe).
     4. Adding 2 variants (e.g. Red `#C84B5A` price `200000` stock `3`, Pink `#E88AA5` price `180000` stock `2`): duplicate label rejected, invalid `color_hex` rejected, `syncProductSummary` sets `products.stock = 5` and `products.price_toman = 180000`.
     5. Adding variant-product to cart **without** `variant_id` is rejected; adding both Red (qty 1) and Pink (qty 2) creates **2 separate `cart_items` rows**, total cart count = 3, subtotal = `200000 + 360000 = 560000`.
     6. Guest-to-customer cart merge preserves both variants separately and caps quantities to each variant's stock.
     7. `Order::createFromCart()` deducts stock from **each variant** separately (Red `3→2`, Pink `2→0`), persists `variant_id` & `variant_label` snapshot in `order_items`, and syncs `products.stock = 2` and `products.price_toman = 200000` (since Pink is now out of stock!).
     8. `OrderManagement::changeStatus(..., 'cancelled')` restores stock to each variant (Red `2→3`, Pink `0→2`) and syncs `products.stock = 5` and `products.price_toman = 180000`.
     9. Deactivating a variant (`toggleActive`) marks its cart line non-billable and updates `products.stock`; deleting a variant deletes its cart row (no orphaned `variant_id=NULL` row) while preserving `order_items.variant_label` (`variant_id` set `NULL`).
2. Checklist before opening PR:
   - [ ] `php -l` passes on all new/modified PHP files; zero `innerHTML` added in `app.js`.
   - [ ] **`Phase 4A verification` (`phase4a`) is green** — all existing `phase4a`–`phase6` tests, the new `phase7a-variants.php`, AND Playwright `admin-cart-session.cjs`!
   - [ ] Migration matches `database/schema.sql` and is rerunnable on MySQL 5.7 (and uses strictly MySQL 5.7 + MariaDB 10.11 compatible syntax).
   - [ ] Responsive check at `360px`, `390px`, `768px`, `1280px` on `/product/{slug}` (with 6+ color swatches + attributes table), `/cart`, and `/admin/products/{id}`.
