# Phase 5A — Editorial Plum/Violet Palette & Desktop Navigation

## 1. Goal & Scope
Start the storefront visual upgrade (Phase 5) cleanly with **zero database changes, zero business-logic changes, and zero layout/visual changes to the mobile bottom navigation bar**.

This phase delivers three focused improvements on top of `main` (which already includes Phase 4G's lilac theme):

1. **Refine the storefront palette to a deeper, more formal plum/violet editorial look** (inspired by the client's updated catalog & cart mockups) and tone down heavy gradients/glowy shadows so the store feels like a refined, trustworthy beauty & fragrance retailer.
2. **Add full desktop navigation & a live cart icon (`>= 900px`)** (plus keep the floating support button accessible on desktop when enabled), fixing the current desktop gap where shoppers have no cart button, no inline navigation links, and no always-visible search bar once `.bottom-nav` hides at `900px`.
3. **Fix the desktop homepage rail alignment & 3D tilt/fade** (currently `.newest-rail`, `.category-rail`, and `.deal-rail` start from the center of the screen with half the right side empty and cards scaled/faded), plus mark the "دسته‌بندی‌ها" bottom tab active on `/products`.

---

## 2. Non-Negotiable Constraints (Do NOT Break)
- **Keep the top announcement bar (`.announcement-bar`) GOLD:**
  - Keep `--accent: #D9A46A`, `--accent-soft: #F2C6A0`, `--grad-gold: linear-gradient(135deg, #F2C6A0 0%, #D9A46A 100%)`, `.announcement-bar { background: var(--grad-gold); }`, and `.announcement-bar__item::after { color: #8A5A2B; }` **unchanged**.
- **Do NOT alter the mobile bottom tab bar (`.bottom-nav--glassy`) layout or styling (`< 900px`):**
  - Keep the exact 4 tabs (`خانه | دسته‌بندی‌ها | سبد خرید | حساب من`), glassy pill look, mobile cart badge position, and separate blue floating support button on mobile.
  - The **only** permitted change inside `src/views/partials/bottom-tabs.php` is adding `|| $tabPath === '/products'` to `$isCategoryTab`.
- **Keep the inline `+ 1 −` cart stepper & Add-to-Cart buttons intact** on all product cards and product detail pages.
- **Do NOT touch `/admin`, `/malek`, or `jalali-wheel-picker.css`** in this phase (they have a dedicated redesign in Phase 8). Also keep `src/views/pages/{maintenance,service-unavailable}.php`, `database/schema.sql`, `deploy/`, controllers, and models untouched.
- **Preserve font-size scale & mobile checkout geometry:**
  - `body.storefront` computed `fontSize` must stay `<= 14.5px`; `/admin` must stay `>= 14.5px`.
  - No horizontal overflow at `390px` viewport (or `1280px` / `900px` desktop).
- **Keep semantic colors & brand icons unchanged:**
  - Success green (`#2FA36B` / `#EAF7F0` / `#28784F`), warning amber (`#FFF8E6` / `#7A5600`), error red (`#E05252` / `#FDECEC` / `#F3B7B7` / `#9E2A2A` / `#B23A3A`).
  - Blue floating support FAB toggle and phone/WhatsApp/Instagram brand glows & SVGs; product/category 3D illustrations and photos.

---

## 3. Part A — Refined Editorial Plum/Violet Palette (Storefront CSS)

### Core `:root` tokens (`public/assets/css/style.css`)
All combinations below exceed WCAG AA (`>= 4.6:1`) and are mostly AAA:

| Token | New Value | Notes |
|---|---|---|
| `--bg` | `#FAF8FC` | Crisp, near-white editorial surface |
| `--bg-tint` | `#F2ECF8` | Soft muted lavender tint for pills/chips/sub-surfaces |
| `--card` | `#FFFFFF` | Pure white cards |
| `--primary` | `#7E4FB8` | Formal rich violet for primary buttons & accents (`5.68:1` vs white) |
| `--primary-dark` | `#633599` | Hover/focus/active violet (`8.40:1` vs white) |
| `--primary-deep` | `#4E2278` | Deep plum for wordmark, prices, links, headings (`11.51:1` vs white) |
| `--accent` | **`#D9A46A`** | **KEEP UNCHANGED** |
| `--accent-soft` | **`#F2C6A0`** | **KEEP UNCHANGED** |
| `--text` | `#1F1826` | Crisp dark plum-ink body text (`16.35:1` on `--bg`) |
| `--text-soft` | `#685D73` | Muted neutral-plum secondary text (`5.85:1` on `--bg`) |
| `--border` | `#E8E0F0` | Clean subtle hairline border |
| `--success` | **`#2FA36B`** | **KEEP UNCHANGED** |
| `--danger` | **`#E05252`** | **KEEP UNCHANGED** |
| `--grad-primary` | `linear-gradient(135deg, #8B5FC4 0%, #7344AD 100%)` | Subtle, restrained gradient (not overly bright/pastel) |
| `--grad-soft` | `linear-gradient(135deg, #F6F2FA 0%, #EEE7F6 100%)` | Very subtle neutral-lavender surface |
| `--grad-gold` | **`linear-gradient(135deg, #F2C6A0 0%, #D9A46A 100%)`** | **KEEP UNCHANGED** |
| `--shadow-sm` | `0 1px 4px rgba(31, 24, 38, .05)` | Restrained neutral shadow |
| `--shadow-md` | `0 6px 20px rgba(31, 24, 38, .07)` | Soft editorial elevation |
| `--shadow-lg` | `0 16px 40px rgba(31, 24, 38, .10)` | Modal/panel shadow |
| `--shadow-btn` | `0 4px 12px rgba(99, 53, 153, .20)` | Subtle button depth (no heavy neon glow) |
| `::selection` | `#E4D7F5` | Crisp selection highlight |

### Key storefront updates (toned-down, refined look)
Update hardcoded pastel-lilac hexes/heavy shadows in storefront CSS files (`style.css`, `homepage.css`, `wishlist-tabs.css` *excluding `.bottom-nav--glassy` visual changes*, `categories.css`, `pages.css`, `cart.css`, `checkout.css`, `account.css`, `auth.css`) to match the refined palette above:
- **Site header (`.site-header`):** crisp white `rgba(255, 255, 255, .96)`, subtle `border-bottom: 1px solid #E8E0F0`, light shadow `0 2px 12px rgba(31, 24, 38, .04)`.
- **Wordmark (`.brand-wordmark > span`):** solid or very subtle deep plum (`color: #4E2278;` / `linear-gradient(135deg, #4E2278, #6B36A0)`), `small` (`BEAUTY`) `#685D73`.
- **Primary buttons (`.btn--primary`, `.login-link`, `.home-add-button`, `.home-cta`, `.auth-button`, `.checkout-pill-btn--primary`, `.account-button`):** solid `#7E4FB8` (or `var(--grad-primary)`), hover `#633599`, crisp `#FFFFFF` text, and subtle neutral-violet shadow `0 4px 12px rgba(99, 53, 153, .18)` (avoid strong glow halos).
- **Eyebrow pills:**
  - `.eyebrow` (`homepage.css`): `background: #F2ECF8; color: #4E2278;` (restrained, editorial soft pill; `9.94:1` contrast) — and verify `.account-heading .eyebrow` stays `background: #F2ECF8; color: #4E2278;` (fully legible!).
  - `.eyebrow--light` (inside `.deals-section`): `background: #5E2E8C; color: #FFFFFF;` (`9.35:1`).
- **Deals section (`.deals-section`):** soft, refined band `background: linear-gradient(180deg, #F1EBF8 0%, #E6DCF2 100%);` (remove the strong decorative glow circles or lower their opacity to `.12`), heading & `h2` `#2F1947`, `.deals-mark` `background: #FFFFFF; color: #4E2278; border: 1px solid #DDD0EC;` (clean, crisp, no heavy tilt if desired, or keep slight rotation).
- **Cards (`.home-product-card`, `.product-card`, `.home-category-card`, `.assurance-card`, `.categories-directory__card`, `.glass-card`, `.account-card`):** pure `#FFFFFF` bg, subtle `1px solid #E8E0F0` border, restrained neutral shadow `0 4px 14px rgba(31, 24, 38, .05)` (reduce the strong pink/purple drop-shadows and radial gloss gradients).
- **Discount badge (`.home-product-card__discount`, `.badge--discount`):** `#5E2E8C` bg with `#FFFFFF` text (crisp editorial pill).
- **Prices (`.home-product-card__prices strong`, `.price-now`, `.cart-summary__total strong`, `.checkout-total-row--grand strong`):** `#4E2278`.
- **Inline cart stepper (`.cart-stepper`):** border `#7E4FB8`, bg `#FAF8FC`, `.cart-stepper__btn` color `#4E2278`, hover `#F2ECF8`, active `#E6DCF2`, `.is-remove` stays `#B23A3A`.
- **Deal countdown (`.deal-countdown`):** bg `#F2ECF8`, color `#4E2278`.
- **Story highlight ring (`.story-highlight__ring`):** subtle formal plum ring `conic-gradient(from 210deg, #D9C9EC, #7E4FB8, #4E2278, #BFA6DF, #D9C9EC)` with light shadow.
- **Wishlist toggle (`.wishlist-toggle`):** subtle border `#E4DAEE`, color `#5E2E8C`, saved `.is-saved` color `#4E2278` on `#F2ECF8`, minimal shadow.
- **Footer (`.site-footer`):** deep dark plum `background: #1E1028;` (or `linear-gradient(180deg, #22122D, #190D22)`), crisp light lavender text (`#F4EFF9`, `#CFC2DC`, `#A897BA`), footer wordmark `#F4EFF9` → `#CDB9E6`.
- **Checkout bank card (`.checkout-bank`):** rich formal plum `linear-gradient(135deg, #3D1A60 0%, #633599 58%, #8556BD 100%)` with restrained shadow `0 10px 24px rgba(61, 26, 96, .20)`.
- **Favicon (`public/assets/img/favicon.svg`):** update gradient to `#9A6ED1` → `#7E4FB8` → `#4E2278` so the browser tab matches the deeper plum brand.

> **Important:** In `public/assets/css/wishlist-tabs.css`, keep the mobile `.bottom-nav.bottom-nav--glassy` (`@media (max-width: 899px)`) styling untouched as requested by the client (only optionally refine `.bottom-nav__badge` bg to `#5E2E8C` if desired — better yet, leave `.bottom-nav--glassy` 100% untouched!).

---

## 4. Part B — Desktop Header, Navigation & Live Cart Badge (`>= 900px`)

### 1. `src/views/partials/header.php`
Compute the current route path (same clean helper logic as `bottom-tabs.php`) and `$cartCount = Cart::countForCurrentKey();`.
Add **desktop-only** navigation, search, and cart elements **without changing the mobile markup or behavior** (`#menuBtn`, `#searchToggle`, `#headerSearch`, `#mobileMenu`, `#menuOverlay` remain intact for `< 900px`):

- **Desktop inline nav (`.desktop-nav`):** hidden below `900px`, displayed as a single horizontal row on `>= 900px` (`white-space: nowrap`):
  - `خانه` → `url('/')` (class `is-active` when path is `/`)
  - `دسته‌بندی‌ها` → `url('/categories')` (class `is-active` when path is `/categories` or starts with `/category/`)
  - `همه محصولات` → `url('/products')` (class `is-active` when path is `/products` or starts with `/product/`)
- **Desktop always-visible search (`.header-search--desktop`):** separate `<form action="<?= e(url('/')) ?>" method="get" role="search">` hidden below `900px`, shown inline on `>= 900px` (avoids fighting the `[hidden] { display: none !important; }` rule used by the mobile toggle `#headerSearch`). Give the input a distinct ID (`id="desktopSearchInput"` with a matching `visually-hidden` `<label for="desktopSearchInput">`) to avoid duplicate IDs in the DOM. Preserve the current `q` value with `e(...)`. Use a clean `placeholder="جستجو در محصولات و برندها…"` and a submit button with the existing search SVG.
- **Desktop cart link (`.header-action.header-action--cart.header-action--desktop-cart`):** visible **only** at `>= 900px` (hidden `< 900px` so mobile doesn't duplicate the bottom tab bar's cart icon), visible for **both guests and signed-in users**, linking to `url('/cart')`:
  ```php
  <a class="header-action header-action--cart header-action--desktop-cart" href="<?= e(url('/cart')) ?>" aria-label="سبد خرید" title="سبد خرید">
      <span class="header-cart__icon-wrap" data-cart-badge-wrap data-badge-class="header-cart__badge">
          <!-- cart SVG matching bottom-tabs.php -->
          <?php if ($cartCount > 0): ?><span class="header-cart__badge" data-cart-badge><?= fa_num($cartCount) ?></span><?php endif; ?>
      </span>
      <span class="header-action__label">سبد خرید</span>
  </a>
  ```
- **Desktop header layout (`@media (min-width: 900px)` in `homepage.css`):**
  - Hide `.header__menu-btn` and `.header__search-toggle` (and ensure `.header-search:not(.header-search--desktop)` stays hidden on desktop so an opened mobile popover can't linger after resize).
  - Use a clean balanced RTL single-row grid inside `.header-main` (`min-height: 76px; gap: 18px;`):
    - Start (right in RTL): `.brand-wordmark` (`justify-self: start; align-items: flex-start;`)
    - Next: `.desktop-nav` (clean links with subtle bottom/pill active indicator in `#4E2278`)
    - Middle: `.header-search--desktop` (`flex: 1` / `minmax(180px, 360px)`, `#F5F1FA` bg, `1px solid #E8E0F0` border, rounded pill/14px, purple focus ring)
    - End (left in RTL): `.header__actions` (wishlist if signed in, desktop cart with live badge, account menu or `ورود / ثبت‌نام` button)
  - Verify at **both `900px`, `1024px`, `1280px`, and `1440px`** that the header stays on **one clean row** with zero wrapping or horizontal overflow (e.g., hide `.header-action__label` on `.header-action--desktop-cart` between `900px` and `1079px` if tight, and show it at `>= 1080px`).
  - Style `.header-cart__icon-wrap` (`position: relative; display: inline-flex;`) and `.header-cart__badge` **outside** `@media (max-width: 899px)` (e.g. `position: absolute; top: -6px; inset-inline-end: -7px; min-width: 18px; height: 18px; padding: 0 4px; border-radius: 999px; background: #5E2E8C; color: #fff; font-size: 10px; font-weight: 900; display: grid; place-items: center; line-height: 1; border: 2px solid #fff;`).

### 2. `public/assets/js/app.js`
Inside `updateCartBadges(count)`, keep updating all `[data-cart-badge-wrap]` elements, and use the wrap's configured badge class so the desktop header badge gets `.header-cart__badge` while the mobile bottom tab badge keeps `.bottom-nav__badge`:
```js
badge.className = wrap.dataset.badgeClass || 'bottom-nav__badge';
```
*(No `innerHTML` — keep `document.createElement('span')` and `textContent`.)*

### 3. Floating support button on desktop (`public/assets/css/support-fab.css`)
When `support_fab_enabled` is turned on in `/malek`, the button should also be usable on desktop (`>= 900px`) in the bottom-end corner (`inset-inline-end: 22px; bottom: 22px;`):
- Move the shared `.support-fab`, `.support-fab__toggle`, `.support-fab__menu`, `.support-fab__item` rules out of `@media (max-width: 899px)` so desktop renders the exact same round blue FAB & expanding channel menu.
- Keep `body.has-support-fab .bottom-nav.bottom-nav--glassy { inset-inline-end: 72px; }` and the tight mobile offset (`inset-inline-end: 8px; bottom: calc(7px + env(safe-area-inset-bottom));`) **strictly inside** `@media (max-width: 899px)`.
- Replace `@media (min-width: 900px) { .support-fab { display: none; } }` with:
  ```css
  @media (min-width: 900px) {
      .support-fab {
          inset-inline-end: 22px;
          bottom: 22px;
      }
  }
  ```

---

## 5. Part C — Desktop Homepage Alignment & Bottom-Tab Active Route
1. **Desktop homepage rails (`@media (min-width: 900px)` in `public/assets/css/homepage.css`):**
   - Stop starting rails in the middle of the desktop screen and disable the 3D scale/fade effect on desktop so cards look crisp, straight, and RTL-aligned:
     - `.category-rail`: `display: grid; grid-template-columns: repeat(auto-fill, minmax(175px, 1fr)); gap: 16px; padding-inline: 0; overflow: visible;`
     - `.newest-rail`: `display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 18px; padding-inline: 0; overflow: visible;` (and `repeat(3, minmax(0, 1fr))` or `4` at `>= 1080px` — use `repeat(3, minmax(0, 1fr))` at `900px–1079px` and `repeat(4, minmax(0, 1fr))` at `>= 1080px` so cards never look cramped). Inside `.newest-rail`, set `.home-product-card { flex: initial; width: 100%; }`. Inside `.category-rail`, set `.home-category-card { flex: initial; width: 100%; }`.
     - `.deal-rail`: `padding-inline: 2px; gap: 16px; justify-content: flex-start;` (keeps horizontal scrolling cleanly if many deals exist, starting neatly from the right edge in RTL with zero empty gap on the right).
     - Reset the JS depth transform/opacity on desktop:
       ```css
       .category-rail .home-category-card,
       .deal-rail .home-product-card,
       .newest-rail .home-product-card {
           transform: none !important;
           opacity: 1 !important;
       }
       ```
     - Hide `.section-hint` («برای دیدن همه، افقی بکشید») inside the categories section at `>= 900px` since it's now a grid, not a swipe rail (add a quick check so mobile still shows it).
   - Also in `public/assets/js/app.js`, inside `updateRailDepth()`, short-circuit (and skip modifying inline vars) when `window.matchMedia('(min-width: 900px)').matches` so we don't waste scroll frames on desktop.
2. **Bottom tab active state (`src/views/partials/bottom-tabs.php`):**
   - Change `$isCategoryTab` to also match `/products` (and `/product/` if helpful — keep `/products` and `/category/`):
     ```php
     $isCategoryTab = $tabPath === '/categories' || $tabPath === '/products' || str_starts_with($tabPath, '/category/');
     ```

---

## 6. Verification Checklist Before Opening PR
- [ ] **No DB, controller, model, admin/owner, or deploy edits.**
- [ ] **Gold announcement bar intact** (`--grad-gold`, `--accent`, `--accent-soft`, `#8A5A2B`).
- [ ] **Mobile (`390px`) check:** header unchanged (no duplicate cart icon), `.bottom-nav--glassy` visually unchanged, `/products` highlights the "دسته‌بندی‌ها" tab, support FAB stays next to the bottom bar, no horizontal overflow on `/`, `/products`, `/cart`, `/checkout`.
- [ ] **Desktop (`900px`, `1280px`, `1440px`) check:** single-row header with logo, 3 nav links, search box, live cart icon with badge (updates via AJAX add/stepper/remove!), wishlist (signed-in), and account/login; no horizontal overflow; categories & newest products form crisp RTL-aligned grids starting from the right edge with no 3D tilt/fade; support FAB appears neatly at bottom-left (`inset-inline-end: 22px; bottom: 22px;`) when enabled.
- [ ] **Account page eyebrow & deals heading legibility:** `.account-heading .eyebrow` has `#4E2278` text on `#F2ECF8` background; `.deals-section` heading is `#2F1947` on `#F1EBF8`.
- [ ] **Checks:** `php -l` on edited PHP files, `node --check public/assets/js/app.js`, no `innerHTML` added in `app.js`, and **`Phase 4A verification` (`phase4a`) is green** on the PR.
