# Phase 16 — Wire demo studio photos (white background, no brands)

## 1. Goal
The employer demo must not look empty. **Files already exist** in `public/assets/img/catalog/` (committed with this spec):

Categories: `cat-perfume.jpg`, `cat-skincare.jpg`, `cat-haircare.jpg`, `cat-makeup.jpg`, `cat-accessories.jpg`  
Products: `p-perfume.jpg`, `p-cream.jpg`, `p-serum.jpg`, `p-lipstick.jpg`, `p-shampoo.jpg`

No logos, no brand names. White studio background.

## 2. Guardrails
- Do **not** generate more AI/brand-fake packaging. Use only these files.
- Do **not** write `uploads/products/{hash}.jpg` or bypass image GC.
- Do **not** break Playwright: after deleting a product cover, missing cover may still fall back to `icons/3d/sparkle.svg` when that is the remaining placeholder. **Do not** replace sparkle with a catalog photo in that test path.
- Zero migrations. Optional: no SQL required on live — **view fallback** is enough.
- Keep white `object-fit: contain` from Phase 15.

## 3. Product photo fallback (storefront views/partials)
When rendering a product card / home card / gallery main:

- If `main_image` / product image path is a non-empty real photo (`uploads/` or `img/catalog/`), use it.
- If empty / null: choose a catalog file by **category slug** (and name hints):
  - `perfume` → `img/catalog/p-perfume.jpg`
  - `skincare` + name contains سرم → `p-serum.jpg`; otherwise `p-cream.jpg`
  - `haircare` + شامپو → `p-shampoo.jpg`; otherwise `p-serum.jpg`
  - `makeup` + رژ → `p-lipstick.jpg`; otherwise `p-cream.jpg`
  - `accessories` → `cat-accessories.jpg`
  - else → `p-cream.jpg`
- If path is exactly `icons/3d/sparkle.svg` (explicit missing cover in tests), **keep sparkle**.

Implement as a small helper e.g. `catalog_demo_image(?string $path, array $product): string` in `src/helpers.php`, used by `product-card.php`, `home-product-card.php`, product gallery. Do not use innerHTML.

## 4. Category tiles
On homepage category rail and `/categories` cards: if category `image` is empty or `icons/3d/*.svg`, show `img/catalog/cat-{slug}.jpg` when that file exists (`perfume`, `skincare`, `haircare`, `makeup`, `accessories`). Keep `object-fit: cover` or contain on white; class `--photo` already exists.

Do not delete the svg files.

## 5. Tests
- `php -l`
- Playwright sparkle assertion after cover delete still passes.
- Optional: homepage with sample products shows `img/catalog/` in HTML for items without uploads.
- Phase 4A green.

## 6. Out of scope
Uploading into `product_images` on live MySQL, GC changes, footer.
