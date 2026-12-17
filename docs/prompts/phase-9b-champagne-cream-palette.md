# Phase 9B — Storefront Champagne Cream + Gold Accents (keep lilac primary)

## 1. Goal
Keep **lilac/plum as the brand primary** (کارفرما: سایت یاسی باشد) but stop the storefront from reading as “only white + one pale purple.” Add **very mild cream** surfaces and **champagne gold** as a small third accent (~10% of the page), without copying any competitor beauty site.

Approved combination: **یاسی + سفید و کرم خیلی ملایم + طلایی شامپاینی**.

Primary viewport: mobile `360–430px`. Desktop must stay cohesive.

## 2. Strict Guardrails
- **Zero database / schema / seed / contract** edits.
- **Zero `/admin` and `/malek`:** do not touch `admin-panel.css/js`, `layouts/admin.php`, `views/admin/*`, `views/owner/*`, admin/owner controllers.
- **Zero checkout/cart/auth logic:** do not change controllers, models, `checkout.js`, `cart.php`, `checkout.php`, `order-success.php` copy.
- **Do not touch** `bottom-tabs.php`, `wishlist-tabs.css` (`.bottom-nav--glassy`), `support-fab.php`, `support-fab.css`. FAB stays **blue `#2F6BFF`**.
- **Do not change** `support.svg`, `phone.svg`, `whatsapp.svg`, `instagram.svg`.
- Keep buy button + inline `+ 1 -` stepper markup/hooks.
- Keep `body.storefront` font-size `<= 14.5px`.
- Zero `innerHTML` / CDNs.
- Keep `.wishlist-toggle` positioning contract (no `position: relative` on `.wishlist-toggle` itself).
- Keep gold **announcement bar** (`var(--grad-gold)`). Do not recolor it lilac.

## 3. Palette (CSS variables only on storefront)

Update `:root` in `public/assets/css/style.css` (storefront already uses these; admin has its own file — leave it):

| Token | New | Role |
| --- | --- | --- |
| `--bg` | `#FBF6F0` | page cream (very mild, not yellow) |
| `--bg-tint` | `#F4EBE3` | section bands / rails |
| `--card` | `#FFFFFF` | cards stay porcelain white |
| `--primary` | `#7E4FB8` | **unchanged** lilac buttons/links |
| `--primary-dark` | `#633599` | **unchanged** |
| `--primary-deep` | `#4E2278` | **unchanged** headings/icons |
| `--accent` | `#C9A36A` | champagne gold (slightly cooler than current `#D9A46A`) |
| `--accent-soft` | `#E8D4B0` | gold wash |
| `--text` | `#1F1826` | **unchanged** |
| `--text-soft` | `#685D73` | **unchanged** |
| `--border` | `#E8DFD4` | warm hairline (not cold gray-lilac) |
| `--grad-gold` | `linear-gradient(135deg, #E8D4B0 0%, #C9A36A 100%)` | announcement bar + gold chips |
| `--grad-soft` | `linear-gradient(135deg, #FBF6F0 0%, #F4EBE3 100%)` | soft cream wash |
| `--grad-primary` | keep existing lilac gradient | primary buttons stay lilac |

`--success` / `--danger` unchanged.

Do **not** introduce pink, rose, or extra hues.

## 4. Where cream vs white vs gold appear

Apply via existing classes in `style.css` / `homepage.css` / `categories.css` / `account.css` / `pages.css` / `cart.css` / `auth.css` as needed. Prefer tokens, not one-off hex unless matching an icon.

**Cream (background, not cards):**
- `body.storefront` page background → `--bg`.
- Homepage section bands (category rail wrap, newest wrap, assurance row) → `--bg-tint` or `--grad-soft` so they read as a second surface vs white cards.
- Footer may stay deep plum (`#1E1028` / existing dark footer). Do not cream the footer.

**White:**
- Product cards, category cards, deal card body, account cards, forms, header bar remain `#FFFFFF`.

**Champagne gold (~10%, details only — not large fills):**
- Keep `.announcement-bar` on `--grad-gold`.
- Discount chips, deal countdown time, thin gold hairlines on deal/spotlight card, small icon gold strokes already using `#C99352` → align to `#C9A36A` **only if** you edit those 12 storefront SVGs. Optional: leave SVG gold `#C99352` (close enough). Prefer CSS chips over re-drawing icons.
- Do **not** turn primary CTA buttons gold. **افزودن به سبد** stays lilac `--primary`.
- Do **not** gold the support FAB.

**Lilac stays the brand:**
- Links, primary buttons, headings, active states, account status “paid” pills, icon stroke `#4E2278`.

## 5. Out of scope
- No layout/grid/header/drawer/rail rewrites (Phase 9 already shipped).
- No new sections, no copy changes except if a CSS class rename is required (avoid).
- No admin contrast retuning.

## 6. Tests
- Run `php -l` on any touched PHP.
- Do not weaken Playwright selectors. If a CSS assertion pins an old hex, update only that expected color to the new token value.
- `Phase 4A verification` must stay green.

## 7. Done when
Storefront still clearly **یاسی**, but the page no longer looks like empty white: cream bands + white cards + small champagne gold details + unchanged gold top bar.
