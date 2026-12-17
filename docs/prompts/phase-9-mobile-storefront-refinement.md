# Phase 9 — Original Mobile-First Storefront Proportions, Visual Polish & Formal Tone

## 1. Goal & Scope
Resolve the real mobile-first sizing, alignment, hierarchy, and visual-tone issues identified on `gisooahvaz.ir` (`backup-phase8-v1336`, commit `721fff41`) while keeping the design **100% original to Gisoo Beauty** (deep plum, antique gold accents, crisp porcelain/white surfaces — do **not** copy any competitor store's layout or branding).

Primary focus is **mobile (`360px–430px`)** while keeping tablet (`768px`) and desktop (`>= 900px` / `1280px`) balanced, cohesive, and free of regressions.

### Strict Guardrails
- **Zero database changes:** Do **not** add migrations or edit `database/schema.sql`, `database/seed.sql`, or `database/schema-contract.json`.
- **Zero admin/owner edits:** Do **not** touch `public/assets/css/admin-panel.css`, `public/assets/js/admin-panel.js`, `src/views/layouts/admin.php`, `src/views/admin/*`, `src/views/owner/*`, `AdminController`, `OwnerController`, or `AdminManagement`.
- **Zero backend/checkout/cart/auth logic changes:** Do **not** touch controllers, models, `public/index.php`, `src/bootstrap.php`, `public/assets/js/checkout.js`, `cart.php`, `checkout.php`, or `order-success.php`.
- **Do NOT touch mobile bottom tabs or support button:** Keep `src/views/partials/bottom-tabs.php`, `.bottom-nav--glassy` in `public/assets/css/wishlist-tabs.css`, `src/views/partials/support-fab.php`, and `public/assets/css/support-fab.css` untouched. Ensure `body` / page bottom spacing still keeps content, buttons, and footer clear of the sticky bottom bar and support button.
- **Keep gold announcement bar:** Preserve the existing gold background (`var(--grad-gold)`) on `.announcement-bar`.
- **Keep buy button & inline `+ 1 -` stepper** intact on every product card (`[data-cart-control]`, `[data-cart-add-form]`, `[data-cart-stepper]`, `[data-cart-qty]`, `[data-cart-inc]`, `[data-cart-dec]`).
- **Keep `body.storefront` font size `<= 14.5px`** (Playwright asserts `<= 14.5px` on `/checkout` at `390px`!).
- **Zero `innerHTML` / external CDNs:** Use only `textContent` / `createElement` (or Unicode bidi isolates) in `public/assets/js/app.js`.
- **Preserve `.wishlist-toggle` positioning contract:** Never apply `position: relative` directly to `.wishlist-toggle` (guests receive a direct-child `<button class="wishlist-toggle">` without `.wishlist-toggle-form`). Only `.wishlist-toggle-form .wishlist-toggle` may be `position: relative`.
- **Explicit containing block (`position: relative`):** Because Phase 9 removes the 3D `transform` depth effect from `.home-product-card`, explicitly set `position: relative;` on `.home-product-card` (and `.home-category-card`) so absolute wishlist hearts stay pinned inside each card!
- **Preserve `public/assets/icons/3d/` filenames** (including `sparkle.svg`, asserted by `tests/browser/admin-cart-session.cjs`!). **Do NOT modify `support.svg`, `phone.svg`, `whatsapp.svg`, or `instagram.svg`** (they are used inside the untouched support FAB / `contact.php`, where `support.svg` sits on a bright blue circle).
- **Preserve Playwright checkout/order-success copy** (do not change `order-success.php` or checkout wording such as `رسیدت با موفقیت رسید` or `به‌زودی`).

---

## 2. Announcement Bar Speed & Pause (`public/assets/css/style.css`, `public/assets/js/app.js`)
- In `public/assets/js/app.js` (around line 78): slow the marquee from `halfWidth / 90` to **`halfWidth / 36`** (roughly 2.5× slower, calm and easy to read on both mobile and desktop).
- In `public/assets/css/style.css`:
  - Update fallback duration on `.announcement-bar__track` from `20s` to `56s`.
  - Add `.announcement-bar:hover .announcement-bar__track { animation-play-state: paused; }`.
  - Slightly refine `.announcement-bar` height to `30px` (`.announcement-bar__item { font-size: 11.5px; line-height: 30px; font-weight: 700; }`) so top chrome is trimmer on mobile without sacrificing readability (keep `background: var(--grad-gold)` and `prefers-reduced-motion` behavior intact).

---

## 3. Replace Cartoon 3D Icons with Original Editorial Line/Duotone SVGs (`public/assets/icons/3d/`)
Replace **only these 12 SVG files** (keeping exact filenames, `viewBox="0 0 64 64"`, valid XML, `role="img"`, and Persian `aria-label`):
`perfume.svg`, `skincare.svg`, `haircare.svg`, `makeup.svg`, `accessories.svg`, `sparkle.svg`, `shield.svg`, `truck.svg`, `return.svg`, `lock.svg`, `about.svg`, `faq.svg`.

Design style (original Gisoo Beauty monograph set — for light/white surfaces):
- Clean, refined geometric line art (`stroke="#4E2278"`, `stroke-width="2.2"`, `stroke-linecap="round"`, `stroke-linejoin="round"`, `fill="none"`).
- One or two subtle flat duotone accents per icon: soft plum tint (`#EFE8F7`) and warm antique gold detail (`#C99352`, e.g., bottle collar/cap, droplet highlight, four-point glint, checkmark, or ribbon dot).
- **No** neon/pastel pink gradients, **no** drop-shadow blobs, **no** childish cartoon faces or glossy stickers.
- Leave **`support.svg`, `phone.svg`, `whatsapp.svg`, and `instagram.svg`** completely untouched!

---

## 4. Symmetrical, Trim Mobile Header & Refined Slide-Out Drawer (`src/views/partials/header.php`, `public/assets/css/homepage.css`)

### 4A. Mobile Header (`< 900px`)
Currently `#menuBtn` sits alone on the right while `[🔍] [♡] [👤 حساب]` crowd the left, visually shifting `Gisoo BEAUTY` off-center.
- Group `#menuBtn` and `#searchToggle` together inside `<div class="header__start">` (`grid-area: start; justify-self: start; display: flex; align-items: center; gap: 6px;`), keeping their exact `id`s (`menuBtn`, `searchToggle`), `aria-*` attributes, and JS hooks.
- Place `#headerSearch` dropdown form directly inside `.header-main` (keeping `id="headerSearch"`, `id="headerSearchInput"`, `hidden`). On `< 900px`, position it cleanly across the header width (`inset-inline: 12px; width: auto; top: calc(100% + 4px); border-radius: 12px;`).
- On `< 900px`:
  - `.header-main`: `min-height: 58px; grid-template-columns: 1fr auto 1fr; grid-template-areas: "start brand actions"; padding-block: 6px; gap: 8px;`.
  - `.brand-wordmark > span`: crisp solid deep plum `#3E1A63` (no washed-out gradient), `font-size: 22px` (`20px` on `<= 380px`); `.brand-wordmark small`: `font-size: 7.5px; letter-spacing: 3.6px; color: #7A6B89;`.
  - `#menuBtn`, `#searchToggle`, `.header-action--wishlist`, and `.account-menu summary.header-action`: uniform **`38×38px`** (`36×36px` on `<= 380px`), `border-radius: 10px`, subtle `border: 1px solid #ECE5F3`, `background: #FFFFFF`, `box-shadow: none`, `color: #2E1D40`, `svg` `19×19px`.
  - **Hide `.account-menu .header-action__label` (`حساب`) on `< 900px`** (`aria-label="منوی حساب کاربری"` remains; `حساب من` is already in the bottom tab bar). Now logged-in mobile header has **2 icons on the right (`[≡][🔍]`) and 2 icons on the left (`[♡][👤]`)** — perfectly symmetrical!
  - For **guests on `< 430px`**: keep the login button compact (`<a class="login-link" href="..."><span class="login-link__short">ورود</span><span class="login-link__full">ورود / ثبت‌نام</span></a>`, showing `ورود` on `< 430px` and `ورود / ثبت‌نام` on `>= 430px`, `min-height: 36px; padding: 0 14px; border-radius: 10px; font-size: 12px; box-shadow: none;`).
- On **desktop (`>= 900px`)**: hide `.header__start` (`display: none !important;`), show `.account-menu .header-action__label`, and preserve the existing 4-column `'brand nav search actions'` layout (including `.desktop-nav`, `.header-search--desktop`, `.header-action--desktop-cart`). Tighten `.header-main` to `min-height: 68px`.

### 4B. Mobile Slide-Out Menu Drawer (`#mobileMenu`)
- Remove the awkward bottom-left corner curve (`border-radius: 0;` — flush full-height drawer, `width: min(320px, 86vw); padding: 16px;`).
- Header (`.mobile-menu__head`): show refined compact brand mark (`Gisoo` + `BEAUTY` — using `<span>`, **not** `<h1>`!) and `#menuCloseBtn` (`36×36px`, `border-radius: 10px`, `border: 1px solid #E8E0F0`), separated by a bottom hairline `1px solid #ECE5F3`.
- Give **every single link** in `.mobile-menu__nav` a uniform **`32×32px`** icon slot (`.mobile-menu__icon`, `border-radius: 9px`, `background: #F5F1FA`, `color: #4E2278`, containing crisp `17×17px` inline `<svg>` `stroke="currentColor"` for static links, or `22×22px` `object-fit: contain` `<img>` for categories — `object-fit: cover` when the category image is not `.svg`!).
- Organize `.mobile-menu__nav` into **3 clear, tidy groups** separated by subtle hairline dividers (`1px solid #EFEAF5`) and quiet `11px` section labels (`دسته‌بندی‌ها`, `راهنما و پشتیبانی`):
  1. `خانه` (`/`), `همه محصولات` (`/products`)
  2. Active categories (`$navCategories`)
  3. `پیگیری سفارش` (`/order/track`), `درباره گیسو` (`/about`), `تماس با ما` (`/contact`)
- Uniform link alignment, `font-size: 13.5px`, `font-weight: 700`, `padding: 9px 10px`, `border-radius: 10px`, subtle hover `#F5F1FA`.

---

## 5. Homepage Layout, Proportions, Single-Deal Spotlight & Countdown (`src/views/pages/home.php`, `src/views/partials/home-banner.php`, `public/assets/css/homepage.css`, `public/assets/js/app.js`)

### 5A. Eliminate Floating Centered Rails & 3D Depth Effect
- In `public/assets/js/app.js`: remove/disable the `depthRailConfigs` scroll-depth scaling block (cards no longer shrink/tilt/fade while scrolling).
- In `public/assets/css/homepage.css`:
  - Remove the centered `padding-inline: max(4px, calc((100% - var(--rail-card-size)) / 2))` and `transform: perspective(...)` from `.category-rail`, `.deal-rail`, and `.newest-rail`.
  - Add `position: relative;` explicitly on `.home-product-card` and `.home-category-card`.
  - Start mobile horizontal rails cleanly from the **inline-start (right) edge** (`padding: 4px 2px 12px; gap: 10px; scroll-snap-align: start; scroll-padding-inline: 2px;`):
    - **`.category-rail` on mobile (`< 900px`):** sleek compact cards (`flex: 0 0 112px; min-height: 118px; padding: 12px 8px; gap: 8px; border-radius: 12px;`), icon box `54×54px` (`border-radius: 12px`, `background: #F6F2FA`), remove the stray floating bottom-left arrow on homepage category cards, `font-size: 12px; font-weight: 700;`. On desktop (`>= 900px`), use `grid-template-columns: repeat(auto-fit, minmax(150px, 1fr))` (with `min-height: 140px`) so 4–5 categories fill the full row cleanly with **no empty gap on the left**!
    - **`.newest-rail` on mobile (`< 900px`):** clean **2-column product grid** (`display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; overflow: visible;`) — no more single floating card on the homepage! (Keep 3 cols at `>= 900px`, 4 cols at `>= 1080px`.)
    - **`.deal-rail` when `count($deals) >= 2`:** on `< 900px`, horizontal scroll starting from right edge with compact `flex: 0 0 min(215px, 62vw)` cards (`gap: 10px`); on `>= 900px`, clean grid (`repeat(auto-fit, minmax(230px, 1fr))`, or `repeat(4, minmax(0, 1fr))` when `>= 4` — keep max card width sensible via `max-width: 320px` if needed, or clean `repeat(auto-fill, minmax(240px, 1fr))`).
    - **`.deal-rail--single` when `count($deals) === 1`** (add class `deal-rail--single` in `home.php`!):
      - Display as a **full-width horizontal spotlight card** (`display: block; overflow: visible; padding: 0;`):
        - `.deal-rail--single .home-product-card--deal`: `display: grid; grid-template-columns: minmax(126px, 38%) minmax(0, 1fr); align-items: stretch; flex: none; width: 100%; border-radius: 14px;` (on `>= 768px`: `grid-template-columns: minmax(220px, 320px) minmax(0, 1fr); max-width: 780px; margin-inline: auto;`).
        - `.deal-rail--single .home-product-card__image`: `aspect-ratio: auto; height: 100%; min-height: 184px; border-inline-end: 1px solid #EFEAF5;`.
        - `.deal-rail--single .home-product-card__body`: `padding: 14px; justify-content: center; gap: 6px;`.
        - Add `padding-inline-end: 40px;` on `.deal-rail--single .home-product-card__brand` and `.deal-rail--single .home-product-card__name` so neither overlaps the absolute top-left wishlist heart button!
        - Keep `.home-product-card__discount` badge pinned cleanly at `top: 8px; inset-inline-start: 8px;`.
- **Countdown formatting (`public/assets/js/app.js` & `homepage.css`):**
  - When `remaining >= 86400`, compute `days = Math.floor(remaining / 86400)`, `hours = Math.floor((remaining % 86400) / 3600)`, `minutes`, `seconds`, and render:
    `` `${persianDigits(days)} روز · \u2066${persianDigits(clock)}\u2069` `` (using `textContent`, zero `innerHTML`). Otherwise render `\u2066${persianDigits(clock)}\u2069`.
  - Style `.deal-countdown` cleanly (`padding: 6px 10px; border-radius: 8px; gap: 6px;`), `.deal-countdown__label { font-size: 11px; color: #5C4E6B; }`, `.deal-countdown__time { direction: rtl; unicode-bidi: isolate; font-size: 12px; font-weight: 800; color: #4E2278; white-space: nowrap; }`.

### 5B. Clean Editorial Section Headings, Banners, Cards & Formal Copy
- **Section headings (`home.php` & `homepage.css`):**
  - Remove the pill `eyebrow` badges (`انتخاب کن، بدرخش`, `فقط برای مدت محدود`, `تازه از راه رسیده`), the giant `٪` square `.deals-mark`, and the redundant `section-hint` text.
  - Replace with clean editorial headings: a short horizontal **antique gold accent bar** (`::before`, `width: 18px; height: 2px; background: #C99352; border-radius: 2px;`) inline before each heading, plus concise formal titles:
    - `دسته‌بندی‌ها` (with quiet `مشاهده همه ←` link to `/categories`)
    - `پیشنهادهای ویژه` (with subtle `مدت محدود` muted label on the left)
    - `جدیدترین محصولات` (with `مشاهده همه ←` link to `/products`)
- **Deals section surface (`.deals-section`):** calmer refined tint `background: #F4EFFA; border-block: 1px solid #E8DFF2;` (remove the decorative `::before`/`::after` glowing circles and heavy gradient), tighter padding `padding-block: 22px 24px;`.
- **Homepage banners (`home-banner.php` & `homepage.css`):**
  - Remove inline `style="object-fit:contain"` from `home-banner.php`.
  - Set `.home-banner__card { border-radius: 14px; border: 1px solid #E8E0F0; box-shadow: none; }`.
  - Give `.home-banner__media img` a balanced aspect/height cap: `width: 100%; height: clamp(160px, 44vw, 380px); object-fit: cover; object-position: center;` (no giant empty sidebars and no towering `520px` banner).
  - Compact `.home-banner__caption` (`padding: 12px 14px;`) with refined heading `font-size: clamp(15px, 3vw, 19px)`.
- **Product card proportions (`.home-product-card` & `.product-card` in `homepage.css` and `style.css`):**
  - Crisp, restrained corners (`border-radius: 12px;`), subtle hairline border `1px solid #E9E2F1`, very light resting shadow (`0 1px 4px rgba(31,24,38,.04)`).
  - Image frame (`.home-product-card__image` & `.product-card__media`): `background: #FAF8FC;` with `border-bottom: 1px solid #F1ECF6;`. Use `object-fit: cover; padding: 0;` for **non-SVG** product photos so photos fill the square cleanly without awkward frames, while **`.home-product-card__image--svg img` and `.product-card__media--svg img`** stay `object-fit: contain; padding: 26%;` (with `border-radius: 0` inside the clipped `overflow: hidden` card).
  - Slightly tighter vertical rhythm in `.home-product-card__body` and `.product-card__body`: `padding: 10px 10px 11px; gap: 4px;`, `min-height: 2.9em; line-height: 1.48; font-size: 12.5px;` on product name; `font-size: 11px;` on brand & discount badge (`border-radius: 6px; padding: 2px 7px;`).
  - Keep `.home-add-button`, `.cart-action--card .btn`, and `.cart-stepper--home` crisp (`border-radius: 9px; min-height: 36px; font-size: 12px; box-shadow: none;`).
- **Story highlights (`.story-highlights`):** slightly trimmer on mobile (`story-highlight { flex-basis: 68px; }`, ring `60×60px`, `padding: 2px;`, border-width `2px`, `font-size: 11px;`, `margin-top: 12px;`).
- **4 Assurance cards (`home.php`):**
  - Replace the 4 `<img src="icons/3d/...">` icons with crisp matching inline `<svg>` icons (`20×20px`, `stroke="#4E2278"`, subtle gold `#C99352` accent, inside `38×38px` `border-radius: 10px` `#F4EFFA` square).
  - Replace informal copy with concise formal copy:
    1. `ضمانت اصالت کالا` / `کالاهای اصل و منتخب`
    2. `ارسال به سراسر کشور` / `پیک اهواز و پست`
    3. `امکان بازگشت کالا` / `مطابق قوانین فروشگاه`
    4. `مشاورهٔ تخصصی` / `راهنمایی پیش از خرید`
  - Fix tiny unreadable `9px` text: `min-height: 0; padding: 12px; border-radius: 12px;`, `strong { font-size: 12px; }`, `small { font-size: 11px; line-height: 1.5; }` on mobile!

---

## 6. Categories Directory (`/categories` — `src/views/pages/categories.php`, `public/assets/css/categories.css`)
- Remove the `کشف دنیای گیسو` eyebrow pill; replace informal subtitle with formal `دسته‌بندی مورد نظر خود را برای مشاهدهٔ محصولات انتخاب کنید.`.
- Tighten card proportions: `min-height: 118px; padding: 14px 10px; gap: 8px; border-radius: 12px; box-shadow: 0 1px 4px rgba(31,24,38,.04);`. Icon container: `58×58px; border-radius: 12px; background: #F6F2FA; padding: 10px;` (`img` `38×38px` for SVGs; add `--photo` class or `object-fit: cover; padding: 0;` for non-SVG uploaded photos!). Hide the stray bottom-left faint arrow (`display: none;` except inside a full-width last card below).
- **Eliminate lonely odd last card on mobile (`< 640px`, 2-column grid):**
  ```css
  @media (max-width: 639px) {
      .categories-directory__card:last-child:nth-child(odd) {
          grid-column: 1 / -1;
          flex-direction: row;
          justify-content: flex-start;
          text-align: start;
          min-height: 76px;
          padding: 12px 14px;
          gap: 12px;
      }
      .categories-directory__card:last-child:nth-child(odd) .categories-directory__art {
          width: 48px; height: 48px; flex: none;
      }
      .categories-directory__card:last-child:nth-child(odd) .categories-directory__arrow {
          display: inline-flex; position: static; margin-inline-start: auto;
      }
  }
  ```
- On `>= 640px`, scale cleanly (`repeat(3, minmax(0, 1fr))` → `repeat(auto-fit, minmax(170px, 1fr))` on `>= 900px`) and add bottom padding (`padding-bottom: 36px;`) so footer doesn't visually crowd the last card above the sticky bottom bar.

---

## 7. Customer Account Dashboard (`/account` — `src/views/pages/account-dashboard.php`, `public/assets/css/account.css`)
- **Formal tone & no emoji:** remove `eyebrow` pill and `✨` emoji from `<h1>`; update subtitle to `اطلاعات حساب، نشانی‌ها و سفارش‌های خود را در این بخش مدیریت کنید.`; update empty state to `هنوز سفارشی ثبت نکرده‌اید` / `پس از ثبت سفارش، وضعیت و جزئیات آن در این بخش نمایش داده می‌شود.`.
- **Fix right-alignment of mobile number (`.account-welcome__mobile`):** `.account-welcome > strong` (or `<span class="account-welcome__mobile" dir="ltr">`) must align to the **right (inline-start)** while keeping digits LTR (`display: inline-block; direction: ltr; unicode-bidi: isolate; text-align: right; font-variant-numeric: tabular-nums;`).
- **Compact welcome card:** replace the oversized heart icon box + stacked layout with a tight header row (`.account-welcome__head`: crisp `42×42px` inline user SVG badge + `خوش آمدید` + `شماره موبایل حساب` + right-aligned mobile number) followed by sleek equal-height action buttons (`min-height: 40px; border-radius: 10px; box-shadow: none;`).
- **Side-by-side 2-column stat shortcuts on mobile:** wrap the 2 shortcut links (`نشانی‌های من`, `سفارش‌های من`) in `.account-stats` (`display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px;`) so they sit **side by side** instead of stacking as two giant bars. Show a clear count + label (e.g. `۱` + `نشانی ثبت‌شده` / `۲` + `سفارش ثبت‌شده`) with concise styling and `font-variant-numeric: tabular-nums;`.
- **Tighter `.account-nav`:** `padding: 4px; gap: 4px; border-radius: 12px;`, `.account-nav__link { min-height: 38px; border-radius: 9px; font-size: 12px; }`. Active tab: `background: #4E2278; color: #FFFFFF; box-shadow: none;` for crisp clarity.
- **Recent order rows (`.account-order-row`):** style the status text as a crisp **semantic status pill badge** (`.account-status-pill` with `--warning` for `pending`/`awaiting_payment`, `--plum` for `processing`, `--info` for `shipped`, `--success` for `completed`, `--danger` for `cancelled`/`refunded`), align code (`dir="ltr"`) & date neatly on the right, status pill on the top-left, and total in `tabular-nums` deep plum on a clean hairline-separated footer row (`border-top: 1px solid #F2ECF7; padding-top: 8px; margin-top: 4px;`).

---

## 8. Footer Refinements (`src/views/partials/footer.php`, `public/assets/css/homepage.css`)
- Replace the 6 `<img class="footer-links__icon" src="icons/3d/...">` icons in `footer.php` with crisp `16×16px` inline `<svg>` icons (`stroke="currentColor"`, `stroke-width="1.75"`, `fill="none"`) so they have clean contrast on the dark `#1E1028` footer and never look dark or cartoonish.
- Remove the heavy `border-radius: 30px 30px 0 0` from `.site-footer` (`border-radius: 0; border-top: 2px solid rgba(201, 147, 82, .45);`).
- Make `footer-bottom` text readable (`font-size: 11px;` instead of `9px`) and `footer-links a` `font-size: 12px;`.
- Formalize default about fallback (`گیسو بیوتی، فروشگاه آنلاین محصولات زیبایی و مراقبتی با انتخابی مطمئن.`) and trust line (`خرید مطمئن همراه با پشتیبانی گیسو بیوتی`).

---

## 9. Verification Checklist (Before Opening PR)
- [ ] Zero edits to `database/`, `/admin`, `/malek`, controllers, models, `bottom-tabs.php`, `.bottom-nav--glassy`, `support-fab.{php,css}`, `support.svg`, `phone.svg`, `whatsapp.svg`, `instagram.svg`.
- [ ] All 12 updated SVG files in `public/assets/icons/3d/` are well-formed XML, `viewBox="0 0 64 64"`, no cartoon pink gradients, and `sparkle.svg` exists.
- [ ] `php -l` passes on all edited PHP views; `node --check public/assets/js/app.js` passes; zero `innerHTML` introduced.
- [ ] Verify at **`360px`, `390px`, `768px`, and `1280px`** (zero horizontal overflow):
  - Gold `.announcement-bar` scrolls calmly (`halfWidth / 36`) and pauses on hover.
  - Mobile header is symmetrical for both logged-in (`[≡][🔍]` — `Gisoo` — `[♡][👤]`) and guest users; `#headerSearch` opens cleanly.
  - Mobile slide-out menu drawer is flush (`border-radius: 0`), grouped with uniform icons.
  - Homepage: single deal renders as full-width horizontal spotlight card with zero wishlist overlap; `newest` renders as 2-col grid on mobile; countdown shows `روز` cleanly when `>= 24h`; category cards have no empty left void on desktop; wishlist heart stays pinned inside every card (both guest and logged-in).
  - `/categories`: 5th odd card spans full width horizontally on mobile.
  - `/account`: phone number is right-aligned with LTR digits, 2 stat cards sit side-by-side, no emoji, semantic status pills on recent orders.
  - `/checkout` & `/product/*`: `body.storefront` font-size `<= 14.5px`, buy button & `+ 1 -` stepper work without regressions.
- [ ] **`Phase 4A verification` (`phase4a`) CI is green** (all integration tests + Playwright `admin-cart-session.cjs`).
