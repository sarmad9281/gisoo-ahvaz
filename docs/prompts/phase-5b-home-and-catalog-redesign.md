# Phase 5B — Homepage, Categories & Catalog Editorial Redesign

## 1. Goal & Scope
Upgrade the visual presentation and mobile/desktop usability of the **Homepage (`/`), Categories directory (`/categories`), Category listing (`/category/{slug}`), All Products (`/products`), and Homepage Search results (`/?q=...`)** to match the clean, restrained, photo-first editorial style established in Phase 5A (using the client's updated catalog mockup as visual reference — *ignoring all AI-garbled text inside the mockup images*).

This phase is **purely frontend/template polish** — **zero database changes, zero controller/model changes, zero admin/owner changes, and zero fake/placeholder features**.

---

## 2. Non-Negotiable Constraints (Do NOT Break)
- **Do NOT add fake ratings/stars or non-functional filter buttons.** Real reviews & star ratings come in Phase 6, and real filters come in Phase 7B. Only keep the real working sort dropdown (`newest`, `popular`, `cheapest`, `expensive`) and real search.
- **Keep the inline `+ 1 −` cart stepper & Add-to-Cart buttons intact** on every `.product-card` and `.home-product-card` (do not remove or rename `data-cart-control`, `data-cart-add-form`, `data-cart-stepper`, `data-product-id`, `data-stock`, `data-current-qty`, `form.add-to-cart`, `form[data-ajax-cart]`, `.product-card`, `.home-product-card`, or `.cart-action`).
- **Keep the gold top announcement bar (`.announcement-bar`), the mobile bottom tab bar (`.bottom-nav--glassy`), the desktop header/nav from Phase 5A, and the floating support FAB untouched.**
- **Do NOT change existing CSS/JS selectors relied upon by `app.js` or Playwright tests** (`.product-card`, `.home-product-card`, `#categoryRail`, `.deal-rail`, `.newest-rail`, `.story-highlight`, `.wishlist-toggle`, `form.add-to-cart`, `[data-countdown]`, `[data-cart-control]`, etc.).
- **Preserve banner `object-fit: contain`** (Phase 4E requirement — banners must never be cropped).
- **Do NOT touch `/admin`, `/malek`, `/cart`, `/checkout`, `/account`, `/auth`, `/product/{slug}`, `database/`, `deploy/`, `src/controllers/`, `src/models/`, or `.github/workflows/`.** (Do not add temporary CI workflow files.)
- **Do NOT add `innerHTML` anywhere in JS** (in fact, JS changes should not be needed in this phase).
- **Preserve font-size scale & zero horizontal overflow** at `390px`, `768px`, `1024px`, and `1280px`.

---

## 3. Part A — Clean, Photo-First Banner (`src/views/partials/home-banner.php` & `homepage.css`)
Currently `home-banner.php` uses bulky inline styles and prints a large tinted box with a lone «مشاهده» button underneath even when the banner has no title or subtitle (because the whole image is already wrapped in `<a>`).

- Move the inline styles into clean classes in `public/assets/css/homepage.css` (`.home-banner`, `.home-banner__card`, `.home-banner__media`, `.home-banner__caption`, `.home-banner__text`):
  - `.home-banner`: `margin-block: 14px 20px;` (inside `.container`).
  - `.home-banner__card`: clean white/soft `#F6F3FA` surface, `border: 1px solid #E8E0F0; border-radius: 18px; overflow: hidden; box-shadow: 0 2px 10px rgba(31, 24, 38, .04);` (no thick puffy padding when there is no caption — use `padding: 0` or a slim `8px` frame on the media).
  - `.home-banner__media img`: keep **`display: block; width: 100%; height: auto; max-height: min(62vh, 520px); object-fit: contain; margin: 0 auto;`** (never cropped!).
  - **Caption rule:** only render `.home-banner__caption` when `!empty($banner['title']) || !empty($banner['subtitle'])`. Inside `.home-banner__caption`, lay out title/subtitle on one side and the `مشاهده` button (if `$safeBannerLink !== null`) neatly aligned on the other side (`display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 18px; background: #fff; border-top: 1px solid #E8E0F0;`).
  - When a banner has **no** title and **no** subtitle, the linked `<a>` wrapping the image makes the whole banner clickable cleanly with **no** empty bottom bar or stray `مشاهده` button.

---

## 4. Part B — Unified Editorial Product Cards (`.product-card` & `.home-product-card`)
Currently `.product-card__media img` is shrunk to `width: 62%; max-height: 130px;` with a heavy purple `drop-shadow(...)`, `rotate(-2deg)` on hover, and a radial gloss gradient. Make both `.product-card` (in `style.css`) and `.home-product-card` (in `homepage.css`) crisp, uniform, modern, and aligned across every row:

- **Card container:**
  - `min-width: 0; background: #fff; border: 1px solid #E8E0F0; border-radius: 16px; overflow: hidden; box-shadow: 0 2px 8px rgba(31, 24, 38, .04); transition: border-color .18s ease, box-shadow .18s ease, transform .18s ease;`
  - Subtle hover: `transform: translateY(-2px); border-color: #D2C1E8; box-shadow: 0 8px 20px rgba(31, 24, 38, .08);`
- **Media frame (`.product-card__media`, `.home-product-card__image`):**
  - Clean neutral-lavender backdrop `#F6F3FA` (no radial gloss or purple drop-shadow!).
  - `aspect-ratio: 1 / 1;` on `.product-card__media` (and on `.home-product-card__image`, replace fixed `height` with `aspect-ratio: 1 / 1; height: auto;` so every card image has a balanced square proportion on both mobile and desktop).
  - Image styling: `width: 100%; height: 100%; max-height: none; object-fit: contain; padding: 10px; filter: none; transition: transform .25s ease;` (keeps real product photos large, sharp, and never cropped, while avoiding clipping transparent PNGs or fallback SVGs). On card hover: subtle `transform: scale(1.03);` (no `-2deg` tilt!).
  - If the image path ends with `.svg` (add modifier class `--svg` on the media wrapper in `product-card.php` and `home-product-card.php` when `str_ends_with(strtolower($image), '.svg')`), use `padding: 22%;` so fallback 3D icons sit gracefully centered instead of touching the edges.
- **Badges (top-start corner) & wishlist heart (top-end corner):**
  - Restrained compact pills (`font-size: 10px; font-weight: 800; padding: 3px 8px; border-radius: 999px;`):
    - Discount: `#5E2E8C` bg, `#fff` text. Also fix the RTL percent sign order in `home-product-card.php` line 18 from `٪<?= e(fa_num($realDiscountPercent)) ?> تخفیف` to `<?= e(fa_num($realDiscountPercent)) ?>٪ تخفیف` to match `product-card.php`.
    - Featured (`پرفروش`): clean crisp white pill (`background: rgba(255,255,255,.94); color: #4E2278; border: 1px solid #E2D6F0;`) — no heavy gold/orange gradient on every card.
    - New (`جدید`): `background: #F2ECF8; color: #4E2278; border: 1px solid #E2D6F0;`.
  - Keep `.wishlist-toggle` positioned cleanly in the top-end corner (`width: 34px; height: 34px;` on narrow cards `< 480px` so it doesn't crowd small 2-column mobile photos, `38px` on larger screens; white frosted circle `rgba(255,255,255,.92)`, `1px solid #E8E0F0`). Keep an accessible touch target (`min-width`/`min-height` or `::after` tap padding if appropriate — `36px` visual with `inset: -4px` tap helper is great).
  - Out-of-stock overlay (`.product-card__out` and add subtle disabled pill if `$stock === 0` on `.home-product-card` if missing): clean frosted pill `ناموجود` (`rgba(250, 248, 252, .80)`, `#5C5168`).
- **Card body (`.product-card__body`, `.home-product-card__body`):**
  - Tight, clean vertical rhythm (`padding: 10px 11px 12px;` on `< 480px`, `12px 14px 14px;` on `>= 480px`; `gap: 4px; flex: 1; display: flex; flex-direction: column; min-width: 0;`).
  - Brand: muted neutral-plum `#7A6E86`, `font-size: 10.5px; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;` (render empty space gracefully only if brand is non-empty, or `min-height: 1.4em` to keep adjacent rows aligned).
  - Product title: dark `#1F1826`, `font-size: 12.5px;` (`13px` on `>= 768px`), `font-weight: 800; line-height: 1.6;`, clamped to 2 lines (`display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; min-height: 3.2em;`) so titles align horizontally across rows.
  - Price row: `margin-top: 2px; display: flex; flex-wrap: wrap; align-items: baseline; gap: 6px;`:
    - Old price (`del`): `#9488A0`, `font-size: 10.5px;`.
    - Current price: `#4E2278`, `font-size: 13.5px;` (`14.5px` on `>= 768px`), `font-weight: 900;`.
  - Low-stock notice (`.product-card__stock`, `.home-product-card__stock`): subtle warm-amber/crimson `font-size: 10.5px; font-weight: 700; color: #9E4A2A;`.
  - Action area (`.cart-action`, `.add-to-cart`, `.home-add-button`): **`margin-top: auto; padding-top: 8px;`** so every Add-to-Cart button and `+ 1 −` stepper sits flush along the exact same baseline across a row! Use crisp `border-radius: 11px; min-height: 38px; font-size: 11.5px; font-weight: 800;` on both `.product-card` buttons and `.cart-stepper--card` / `.cart-stepper--home` so they look identical across home and catalog pages.

---

## 5. Part C — Category, All-Products & Categories Directory Pages
Model the header & grid cleanly after the catalog mockup (compact, structured, RTL-first):

1. **Category page (`src/views/pages/category.php`) & All Products page (`src/views/pages/products.php`):**
   - Replace the oversized gradient `.category-hero` box (88px icon + heavy border/shadow) with a **compact editorial header** (`.catalog-head` or restyled `.category-hero` + `.products-head`):
     - Clean breadcrumb at top: `خانه ‹ دسته‌بندی‌ها ‹ نام دسته` (on `category.php`) and `خانه ‹ همه محصولات` (on `products.php`).
     - Title row: `<h1>` (`clamp(20px, 4vw, 28px)`, `#1F1826`, `font-weight: 900`) with the product count inline right beside it in muted text (e.g. `(۶ محصول)`), and optional concise description below if non-empty.
     - No huge glowing icon box pushing products below the fold on mobile (if desired, show a tiny subtle `32px` category icon next to `<h1>` on `category.php` only, or omit to match the ultra-clean catalog mockup).
   - **Mobile-only inline search bar** (above or right below the compact breadcrumb on `category.php` and `products.php`, hidden at `>= 900px` because desktop already has `.header-search--desktop`): clean pill/rounded input (`background: #fff; border: 1px solid #E4DAEE; border-radius: 12px;`) submitting to `url('/')` with `name="q"`, placeholder `جستجو در نام محصول یا برند…`, distinct `id` (`catalogSearchInput` with matching `visually-hidden` label).
   - **Toolbar (`.toolbar`):** clean horizontal strip (`padding: 10px 0 14px; border-bottom: 1px solid #EDE6F5; margin: 12px 0 16px;`) showing the count (or sort select stretched nicely on mobile as a crisp bordered pill `مرتب‌سازی: جدیدترین`, matching the mockup's clean outlined control).
   - **Responsive `.product-grid` (`style.css`):**
     - `< 480px`: `grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px;`
     - `>= 480px`: `grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px;`
     - `>= 768px`: `grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px;`
     - `>= 1080px`: `grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 18px;`
     *(Check existing `@media` rules in `style.css` so no older `.product-grid` rule overrides these widths.)*
   - Also keep `body.storefront .category-page` / `.products-page` / `.categories-directory` padded cleanly at the bottom (`padding-bottom: 24px`) with comfortable breathing room above the footer and mobile bottom nav.
2. **Categories directory (`src/views/pages/categories.php` & `public/assets/css/categories.css`):**
   - Refine `.categories-directory__heading` to the same clean editorial header style (add breadcrumb `خانه ‹ دسته‌بندی‌ها` if desired, keep crisp title and subtitle).
   - Refine `.categories-directory__card` & `.home-category-card`: pure `#fff`, `1px solid #E8E0F0`, `border-radius: 16px`, remove radial gloss gradients and purple drop-shadows on `.categories-directory__art` / `.home-category-card__art` (use flat `#F6F3FA` square/rounded-2xl art container with subtle `padding`), clean hover (`border-color: #D2C1E8; transform: translateY(-2px);`).
   - Grid: 2 columns on mobile (`gap: 10px`), 3 on tablet (`>= 640px`), 4 on medium (`>= 900px`), 5 on wide (`>= 1120px`, or `repeat(auto-fill, minmax(185px, 1fr))`).

---

## 6. Part D — Homepage Sections Polish (`public/assets/css/homepage.css`)
- **Section headings (`.home-section-heading`):** refined rhythm (`margin-bottom: 14px` mobile, `18px` desktop), crisp dark `h1/h2` (`clamp(18px, 3.6vw, 24px)`, `#1F1826`), compact soft `.eyebrow` (`#F2ECF8` / `#4E2278`), clean `.text-link` (`#4E2278`, hover underline).
- **Homepage section spacing (`.home-section`):** trim excessive vertical gaps (`padding-block: 20px 24px` mobile, `28px 34px` desktop) so the storefront feels cohesive and dense like a real e-commerce site rather than having huge empty gaps.
- **Mobile horizontal rails (`.deal-rail`, `.newest-rail`, `.category-rail`):** keep them horizontally scrollable on `< 900px`, refine card widths (`188px`–`200px` for `.home-product-card` on `< 900px` so the next card peeks in invitingly as a scroll cue), and ensure `.home-search-results__grid` uses `repeat(2, minmax(0, 1fr)); gap: 10px;` on mobile and `3`/`4` columns on tablet/desktop.
- **Deals section (`.deals-section`):** keep the soft editorial band `#F1EBF8` → `#E6DCF2` (with `#2F1947` heading, `#5E2E8C` pill eyebrow, clean crisp white `.deals-mark` `٪` without heavy rotation), comfortable padding (`22px 0 20px`).
- **Assurance / trust cards (`.assurance-section`, `.assurance-card`):** crisp white cards, `1px solid #E8E0F0`, `border-radius: 14px`, `#F4EFFA` icon container (`border-radius: 12px`), strong title `#1F1826`, subtitle `#685D73`, restrained shadow `0 2px 8px rgba(31, 24, 38, .03)`.

---

## 7. Verification Checklist Before Opening PR
- [ ] **Scope check:** only storefront templates/CSS for Phase 5B touched (`home-banner.php`, `home-product-card.php`, `product-card.php`, `category.php`, `products.php`, `categories.php`, `style.css`, `homepage.css`, `categories.css`, `wishlist-tabs.css` if tweaking mobile heart size). Zero DB, controller, model, admin/owner, cart/checkout/account/auth, deploy, or `.github/workflows/` changes.
- [ ] **No fake features:** zero hardcoded stars, review counts, or non-working filter buttons/chips added.
- [ ] **Banner check:** `object-fit: contain` preserved; banner without title/subtitle shows no stray bottom bar or «مشاهده» button; banner with title/subtitle renders a neat caption row.
- [ ] **Card check:** `.product-card` and `.home-product-card` images are square, crisp, uncropped (`object-fit: contain`), and free of purple drop-shadows/tilt; SVG fallbacks have comfortable padding; buttons and `+ 1 −` steppers remain present and aligned on the same baseline across rows; RTL percent sign is `۲۰٪ تخفیف` consistently.
- [ ] **No duplicate IDs:** mobile inline search bar uses `catalogSearchInput` (distinct from `#headerSearchInput` and `#desktopSearchInput`).
- [ ] **Invariants preserved:** gold announcement bar untouched, mobile `.bottom-nav--glassy` untouched, desktop header/nav from Phase 5A intact, `body.storefront` font-size `<= 14.5px`, no horizontal overflow at `390px` / `768px` / `1024px` / `1280px`.
- [ ] **Checks:** `php -l` on all edited `.php` files, and **`Phase 4A verification` (`phase4a`) is green** on the PR.
