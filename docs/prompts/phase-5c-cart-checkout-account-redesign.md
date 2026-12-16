# Phase 5C — Cart, Checkout, Account, Auth & Wishlist Editorial Redesign

## 1. Goal & Scope
Bring the remaining storefront customer-journey pages — **Cart (`/cart`), Checkout (`/checkout`), Order Success (`/order/success/{no}`), Account (`/account*`), Auth (`/auth`, `/auth/forgot`), and Wishlist (`/wishlist`)** — into full visual harmony with the clean, restrained editorial plum/violet style from Phases 5A and 5B (using the client's updated cart mockup as primary visual reference for `/cart`).

This phase is **purely frontend/CSS polish** (with minimal markup tweaks in `src/views/pages/cart.php` only). **Zero database changes, zero controller/model changes, zero checkout flow/logic changes, zero admin/owner changes, and zero changes to `src/views/pages/checkout.php` or `public/assets/js/`.**

---

## 2. Non-Negotiable Constraints (Do NOT Break)
- **Do NOT touch `src/views/pages/checkout.php`, `src/views/pages/order-success.php`, `src/views/partials/order-payment.php`, or `public/assets/js/checkout.js`.** Restyle checkout and order-success **strictly through `public/assets/css/checkout.css`**.
- **Preserve all Playwright-asserted text, forms, and selectors in `src/views/pages/cart.php`:**
  - Keep the exact subtitle text format: `<?= fa_num($cartCount) ?> کالا در سبد شما`
  - Keep `.cart-item`, `.cart-item--unavailable`, `کالای غیرفعال یا پنهان`, `تعداد نگه‌داشته‌شده: ...`, and the out-of-stock / quantity-exceeds-stock notices and `/cart/update` fix button intact.
  - Keep `form[action="/cart/remove"] button` (with `csrf_field()`, `item_id`, `return_to`, and its accessible `aria-label`).
  - Keep `.cart-summary__total strong` containing `<?= toman($cartSubtotal) ?>`.
  - Keep `form[action="/cart/clear"]` and `form[action="/cart/update"]` (with `csrf_field()`, `name="quantity"`, `return_to`) untouched in behavior.
- **Preserve checkout mobile `390px` geometry:**
  - `.checkout-summary` and `.checkout-main-col` must stay full-width (`>= 340px` wide at `390px` viewport) with **zero horizontal overflow**. Do not add side margins, extra nesting padding, or side-by-side grid columns on mobile `< 768px`.
- **Keep semantic colors & secondary buttons intact:**
  - Success green (`#2FA36B` / `#EAF7F0` / `#28784F` / `#3F9C6E`), warning amber (`#FFF8E6` / `#7A5600`), error red (`#E05252` / `#FDECEC` / `#F3B7B7` / `#9E2A2A` / `#B23A3A`).
  - Keep `.account-button--light` white with `#4E2278` text (never overridden by `.account-button` — always use `:not(.account-button--light)`).
  - Keep `.auth-button--secondary` white with `#4E2278` text (always use `:not(.auth-button--secondary)`).
- **Do NOT touch:** the gold top announcement bar, mobile `.bottom-nav--glassy`, desktop header/nav from Phase 5A, floating support FAB, `/admin`, `/malek`, `/product/{slug}` (Phase 5D), `database/`, `src/controllers/`, `src/models/`, `deploy/`, or `.github/workflows/`.
- **Do NOT add temporary CI workflow files.**
- **Preserve font-size scale** (`body.storefront` `<= 14.5px`) and **zero horizontal overflow** at `360px`, `390px`, `768px`, and `1280px`.

---

## 3. Part A — Cart Page (`src/views/pages/cart.php` & `public/assets/css/cart.css`)
Model `/cart` cleanly after the client's cart mockup (crisp white cards, subtle hairline borders, no heavy glass blur or glow shadows, prominent highlighted payable total row):

1. **Header (`.cart-page__head`):**
   - Add a clean compact breadcrumb above the heading: `خانه ‹ سبد خرید`.
   - Show a compact heading group with a subtle square-rounded cart icon chip (`40px × 40px`, `background: #F2ECF8; color: #4E2278; border-radius: 12px;`), `<h1>سبد خرید</h1>` (`clamp(20px, 4vw, 28px)`, `#1F1826`), and subtitle `<?= fa_num($cartCount) ?> کالا در سبد شما` (`#685D73`, `13px`) — keep the exact Persian string for Playwright!
   - Keep the «خالی‌کردن سبد» button neatly aligned on the opposite side (subtle muted `#7A6E86`, hover `#B23A3A`).
2. **Cart item cards (`.cart-item`):**
   - Pure `#fff`, `border: 1px solid #E8E0F0; border-radius: 16px; box-shadow: 0 2px 8px rgba(31, 24, 38, .04); backdrop-filter: none;`.
   - Square-rounded product thumbnail (`.cart-item__image`): `#F6F3FA` bg, `border-radius: 12px; padding: 6px;` (`padding: 18%` if SVG fallback — add `cart-item__image--svg` when `str_ends_with(strtolower($image), '.svg')`), `width: 88px; height: 88px;` on mobile (`68px` on `<= 360px`, `104px` on `>= 760px`), `object-fit: contain`.
   - Title (`.cart-item__name`): `#1F1826`, `font-weight: 800`, `line-height: 1.65`, hover `#4E2278`.
   - Brand (`.cart-item__brand`): `#7A6E86`, `11.5px`.
   - Unit price: `#4E2278`, `font-weight: 900`, `14px` (with subtle `small` «قیمت هر کالا» `#8A7E96`).
   - Quantity stepper (`.cart-item__quantity`): crisp rounded pill/box (`height: 36px; border: 1px solid #DDD2EA; border-radius: 11px; background: #FAF8FC;`), `+`/`−` buttons `#4E2278` (hover `#F2ECF8`, disabled `#C6BCD1`), `output` `#1F1826` bold (`font-weight: 800`).
   - Delete button (`.cart-item__remove`): clean compact outlined icon button (`width: 36px; height: 36px; border: 1px solid #F0D6D6; border-radius: 11px; background: #FFF8F8; color: #B23A3A; justify-content: center;`, hover `background: #FDECEC; border-color: #E5B4B4;`) — keep the `<span>حذف</span>` inside visually hidden on mobile (`< 480px`) or styled cleanly across viewports using `.visually-hidden` since the button already has a descriptive `aria-label` (keeps the card clean like the mockup!). On `>= 480px`, either keep the clean square icon button (matching the mockup) — make sure `min-width: 36px; min-height: 36px;`.
   - Line total (`.cart-item__total`): `#1F1826`, `font-weight: 800`, cleanly aligned on the bottom row.
   - Unavailable card (`.cart-item--unavailable`): `border-color: #F0CACA; background: #FFFCFC;`.
   - Error notices: `#9E2A2A`; stock-mismatch notice: `#8A5A10`.
3. **Order summary (`.cart-summary`):**
   - Pure `#fff`, `border: 1px solid #E8E0F0; border-radius: 16px; box-shadow: 0 2px 10px rgba(31, 24, 38, .04); padding: 18px;`.
   - Heading row with a tiny receipt SVG chip (`32px × 32px`, `background: #F2ECF8; color: #4E2278; border-radius: 10px;`) + `<h2>خلاصه سفارش</h2>` (`16px`, `#1F1826`).
   - Summary lines (`.cart-summary__line`): clean spacing, label `#685D73`, value `#1F1826` bold. Shipping line: muted `#7A6E86` (`در مرحله بعد محاسبه می‌شود` in `#6E4B94` soft plum for clarity).
   - **Highlighted payable total row (`.cart-summary__total`):** soft tinted pill box matching the mockup — `background: #F4EFFA; border: 1px solid #E8DFF3; border-radius: 12px; padding: 12px 14px; margin: 10px 0 16px;` with label `#1F1826` bold and `strong` price **`#4E2278`** (`17px`, `font-weight: 900`).
   - Primary CTA (`.cart-summary .btn`): `#7E4FB8` (hover `#633599`), `border-radius: 12px; min-height: 46px; font-weight: 800;`.
   - Secondary link (`.cart-summary__continue`): `#4E2278`, `font-weight: 700`, hover underline.
   - Desktop sticky summary (`>= 760px`): `position: sticky; top: 96px;`. (Also widen desktop summary column slightly to `340px` at `>= 900px` for comfortable spacing.)
4. **Trust strip (`.cart-trust`):**
   - Pure `#fff`, `border: 1px solid #E8E0F0; border-radius: 14px; box-shadow: none;`, icon chip `#F2ECF8` / `#4E2278`, title `#1F1826`, subtitle `#685D73`.
   - Also keep `.cart-empty` crisp white, `border: 1px solid #E8E0F0; border-radius: 18px;`, with `#1F1826` heading and `#685D73` description.

---

## 4. Part B — Checkout & Order Success Polish (`public/assets/css/checkout.css` only)
Without modifying `checkout.php` or `order-success.php`, refine `public/assets/css/checkout.css` (removing leftover mid-pastel violet `#8c4ebb`, `#884bb7`, `#936bbe`, `#9E77C7`, `#8c41c5`, `#bb8fdd` tints and aligning with the Phase 5A/5B editorial palette):
- Replace heavy `glass-card` blur/shadows with crisp white `#fff`, `border: 1px solid #E8E0F0`, `box-shadow: 0 2px 10px rgba(31, 24, 38, .04)`.
- Progress bar (`.checkout-progress`): track `#E8E0F0`, active fill `linear-gradient(90deg, #8B5FC4, #5E2E8C)`, current step circle `#7E4FB8` (shadow `0 4px 12px rgba(99, 53, 153, .22)`), current label `#4E2278`, completed step stays green `#3F9C6E`.
- Delivery cards & saved addresses: border `#E8E0F0`, bg `#FAF8FC`, hover border `#BFA9DF`, checked/selected border `#7E4FB8`, bg `#F4EFFA`, shadow `0 4px 12px rgba(99, 53, 153, .10)`.
- Accordions & compact summary toggle: crisp `#fff` bg, `#E8E0F0` border, accent label `#4E2278`, subtle divider `#EDE6F5`.
- Pill buttons (`.checkout-pill-btn`): border `#DDD2EA`, text `#4E2278`, hover bg `#F2ECF8` border `#BFA9DF`; `--primary`: `#7E4FB8` (hover `#633599`).
- Form inputs & focus ring: border `#DDD2EA`, focus border `#7E4FB8`, outline `3px solid rgba(126, 79, 184, .16)`.
- Grand total row (`.checkout-total-row--grand`): highlighted `#F4EFFA` subtle box (or crisp top border + `strong` `#4E2278`).
- Bank card (`.checkout-bank`): keep the Phase 5A rich formal plum gradient `linear-gradient(135deg, #3D1A60 0%, #633599 58%, #8556BD 100%)` and shadow `0 10px 24px rgba(61, 26, 96, .20)`.
- Receipt dropzone (`.checkout-drop`): border `2px dashed #C7B3E2`, bg `#FAF8FC`, `.is-dragover` border `#7E4FB8` bg `#F2ECF8`, title `#2F1947`, meta `#685D73`.
- Order success page: `.order-success__number` and `.order-success__amount` `#4E2278`; `.order-success::after` `#7E4FB8`; `.order-success__check` stays green!
- **Double check mobile `390px`:** keep `.checkout-summary` and `.checkout-main-col` widths `>= 340px` and zero horizontal overflow!

---

## 5. Part C — Account, Auth & Wishlist Polish (`account.css`, `auth.css`, `wishlist-tabs.css`, `style.css`)
1. **Account (`public/assets/css/account.css`):**
   - **Fix mobile edge-to-edge padding bug:** on line 2, change `.account-page` `padding: 24px 0 48px;` to `padding-block: 24px 48px;` so `.container`'s `padding-inline: 16px` is preserved on mobile!
   - **Fix full-width eyebrow pill:** change `.account-heading .eyebrow` from `display: block;` to `display: inline-flex; margin-bottom: 8px; background: #F2ECF8; color: #4E2278;` (matches every other `.eyebrow` across the store).
   - Align remaining pastel/saturated purples (`#71379d`, `#8c4bbd`, `#7a3fa8`, `#763ba4`, `#8a4db9`, `#733e9b`, `#963d6b`, `#6f3d96`, `#a369cf`) and rosy-gray text (`#755c69`, `#82727d`, `#877681`) to the editorial palette (`#4E2278`, `#7E4FB8`, `#633599`, `#F2ECF8`, `#E8E0F0`, `#1F1826`, `#685D73`).
   - `.account-nav`: pure `#fff`, `border: 1px solid #E8E0F0; border-radius: 14px;`, active tab `background: #F2ECF8; color: #4E2278; box-shadow: inset 0 0 0 1px #DDD0EC;`.
   - `.account-card`: pure `#fff`, `border: 1px solid #E8E0F0; border-radius: 16px; box-shadow: 0 2px 8px rgba(31, 24, 38, .04);` (remove radial/diagonal gloss).
   - `.account-card__icon` & `.account-shortcut__number`: `background: #F2ECF8; color: #4E2278; border-radius: 12px;`.
   - `.account-order-row`: hover subtle `border-color: #C9B5E3; background: #FAF8FC;`.
   - Keep `.account-button:not(.account-button--light)` `#7E4FB8` (hover `#633599`) and `.account-button--light` white with `#4E2278` text!
   - Keep danger/error colors clean red (`#9E2A2A` / `#B23A3A` / `#FDECEC` / `#F3B7B7`).
2. **Auth (`public/assets/css/auth.css`):**
   - Refine `.auth-card`: pure `#fff`, `border: 1px solid #E8E0F0; border-radius: 20px; box-shadow: 0 6px 24px rgba(31, 24, 38, .06);`.
   - Hide or greatly soften `.auth-card__glow` (`opacity: .25` or `display: none;`) for a crisp, official feel.
   - Align `.auth-heading__icon`, `.auth-mode-toggle` (`#F2ECF8`, active `#fff` / `#4E2278`), `.auth-field input` (`border-color: #DDD2EA`, focus `#7E4FB8`), `.auth-forgot-link`, `.auth-note` (`#685D73`), and `.auth-account__detail` to the editorial palette.
   - Keep `.auth-button:not(.auth-button--secondary)` `#7E4FB8` (hover `#633599`) and `.auth-button--secondary` white with `#4E2278` text!
   - Keep `.auth-alert` red (`#FDECEC` / `#F3B7B7` / `#9E2A2A`).
3. **Wishlist (`public/assets/css/style.css` & `public/assets/css/wishlist-tabs.css`):**
   - Include `.wishlist-page` alongside `.category-page, .products-page` in the Phase 5B editorial `.product-card` / `.product-grid` rules in `style.css` (and in the compact `.wishlist-toggle` rule in `wishlist-tabs.css`, keeping `position: relative` strictly on `.wishlist-toggle-form .wishlist-toggle`!).
   - Align `.wishlist-page__count` (`#4E2278`), `.wishlist-page__heading p` (`#685D73`), and `.wishlist-empty__heart` (`#F2ECF8` bg, `#4E2278` icon) to the editorial palette.
   - **Do NOT alter `.bottom-nav.bottom-nav--glassy`!**

---

## 6. Verification Checklist Before Opening PR
- [ ] **Scope check:** only `src/views/pages/cart.php`, `public/assets/css/cart.css`, `public/assets/css/checkout.css`, `public/assets/css/account.css`, `public/assets/css/auth.css`, `public/assets/css/wishlist-tabs.css`, and `public/assets/css/style.css` touched. Zero edits to `checkout.php`, `order-success.php`, `order-payment.php`, JS, controllers, models, `/admin`, `/malek`, `database/`, `deploy/`, or `.github/workflows/`.
- [ ] **Cart Playwright invariants preserved:** exact text `X کالا در سبد شما`, `.cart-item`, `کالای غیرفعال یا پنهان`, `تعداد نگه‌داشته‌شده: X`, `.cart-summary__total strong`, `form[action="/cart/remove"] button`.
- [ ] **Buttons & wishlist heart intact:** `.account-button--light` and `.auth-button--secondary` stay white with `#4E2278` text; `.wishlist-toggle` stays `position: absolute` for guests on all cards.
- [ ] **Account padding & eyebrow fixed:** `.account-page` uses `padding-block: 24px 48px;` (no edge-touching on mobile); `.account-heading .eyebrow` is `inline-flex`.
- [ ] **Checkout mobile `390px`:** `.checkout-summary` and `.checkout-main-col` widths `>= 340px`; zero horizontal overflow across `/cart`, `/checkout`, `/account`, `/auth`, `/wishlist` at `360px`, `390px`, `768px`, `1280px`.
- [ ] **Checks:** `php -l src/views/pages/cart.php` passes, and **`Phase 4A verification` (`phase4a`) is green** on the PR.
