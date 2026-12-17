# Phase 11 — Admin product form: discounted-price label, auto SKU, guided variants

## 1. Goal
On `/admin/products/new` and `/admin/products/{id}` only:

1. Rename **قیمت فروش (اختیاری)** to **قیمت تخفیف‌خورده (اختیاری)** and show that label in red.
2. Auto-fill a **unique SKU** when adding a new product (admin should not have to invent one).
3. Replace the free-typed variant “نام ویژگی / عنوان گزینه” flow with: **choose type → choose unit if needed → enter value → افزودن**.

Zero storefront redesign. Zero `/malek`. Zero schema/migrations.

## 2. Guardrails
- Do **not** edit `database/schema.sql`, migrations, or `schema-contract.json`.
- Keep POST field **names** the save handlers already read (`sku`, `price_toman`, `sale_price_toman`, `variant_option_name`, `variant_label`, `variant_color_hex`, `variant_sku`, `variant_price_toman`, `variant_sale_price_toman`, `variant_stock`, `variant_sort_order`, `variant_is_active`, `use_color_picker`, `picker_color`, `variant_id`).
- Keep form `action`s and Playwright contracts (`inventory_version`, `image_action`, conflict copy, logout button, admin font `>= 14.5px`, no `innerHTML`).
- Sale price validation stays: empty OR integer `>= 0` and `<= price_toman`.
- Variants still require the product to be saved first.

## 3. Discounted price label (red)
In `src/views/admin/product-form.php` (product grid **and** variant fields):

- Label text: `قیمت تخفیف‌خورده (اختیاری)`
- Class e.g. `admin-label admin-label--sale` with CSS in `admin-panel.css`: `color: #A32929;` (readable on white).
- Input `name` stays `sale_price_toman` / `variant_sale_price_toman`.
- List line that currently says `قیمت فروش:` can say `تخفیف‌خورده:`.

## 4. Auto unique SKU (new products only)
Server-side in `AdminController::saveProduct()` (and empty SKU on the new-product form):

- If `$id === 0` and SKU is empty after trim, generate one **before** validation:
  - Format: `GS` + 8 uppercase hex chars from `random_bytes(4)` (e.g. `GS3F8A91C2`), retry up to 8 times on unique collision (`products.sku` unique).
  - If still colliding, fail with a clear admin notice (do not save).
- If `$id === 0` and admin typed a SKU, keep their SKU (still unique/length rules).
- If `$id > 0`, SKU remains required as today (no silent regenerate on edit).
- On `/admin/products/new`, the SKU input is **not** `required`; placeholder `خودکار ساخته می‌شود`. `name="sku"` stays. `admin-input--ltr` stays.
- Slug-from-SKU behavior unchanged.

Optional: also auto-fill empty `variant_sku` as `{productSku}-{n}` when blank on variant save (keep uniqueness). If this risks unique-index fights, leave variant SKU optional as today.

## 5. Guided variants (admin UI)

### Types (fixed list → `variant_option_name`)
`حجم` | `سایز` | `رنگ` | `رایحه` | `نوع پوست`

### Units (only when type needs one)
- **حجم:** `میلی‌لیتر` | `لیتر`
- **سایز:** `بدون واحد` | `سانتی‌متر` | `عدد`
- **رنگ / رایحه / نوع پوست:** no unit row.

### Value
- حجم/سایز: number (or short text for سایز like `M` — allow `maxlength` 40, trimmed).
- رنگ: existing color picker (`use_color_picker` + `picker_color`) plus a short title (e.g. `قرمز`).
- رایحه / نوع پوست: short title only.

### Built `variant_label` (server, not only JS)
Compose a single label stored in existing `label` column:

- حجم: `{value} {unit}` → `50 میلی‌لیتر`
- سایز with unit: `{value} {unit}` ; without unit: `{value}`
- others: the title as today

`option_name` = selected type. Reject unknown types.

JS (`admin-panel.js` only, no `innerHTML`): show/hide the unit `<select>` when type changes (`hidden` attribute or `hidden` property). Default type `حجم`, default unit `میلی‌لیتر`.

Keep edit-of-existing-variants working: preselect type from `option_name` if it matches the list; otherwise show current values in the same selects + an extra “سایر” only if the stored name is not in the list (so old rows remain editable).

Add button copy: `افزودن این گزینه`.

## 6. Tests
- `php -l` on touched PHP.
- Phase 6/7a/4A tests stay green.
- If Playwright fills `input[name=sku]` on new product, empty SKU must still save (adjust test only if it currently types a SKU — do not remove the field).
- No new CDNs.

## 7. Out of scope
Storefront cards, filters UI, `/malek`, checkout, reviews.
