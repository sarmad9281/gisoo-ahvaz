# Phase 5D — Product Page & Static Pages Editorial Redesign

## 1. Goal & Scope
Complete the storefront visual redesign (the final phase of Phase 5 before adding new features in Phases 6–8) by upgrading the **Product Detail page (`/product/{slug}`)** and aligning the shared **standalone/static content pages (`public/assets/css/pages.css` — contact, shipping/policy, etc.)** with the clean, formal editorial plum/violet design from Phases 5A–5C.

This phase touches **only** `src/views/pages/product.php`, `public/assets/css/style.css`, `public/assets/css/wishlist-tabs.css`, and `public/assets/css/pages.css`. **Zero database changes, zero JS changes, zero controller/model changes, zero admin/owner changes, and zero fake ratings/reviews or fake variant selectors** (those are built cleanly in Phases 6 and 7A).

---

## 2. Non-Negotiable Constraints (Do NOT Break)
- **Preserve the gallery DOM hook for `public/assets/js/app.js` (line 330):**
  - `<img>` must remain a **direct child** of `.product-gallery__main` (`$('.product-gallery__main > img')`). Do not wrap it in an extra `<div>` or `<span>`.
  - Keep `.product-gallery__thumb[data-full="..."]` and `.is-active` intact.
- **Preserve all cart-control & Playwright hooks in `src/views/pages/product.php`:**
  - Keep `.cart-action.cart-action--lg[data-cart-control]` with `data-product-id`, `data-stock`, `data-current-qty` as a **direct child of `.product-info`**.
  - **CRITICAL for mobile sticky CTA:** Do **NOT** put `overflow: hidden` or `overflow: clip` or `transform` on `.product-info`, `.product-detail`, or `.product-page` (that breaks `position: sticky` on `.cart-action--lg` at `<= 899px`!). Keep the existing mobile sticky rule for `.cart-action--lg` (`bottom: calc(90px + env(safe-area-inset-bottom)); z-index: 20;`) so it sits cleanly above the mobile bottom navigation bar.
  - Keep `form.add-to-cart.add-to-cart--lg[data-ajax-cart][data-cart-add-form]`, `.qty` buttons (`data-qty="-1"` / `data-qty="1"` — never rename or reuse `data-qty` elsewhere!), `.cart-stepper-bar[data-cart-stepper]`, `require __DIR__ . '/../partials/cart-stepper.php'`, and the «مشاهده سبد خرید» link intact.
  - Note: Playwright runs `۱` → `۲` → reload → `۱` → `0` → re-add against `.cart-action--lg[data-cart-control]`!
- **Preserve guest wishlist button positioning:**
  - Never set `position: relative` directly on `.wishlist-toggle` (guests have no `.wishlist-toggle-form` wrapper!). Keep `.product-gallery__main > .wishlist-toggle-form` and `.product-gallery__main > .wishlist-toggle` at `position: absolute; z-index: 3; top: 14px; inset-inline-end: 14px;`.
- **No fake features or claims:**
  - Do **NOT** add placeholder stars, review counts, fake review sections, fake color/size pickers, or new policy claims. Keep the exact 3 existing perks in `.product-info__perks`.
- **Do NOT touch:** `public/assets/js/`, `src/controllers/`, `src/models/`, `database/`, `cart.php`, `checkout.php`, `/admin`, `/malek`, gold top announcement bar, mobile `.bottom-nav--glassy`, desktop header/nav, `deploy/`, or `.github/workflows/`.
- **Preserve font-size scale** (`body.storefront` `<= 14.5px`) and **zero horizontal overflow** at `360px`, `390px`, `768px`, and `1280px` (including with a long Persian product title in the breadcrumb and 6+ gallery thumbnails!).

---

## 3. Part A — Product Page (`src/views/pages/product.php` & `public/assets/css/style.css`)
Scope all product-page refinements under `body.storefront .product-page` (so no other page is inadvertently altered):

1. **Page spacing & breadcrumb:**
   - `.product-page { padding-block: 16px 32px; overflow: visible; }`
   - `.product-page .breadcrumb`: allow clean wrapping on narrow screens (`flex-wrap: wrap; min-width: 0; font-size: 12px; color: #685D73; gap: 6px;`), links `#4E2278`, current item `#1F1826` with `overflow-wrap: anywhere;`.
2. **Layout grid (`.product-detail`):**
   - Mobile: single column (`grid-template-columns: minmax(0, 1fr); gap: 18px; margin-top: 12px;`).
   - Desktop (`>= 900px`): `grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 32px; align-items: start;`.
   - Set `min-width: 0;` on both `.product-gallery` and `.product-info`.
   - Desktop sticky gallery (`>= 900px`): `.product-gallery { position: sticky; top: 96px; }`.
3. **Gallery (`.product-gallery`):**
   - `.product-gallery__main`: crisp, real-photo-first square frame matching Phase 5B (and Safari-safe!):
     - `display: block; position: relative; aspect-ratio: 1 / 1; min-height: 0; padding: 0; border-radius: 20px; background: #F6F3FA; border: 1px solid #E8E0F0; box-shadow: 0 2px 10px rgba(31, 24, 38, .04); overflow: hidden;` (removes the old radial gradient and heavy purple shadow).
     - `> img`: `position: absolute; inset: 0; width: 100%; height: 100%; max-width: none; object-fit: contain; padding: 20px; filter: none;` (removes the `58%` shrink and `drop-shadow` glow!).
     - In `product.php`, add class `product-gallery__main--svg` when `str_ends_with(strtolower((string) $mainImage['path']), '.svg')`; style `.product-gallery__main--svg > img { padding: 22%; }`.
     - Ensure `.product-gallery__main .product-card__badges` has `z-index: 2;` and the existing editorial pill styles (`.badge--hot` crisp white `#4E2278` border `#E2D6F0`, `.badge--new` `#F2ECF8` `#4E2278`, `.badge--discount` crisp red/rose with white text).
   - `.product-gallery__thumbs`: horizontal scroll row so 6+ images never cause horizontal page overflow:
     - `display: flex; flex-wrap: nowrap; gap: 8px; margin-top: 10px; overflow-x: auto; padding-bottom: 4px; scrollbar-width: thin;`
     - `.product-gallery__thumb`: `flex: 0 0 66px; width: 66px; height: 66px; border: 1.5px solid #E8E0F0; border-radius: 12px; background: #fff; padding: 6px;` (hover `border-color: #BFA9DF; transform: none;`, `.is-active` `border-color: #7E4FB8; background: #FAF8FC; box-shadow: 0 0 0 2px rgba(126, 79, 184, .16);`).
4. **Product info panel (`.product-info`):**
   - Crisp white card: `background: #fff; border: 1px solid #E8E0F0; border-radius: 18px; padding: 18px; box-shadow: 0 2px 10px rgba(31, 24, 38, .04); overflow: visible;` (`padding: 24px; border-radius: 20px;` at `>= 900px`).
   - **Brand (`.product-info__brand`):** in `product.php`, wrap in `<?php if (trim((string) ($product['brand'] ?? '')) !== ''): ?>` so empty brands never render an empty pill! Style as subtle formal plum pill: `background: #F2ECF8; color: #4E2278; border: 1px solid #E2D6F0; font-size: 11.5px; font-weight: 800; padding: 3px 12px; border-radius: 999px;`.
   - **Title (`.product-info__title`):** `#1F1826`, `font-weight: 900; line-height: 1.55; margin-top: 10px; overflow-wrap: anywhere;`.
   - **Meta row (`.product-info__meta`):** `padding-bottom: 12px; border-bottom: 1px solid #EDE6F5; margin-top: 10px; gap: 10px 14px; font-size: 12.5px;`. Style `.stock--in` as a soft green pill (`background: #EAF7F0; color: #246F49; border: 1px solid #CDEBD9; padding: 2px 10px; border-radius: 999px;`) and `.stock--out` as a soft red pill (`background: #FDECEC; color: #9E2A2A; border: 1px solid #F3B7B7; padding: 2px 10px; border-radius: 999px;`). Keep `.sku` `#685D73` with `<b>` `#1F1826`.
   - **Short description (`.product-info__short`):** in `product.php`, wrap in `<?php if (trim((string) ($product['short_description'] ?? '')) !== ''): ?>`. Style `#5E5369`, `line-height: 1.9; margin-top: 12px;`.
   - **Price box (`.product-info__price`):** highlighted soft plum surface matching Phase 5C's cart summary total:
     - `background: #F4EFFA; border: 1px solid #E8DFF3; border-radius: 14px; padding: 14px 16px; margin-top: 16px; gap: 8px 12px;`
     - `.price-old`: `#8A7E96`, `font-size: 13px;`.
     - In `product.php`, show `<?= fa_num($discount) ?>٪ تخفیف` on the inline price-box discount badge for RTL clarity (matching catalog cards).
     - `.price-now--lg`: **`#4E2278`**, `font-size: clamp(20px, 4.5vw, 24px); font-weight: 900; margin-inline-start: auto;`. (On narrow screens if wrapped, keep clean alignment.)
   - **Add-to-cart & stepper (`.cart-action--lg`):**
     - `.qty`: `border: 1px solid #DDD2EA; border-radius: 12px; background: #fff; min-height: 48px;`
     - `.qty__btn`: `background: #FAF8FC; color: #4E2278; width: 38px;` (hover `#F2ECF8`).
     - `.add-to-cart--lg .btn--primary`: `#7E4FB8` (hover `#633599`), `border-radius: 12px; min-height: 48px; font-weight: 800;`.
     - `.cart-stepper--lg`: `border-radius: 12px; min-height: 48px; border-color: #7E4FB8;`.
     - `.cart-stepper-bar__link`: `border-radius: 12px; min-height: 48px; border-color: #DDD2EA; color: #4E2278; background: #fff;` (hover `#F2ECF8`).
     - Mobile sticky bar (`@media (max-width: 899px)`): keep `position: sticky; bottom: calc(90px + env(safe-area-inset-bottom)); z-index: 20;` and refine inner card `.add-to-cart--lg, .cart-stepper-bar` to `border: 1px solid #E8E0F0; border-radius: 16px; background: rgba(255, 255, 255, .96); box-shadow: 0 8px 24px rgba(31, 24, 38, .12);`.
   - **Perks list (`.product-info__perks`):** keep the exact 3 existing items, styled cleanly (`display: grid; gap: 8px; margin-top: 18px; padding-top: 16px; border-top: 1px solid #EDE6F5;`, each `li` in `#FAF8FC` with `border: 1px solid #EDE6F5; border-radius: 12px; padding: 9px 12px; color: #4A4054; font-size: 12.5px; font-weight: 700;`, `svg` color `#4E2278`).
   - Also keep out-of-stock `.btn--ghost[disabled]` clean (`margin-top: 16px; border-radius: 12px; min-height: 46px; background: #F4F1F8; color: #685D73; border: 1px solid #E4DCEB;`).
5. **Description block (`.product-desc`):**
   - In `product.php`, wrap in `<?php if (trim((string) ($product['description'] ?? '')) !== ''): ?>` and render line breaks safely with `nl2br(e(trim((string) $product['description'])), false)`.
   - Style: `margin-top: 24px; background: #fff; border: 1px solid #E8E0F0; border-radius: 18px; padding: 20px; box-shadow: 0 2px 8px rgba(31, 24, 38, .04);` (`padding: 26px 28px;` at `>= 768px`), `h2` `#1F1826` (`margin-bottom: 12px; padding-bottom: 10px; border-bottom: 1px solid #EDE6F5;`), `p` `#4A4054; line-height: 2; max-width: 78ch; overflow-wrap: anywhere;`.
6. **Related products parity (`style.css` & `wishlist-tabs.css`):**
   - Add `.product-page` to the Phase 5B/5C editorial card selector `:is(.category-page,.products-page,.wishlist-page,.product-page)` in `style.css` so related product cards match the catalog & wishlist 100%!
   - Add `.product-page` to the compact heart selector `:is(.homepage,.home-search-results,.category-page,.products-page,.wishlist-page,.product-page) :is(.product-card,.home-product-card) .wishlist-toggle` in `wishlist-tabs.css` (keeping `position: relative` strictly on `.wishlist-toggle-form .wishlist-toggle` — and **NOT** touching `.product-gallery__main > .wishlist-toggle`, which stays its normal 42px gallery size!).
   - In `product.php`, remove the redundant `.section__eyebrow` line («پیشنهاد گیسو») above «محصولات مرتبط» so the heading stays clean and consistent with Phases 5B–5C.

---

## 4. Part B — Static / Standalone Pages (`public/assets/css/pages.css`)
Align `public/assets/css/pages.css` (contact, shipping/policy, info pages) with the editorial surfaces from Phases 5A–5C without changing any HTML templates:
- Replace glossy radial/diagonal gradients and heavy purple shadows on `.contact-card` (and `.policy-card` / info cards if present) with crisp `#fff`, `border: 1px solid #E8E0F0`, `border-radius: 18px`, `box-shadow: 0 2px 10px rgba(31, 24, 38, .04)` (hover `border-color: #C9B5E3; box-shadow: 0 8px 20px rgba(31, 24, 38, .08);`).
- `.contact-card__art`: soft `#F2ECF8`, `border: 1px solid #E6DCF2; border-radius: 18px; box-shadow: none;`, remove purple `drop-shadow` from `img`.
- `.page-eyebrow`: `background: #F2ECF8; color: #4E2278; border-color: #E2D6F0;`.
- Update any remaining pastel violet accents/focus rings to `#7E4FB8` / `#4E2278` / `rgba(126, 79, 184, .18)` and muted text to `#685D73`.
- Keep `.page-shell .breadcrumb` clean and wrapping safely (`flex-wrap: wrap;`).

---

## 5. Verification Checklist Before Opening PR
- [ ] **Scope check:** only `src/views/pages/product.php`, `public/assets/css/style.css`, `public/assets/css/wishlist-tabs.css`, and `public/assets/css/pages.css` modified. Zero edits to JS, controllers, models, `database/`, `cart.php`, `checkout.php`, `/admin`, `/malek`, `deploy/`, or `.github/workflows/`.
- [ ] **Gallery & wishlist hooks:** `.product-gallery__main > img` stays direct child; clicking thumbs switches the image cleanly; `.wishlist-toggle` stays `position: absolute` for guests on both `.product-gallery__main` and related `.product-card`s.
- [ ] **Mobile sticky & cart stepper:** `.product-info`, `.product-detail`, `.product-page` have NO `overflow: hidden` or `transform`; `.cart-action--lg[data-cart-control]` remains a direct child of `.product-info` and stays sticky above `.bottom-nav--glassy` on `390px`; stepper add/increment/decrement/remove still works.
- [ ] **Empty-field & long-text checks:** empty brand / short description / description are omitted cleanly; long Persian title and 6+ thumbnails cause zero horizontal overflow at `360px`, `390px`, `768px`, `1280px`.
- [ ] **No fake features:** zero fake ratings/stars, zero fake variants, zero new policy claims.
- [ ] **Checks:** `php -l src/views/pages/product.php` passes, and **`Phase 4A verification` (`phase4a`) is green** on the PR.
