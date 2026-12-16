# Phase 4G — Global Lilac / Lavender Theme (Storefront, Admin, Owner)

## 1. Goal & Scope
Switch the entire **Gisoo Beauty (`gisoo-ahvaz`)** visual color palette from the current **pink / rose** theme to the client-approved **soft lilac / lavender** theme (paired with crisp white surfaces and a deep plum-violet footer), **across all three areas of the system**:

1. **Storefront (Customer):** all storefront CSS files, inline view colors, `favicon.svg`, and the 3D UI/trust/footer icons.
2. **Admin panel (`/admin`):** `src/views/layouts/admin.php`, `public/assets/css/jalali-wheel-picker.css`, and inline color styles in admin views.
3. **Owner panel (`/malek`) & standalone system pages:** `src/views/owner/login.php`, `src/views/owner/dashboard.php`, `src/views/pages/maintenance.php`, and `src/views/pages/service-unavailable.php`.

### Critical Non-Negotiable Rule — Keep the Top Announcement Bar Gold
- The client explicitly requested: **the very top announcement bar (`.announcement-bar`) MUST stay its current gold/champagne color.**
- Keep `--accent: #D9A46A`, `--accent-soft: #F2C6A0`, `--grad-gold: linear-gradient(135deg, #F2C6A0 0%, #D9A46A 100%)`, `.announcement-bar { background: var(--grad-gold); }`, and `.announcement-bar__item::after { color: #8A5A2B; }` **unchanged**.
- (Also ensure `.announcement-bar` text remains dark and readable on gold, e.g., `#2A1D33` via `var(--text)`.)

### Strictly Out of Scope (Do NOT Touch)
- **No logic, PHP behavior, routes, JS, HTML structure, database/schema, migrations, tests logic, or `deploy/` changes.**
- **No layout, spacing, border-radius, or font-size changes.** In particular, preserve `body.storefront` (`<= 14.5px`) vs admin (`>= 14.5px`) typography scale and all mobile (`390px`) checkout geometry so existing Playwright assertions continue to pass untouched.
- **No changes to semantic status colors:**
  - Keep **success (green)** tokens and shades (`#2FA36B`, `#EAF7F0`, `#166540`, `#1E7A4F`, `#28784F`, `#3F9C6E`, `#A8E0C2`, `#BFE8D2`, etc.).
  - Keep **warning (amber)** shades (`#FFF8E6`, `#FFFBF0`, `#7A5600`, `#7A5C18`, `#F0DFB2`, etc.).
  - Keep **error / danger (red)** shades (`#E05252`, `#FDECEC`, `#FFF0F0`, `#9E2A2A`, `#A33131`, `#B23A3A`, `#F3B7B7`, `#F6CACA`, etc.). Do **not** turn error banners purple!
  - Also standardize any overly rosy/magenta error alerts (e.g., `#9f2948` / `#fff3f6` / `#f2c6d2` / `#9c3159` / `#fff0f2` on alerts, `.status--on`, `.admin-alert`, `.owner-notice`, `.checkout-alert`, `.checkout-error`, `order-payment.php` rejected notice, `.cart-stepper__btn--minus.is-remove`) to clean neutral-red danger colors (`#FDECEC` bg, `#F3B7B7` border, `#9E2A2A` / `#B23A3A` text) so they clearly read as errors rather than leftover pink.
- **Keep the floating support button & third-party brand icons as-is:**
  - In `public/assets/css/support-fab.css`, keep `.support-fab__toggle` blue (`#4F8DFF` → `#2F6BFF` → `#1E4FE0`), and keep the Phone / WhatsApp / Instagram brand glow shadows (`.support-fab__item--phone`, `--whatsapp`, `--instagram`) unchanged. Only update `.support-fab__item`'s tiny pink-white background tint `#FFF9FC` → `#F8F5FC`.
  - Do **not** recolor `public/assets/icons/3d/{phone,whatsapp,instagram}.svg`.
- **Keep product photos, banners, stories, and category/product 3D illustrations untouched:**
  - Do **not** recolor `public/assets/icons/3d/{perfume,makeup,skincare,haircare,accessories}.svg` or any `.jpg`/`.png` files in `public/assets/img/`.

---

## 2. Official Lilac / Lavender Color Palette
Derived from the client's reference mockup (`#FBF9FC` page bg, `#F3EDF9` soft tint, `#B390D4`–`#BC9FD7` lilac buttons/pills, `#E4D6EF` → `#CCB5DF` → `#BFA5D5` deals gradient, `#1E0F24` dark plum footer), with carefully calibrated text/button tones so the **exact soft pastel lilac mood** is preserved while staying crisp and legible on mobile screens.

### A. Core CSS Custom Properties (`public/assets/css/style.css` `:root`)
| Token | Old (Pink/Rose) | New (Lilac/Lavender) | Role / Notes |
|---|---|---|---|
| `--bg` | `#FFF8FA` | `#FBF9FC` | Main page background (storefront, admin, owner) |
| `--bg-tint` | `#FFF1F6` | `#F3EDF9` | Soft lilac surface tint (chips, soft buttons, countdown, card hover) |
| `--card` | `#FFFFFF` | `#FFFFFF` | Card background (keep pure white) |
| `--primary` | `#E84C88` | `#9E77C7` | Primary lilac (buttons, active step, stepper border, badges, accents) |
| `--primary-dark` | `#C94F9E` | `#865CB3` | Deeper lilac (gradient end, hover state, focus border) |
| `--primary-deep` | `#A93A7E` | `#6D4894` | High-contrast lilac for **text/icons on white or `--bg-tint`** (~6.7:1–7.0:1) |
| `--primary-ink` *(optional helper)* | — | `#5B3A7E` | Extra-crisp deep plum text when needed (~8.9:1 on white) |
| `--primary-soft` *(optional helper)* | — | `#C5ABDA` | Soft pastel lilac highlight (gradient start, shimmer, soft badges) |
| `--accent` | `#D9A46A` | **`#D9A46A`** | **KEEP UNCHANGED** (top announcement bar & gold accents) |
| `--accent-soft` | `#F2C6A0` | **`#F2C6A0`** | **KEEP UNCHANGED** |
| `--text` | `#2B1E24` | `#2A1D33` | Primary dark plum-charcoal body text (15.1:1 on `#FBF9FC`) |
| `--text-soft` | `#8A6A76` | `#746382` | Muted neutral-lilac secondary text (~5.2:1 on `#FBF9FC`) |
| `--border` | `#F6DCE6` | `#E6DCF0` | Subtle lilac-tinted border (and slightly stronger input borders: `#DDD0EA`) |
| `--success` | `#2FA36B` | **`#2FA36B`** | **KEEP UNCHANGED** |
| `--danger` | `#E05252` | **`#E05252`** | **KEEP UNCHANGED** |
| `--grad-primary` | `linear-gradient(135deg, #F7A8C4 0%, #E84C88 55%, #C94F9E 100%)` | `linear-gradient(135deg, #C1A3DF 0%, #9E77C7 55%, #865CB3 100%)` | Main button / primary pill gradient (soft lilac, crisp white label) |
| `--grad-soft` | `linear-gradient(135deg, #FFF1F6 0%, #FFE4EE 100%)` | `linear-gradient(135deg, #F6F1FB 0%, #ECE2F6 100%)` | Soft lilac gradient surface |
| `--grad-gold` | `linear-gradient(135deg, #F2C6A0 0%, #D9A46A 100%)` | **`linear-gradient(135deg, #F2C6A0 0%, #D9A46A 100%)`** | **KEEP UNCHANGED** |
| `--shadow-sm` | `0 2px 10px rgba(232, 76, 136, .08)` | `0 2px 10px rgba(134, 92, 179, .09)` | Soft lilac-tinted shadow |
| `--shadow-md` | `0 10px 30px rgba(232, 76, 136, .14), 0 2px 8px rgba(43, 30, 36, .05)` | `0 10px 30px rgba(134, 92, 179, .14), 0 2px 8px rgba(42, 29, 51, .05)` | Medium shadow |
| `--shadow-lg` | `0 24px 60px rgba(232, 76, 136, .20), 0 6px 18px rgba(43, 30, 36, .06)` | `0 24px 60px rgba(134, 92, 179, .19), 0 6px 18px rgba(42, 29, 51, .06)` | Large shadow |
| `--shadow-btn` | `0 10px 24px rgba(232, 76, 136, .35), inset 0 1px 0 rgba(255, 255, 255, .45)` | `0 10px 24px rgba(134, 92, 179, .30), inset 0 1px 0 rgba(255, 255, 255, .42)` | Primary button shadow |
| `::selection` | `#FBD3E4` | `#E3D4F3` | Text selection highlight |

### B. Key Component Color Mapping (Match the Reference Mockup)
- **Header (`.site-header` in `style.css` & `homepage.css`):**
  - Background: `rgba(255, 253, 255, .94)` (or `rgba(251, 249, 252, .94)`) with subtle bottom border `rgba(158, 119, 199, .16)` and shadow `0 8px 28px rgba(62, 39, 86, .07)`.
  - Wordmark `Gisoo` (`.brand-wordmark > span`): `linear-gradient(135deg, #865CB3, #A884CF 58%, #B998DA)` (soft lilac gradient matching the mockup); `BEAUTY` subtext: `#7E6C8F`.
  - Login button (`.login-link`): `linear-gradient(135deg, #B592D6, #946DC0)` with `#fff` text and shadow `0 7px 18px rgba(134, 92, 179, .24)`.
  - Header circular action buttons (`.header__search-toggle`, `.header-action--wishlist`, `.header-action--cart`): white bg, border `#E3D8EE`, shadow `0 5px 16px rgba(134, 92, 179, .10)`.
- **Story highlight ring (`.story-highlight__ring`):**
  - `conic-gradient(from 210deg, #D5BFEB, #9E77C7, #7F55AD, #C4A8E0, #D5BFEB)` with shadow `0 7px 18px rgba(134, 92, 179, .22)`.
- **Eyebrow pills (`.eyebrow`, `.eyebrow--light`):**
  - Use a filled lilac pill `background: #8B62B8; color: #FFFFFF;` (`4.63:1` contrast) to echo the mockup while staying crisp and readable (use `background: #EDE3F7; color: #63408A;` (`6.44:1`) for `.home-cta--soft` and secondary soft eyebrow badges such as `.cart-page__eyebrow` / `.account-eyebrow` where a light pill looks cleaner).
- **Category cards (`.home-category-card`):**
  - Border `rgba(218, 202, 234, .82)`, background `radial-gradient(circle at 30% 10%, #fff 0 10%, transparent 46%), linear-gradient(145deg, #fff 3%, #F6F1FB 65%, #EFE6F7)`, art box `linear-gradient(145deg, #fff, #ECE2F6)`, neutral-lilac shadow `rgba(74, 50, 99, .10)`, arrow `#9E77C7`.
- **Deals / Special Offers section (`.deals-section`):**
  - Background gradient matching the mockup: `linear-gradient(180deg, #E4D6EF 0%, #CCB5DF 52%, #BFA5D5 100%)`.
  - **Important contrast fix over the light top of `.deals-section`:** in the mockup, white heading text on `#E4D6EF` is very faint. Set `.home-section-heading--deals` & `.home-section-heading--deals h2` to dark plum **`#35204B`** (`10.39:1` on `#E4D6EF`), `.eyebrow--light` to `background: #8B62B8; color: #FFFFFF;` (`4.63:1`), and `.deals-mark` to `background: rgba(134, 92, 179, .22); color: #4C2F6B; border: 1px solid rgba(134, 92, 179, .30);` (and if `.deals-section` has any `.text-link`, style it `#4C2F6B`).
- **Product cards (`.home-product-card`, `.product-card`):**
  - Image backdrop: `radial-gradient(ellipse at 50% 35%, #fff 0, transparent 65%), linear-gradient(150deg, #FAF7FD, #EFE6F7)`.
  - Discount badge (`.home-product-card__discount`, `.badge--discount`): `#8B62B8` (or `var(--grad-primary)`) with `#fff` text.
  - Brand label (`.home-product-card__brand`, `.product-card__brand`): warm muted gold-taupe `#9E7B56` (ties cleanly to the gold announcement bar while remaining legible on white).
  - Price (`strong`, `.price-now`): **`#5B3A7E`** or **`#6D4894`** (high contrast).
  - Deal countdown box (`.deal-countdown`): `background: #F3EDF9; color: #5B3A7E;`.
  - Add-to-cart button (`.home-add-button`): `linear-gradient(135deg, #B592D6, #8F67BC)` with `#fff` text, shadow `0 6px 14px rgba(134, 92, 179, .22)`. Disabled: `#E6E0EC` bg, `#8E8099` text.
  - Inline cart stepper (`.cart-stepper` in `style.css`): border `#9E77C7`, bg `#FAF7FD`, shadow `rgba(134, 92, 179, .12)`, buttons `#6D4894`, hover `#EFE6F8`, active `#E3D4F3`, value `#2A1D33`, `.is-remove` `#B23A3A` (red for delete).
- **Wishlist heart button (`.wishlist-toggle`):**
  - Default border `rgba(216, 200, 232, .95)`, icon color `#865CB3`, saved (`.is-saved`) color `#7A4FA8` on `linear-gradient(145deg, #F5EFFB, #E6D8F5)`.
- **Trust / Assurance cards (`.assurance-card`):**
  - Border `#E5DBF0`, bg `linear-gradient(145deg, #fff, #F8F4FC)`, shadow `0 8px 22px rgba(62, 39, 86, .06)`, icon container `#F0E8F8`, small text `#7B6B8A`.
- **Footer (`.site-footer`):**
  - Matching the dark plum footer in the mockup: `background: linear-gradient(145deg, #24132C, #1B0D21 78%); color: #F4EEF9;`.
  - Footer wordmark (`.brand-wordmark--footer > span`): `linear-gradient(135deg, #F3EAF9, #C9AEE2)`; `small`: `#C2AFD4`.
  - Body text / links / contact: `#D5C8E0` (hover `#FFFFFF`); Instagram link `#EFE5F8`; contact icons `#C9AEE2` (or keep soft gold `#F2C6A0` — `#C9AEE2` matches the mockup cleanly); bottom muted text `#A997B8`.
- **Bottom mobile tab bar (`.bottom-nav--glassy`):**
  - Surface: `rgba(251, 249, 253, .88)` (fallback `#FBF9FD`), shadow `0 9px 24px rgba(56, 34, 78, .15)`.
  - Inactive item: `#746382`.
  - Active item (`.is-active`): `linear-gradient(145deg, rgba(255, 255, 255, .36), transparent 52%), linear-gradient(135deg, #B996DC, #9870C2 60%, #8157AE)`, shadow `0 6px 13px rgba(134, 92, 179, .26)`.
  - Cart badge (`.bottom-nav__badge`): `#8B62B8` with `#fff` text and `#fff` border.
- **Checkout (`public/assets/css/checkout.css`):**
  - Progress track `#E8DFF2`, fill `linear-gradient(90deg, #B996DC, #8E65BA)`, current step `#9E77C7` (shadow `rgba(134, 92, 179, .28)`), done step stays green `#3F9C6E`.
  - Delivery cards, saved addresses, accordions, pill buttons, summary highlight, subtotal/grand total: swap all `#df4b85` / `#b74b79` / `#bb4e7c` / `#c65f8a` / `#fff0f5` / `#fff8fa` / `#ead8df` / `#f1dce4` to the lilac palette (`#9E77C7`, `#865CB3`, `#6D4894`, `#F3EDF9`, `#FAF7FD`, `#DDD0EA`, `#E6DCF0`).
  - Bank card (`.checkout-bank`): `linear-gradient(135deg, #633F8C 0%, #8E65BA 55%, #B491D6 100%)` with shadow `0 14px 28px rgba(99, 63, 140, .24)` (crisp white card number & copy button).
  - Dropzone (`.checkout-drop`): border `#C9B2E2`, bg `#FAF7FD`, hover/dragover border `#8E65BA`, bg `#F2EAF9`.
  - Order success sparkles: `::before` `#D9A46A` (soft gold), `::after` `#9E77C7` (lilac); checkmark stays green `#68A47E`.
  - Error alerts/messages (`.checkout-alert`, `.checkout-error--box`, `.checkout-error`, `.checkout-warning`): clean red danger tones (`#FDECEC` bg, `#F3B7B7` border, `#9E2A2A` text).
- **Admin panel (`/admin`), Jalali picker, Owner panel (`/malek`), & standalone pages:**
  - Page bg: `#FBF9FC`; text: `#2A1D33`; muted text: `#746382`; card border: `#E6DCF0`; input border: `#DDD0EA`; shadow: `rgba(74, 50, 99, .08)` / `rgba(134, 92, 179, .10)`.
  - Brand text / links / active picker value: `#6D4894` (hover `#5B3A7E`).
  - Primary buttons (`.admin-button`, `.owner-button`, `.button`, `.jwp-confirm`, `service-unavailable.php` link): `#936BBE` (hover `#7E54AD`), white text.
  - Quiet buttons / badges / picker highlight (`.admin-button--quiet`, `.button--quiet`, `.admin-status`, `.jwp-highlight`, `.jwp-zone`, `.jwp-clear-inline`, `.jwp-actions button`, `.mark` in `maintenance.php`): `#F3EDF9` bg, `#63408A` text.
  - Focus ring (`:focus`): border `#865CB3`, outline `3px solid rgba(134, 92, 179, .24)`.
  - Checkbox `accent-color`: `#8E65BA`.
  - Danger/alert elements (`.admin-alert`, `.owner-notice`, `.status--on`, `.admin-error`, `.notice--error`): clean red (`#FDECEC` bg, `#9E2A2A` / `#B23A3A` text).
  - Notice/success elements (`.admin-notice`, `.notice`, `.status--off`): keep green (`#EAF8F1` / `#28784F`).
- **UI 3D Icons (`public/assets/icons/3d/`) & `public/assets/img/favicon.svg`:**
  - Recolor only the pink/rose stops and shadow fills (keep white highlights and small gold sparkles `#F2C6A0` if present) using `#E4D6F3` (light), `#B693D8` (mid), `#865CB3` (deep), and `#9E77C7` (shadow) in:
    - `public/assets/img/favicon.svg`
    - `public/assets/icons/3d/about.svg`
    - `public/assets/icons/3d/faq.svg`
    - `public/assets/icons/3d/lock.svg`
    - `public/assets/icons/3d/return.svg`
    - `public/assets/icons/3d/shield.svg`
    - `public/assets/icons/3d/sparkle.svg`
    - `public/assets/icons/3d/support.svg`
    - `public/assets/icons/3d/truck.svg`

---

## 3. Complete File Checklist
Update every pink/rose hex and `rgba(...)` value (including hover, shadow, border, and gradient stops) in all of these files:

**CSS (`public/assets/css/`):**
- [ ] `public/assets/css/style.css` (keep `--accent`, `--accent-soft`, `--grad-gold`, `.announcement-bar`, `.announcement-bar__item::after` gold!)
- [ ] `public/assets/css/homepage.css`
- [ ] `public/assets/css/wishlist-tabs.css`
- [ ] `public/assets/css/categories.css`
- [ ] `public/assets/css/pages.css`
- [ ] `public/assets/css/cart.css`
- [ ] `public/assets/css/checkout.css`
- [ ] `public/assets/css/account.css`
- [ ] `public/assets/css/auth.css`
- [ ] `public/assets/css/jalali-wheel-picker.css`
- [ ] `public/assets/css/support-fab.css` (**only** `.support-fab__item` `#FFF9FC` → `#F8F5FC`; keep blue toggle and brand glow shadows!)

**Views with inline colors (`src/views/`):**
- [ ] `src/views/layouts/admin.php`
- [ ] `src/views/admin/catalog-list.php`
- [ ] `src/views/admin/homepage-banner-form.php`
- [ ] `src/views/admin/homepage.php`
- [ ] `src/views/admin/order-detail.php`
- [ ] `src/views/owner/login.php`
- [ ] `src/views/owner/dashboard.php`
- [ ] `src/views/pages/maintenance.php`
- [ ] `src/views/pages/service-unavailable.php`
- [ ] `src/views/partials/home-banner.php`
- [ ] `src/views/partials/order-payment.php`

**SVG icons & favicon:**
- [ ] `public/assets/img/favicon.svg`
- [ ] `public/assets/icons/3d/{about,faq,lock,return,shield,sparkle,support,truck}.svg`

*(Also note: `public/assets/js/` and PHP controllers/models do not hold theme colors, so do not modify them.)*

---

## 4. Verification Before Opening the PR
1. **No leftover pink/rose colors:** run a quick scan across `public/assets/css/`, `src/views/`, `public/assets/img/favicon.svg`, and the 8 recolored SVGs to confirm zero pink/magenta colors (HSL hue roughly `305°–350°` with saturation `> 12%`) remain outside allowed exceptions (`.support-fab__item--instagram` glow shadow and true semantic reds with hue `350°–360°` / `0°–12°`). Also verify `grep -rn` for old signature colors (`E84C88`, `DF4B85`, `D9437D`, `C94F9E`, `FBD3E4`, `FFF0F5`, `FFF8FA`, `F6DCE6`, `F2DCE5`, `EAD8DF`, `232, 76, 136`, `232,76,136`, `223, 75, 133`) returns **0 matches** in the edited files.
2. **Gold announcement bar preserved:** verify `style.css` still defines `--grad-gold: linear-gradient(135deg, #F2C6A0 0%, #D9A46A 100%)` and `.announcement-bar` uses `var(--grad-gold)` with `#8A5A2B` stars.
3. **PHP syntax & CI:** run `php -l` (if available) on all edited `.php` files, and confirm the `Phase 4A verification` (`phase4a`) GitHub Actions workflow is **green** on the PR (including all Playwright storefront, admin, and `390px` mobile checkout assertions).
4. **No unintended diffs:** verify `git diff --name-only` only includes files from the checklist above (zero DB, JS, controller, model, or deploy changes).
