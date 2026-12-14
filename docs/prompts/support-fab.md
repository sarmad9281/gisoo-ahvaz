# Prompt: Support floating button + phone / WhatsApp / Instagram 3D icons

You are the coding agent for `sarmad9281/gisoo-ahvaz` (PHP 8 + MySQL/PDO, no framework, RTL Persian storefront).

## Read first
- `docs/SUPPORT_FAB_SPEC.md` — **source of truth.** It has the exact settings keys, URL normalisation rules, HTML structure, CSS geometry, the 3D open animation, icon specs and the 10-item acceptance checklist.
- `src/views/partials/bottom-tabs.php` + `public/assets/css/wishlist-tabs.css` (lines ~47–130) — the glassy bottom tab bar you must not break; the FAB sits next to it on mobile.
- `src/views/layouts/main.php` — where partials, CSS and `app.js` are loaded; add the FAB partial and its stylesheet there.
- `src/controllers/OwnerController.php` — copy the `updateLock` pattern (CSRF, transaction, `Setting::set`, `flash_set`, redirect, 503 on no DB) for a new `updateSupport()` action.
- `src/views/owner/dashboard.php` — add one new card; keep the existing site-lock card untouched.
- `src/models/Setting.php` — `Setting::get/set` already exist; **no migration** — just new keys in `settings`.
- `src/helpers.php` (`e`, `fa_num`, `url`, `asset`), `src/sample_data.php` (`settings()` defaults) — add the four new keys with empty/false defaults so no fake numbers show.
- `public/assets/icons/3d/support.svg` and `truck.svg` — the house style for the three new 3D SVG icons.

## Start
```bash
git fetch origin
git checkout <branch given by PM>
git merge origin/main        # should be clean
```

## Required implementation (summary — details in the spec)
1. `src/models/Support.php` + bootstrap require: `Support::channels()` (validated/normalised phone → `tel:`, WhatsApp → `https://wa.me/98…`, Instagram → `https://instagram.com/<user>/`, all Persian digits converted, unsafe URLs rejected) and `Support::visible()`.
2. `src/views/partials/support-fab.php` (blue round toggle + menu with the 3 circular links), loaded in `main.php`; body gets `has-support-fab` when visible.
3. `public/assets/css/support-fab.css`: mobile-only (≤899px), bottom-left next to the tab bar (`inset-inline-end: 8px`), tab bar shrinks via `body.has-support-fab .bottom-nav.bottom-nav--glassy { inset-inline-end: 72px; }`, blue gradient circle 54px with white border, 46px white circular items, `perspective` + `rotateX(-78deg) scale(.55)` → open, staggered `transition-delay`, `z-index: 360`, reduced-motion fallback.
4. `public/assets/js/app.js`: toggle `is-open` / `hidden` / `aria-expanded`; close on outside click, Escape, or link click. No library.
5. New 3D icons: `public/assets/icons/3d/phone.svg`, `whatsapp.svg`, `instagram.svg` (64×64 viewBox, gradients, highlights — same style as existing icons).
6. `/malek`: new card «پشتیبانی و شبکه‌های اجتماعی» with `support_phone`, `support_whatsapp`, `support_instagram_url`, checkbox `support_fab_enabled`; route `POST /malek/support` (owner-auth + CSRF, validation with Persian errors + 422, transaction + `Setting::set`, flash, redirect). Register the route in `public/index.php` next to the other `/malek/*` routes.
7. `SampleData::settings()` gets the four keys (`support_fab_enabled => true`, others `''`).

## Constraints
- **No migration, no schema change**, no new dependency, no Node build.
- No hard-coded/fake phone numbers — empty settings ⇒ no FAB at all.
- Escape everything with `e()`; `href` only `tel:` / `http(s)`; WhatsApp & Instagram links get `target="_blank" rel="noopener noreferrer"`.
- Do not break: bottom tab bar (4 tabs, badge, active state), product page sticky add-to-cart, header, mobile menu, search, gold announcement bar, login modal, `/auth`, `/cart`, `/malek` site-lock card, `/admin` reservation.
- No horizontal scroll at 320 / 390 px.

## Checks to report
- `git diff --check`; `php -l` (or parser) on each changed PHP file; `node --check public/assets/js/app.js`.
- Which of the 10 acceptance items in `docs/SUPPORT_FAB_SPEC.md` §9 you actually exercised and how (HTTP/browser/DB); list what you could not test.
- Exact commit SHA and push result.
- Confirm explicitly: no migration, no new dependency.

## Out of scope
Editable announcement-bar texts, checkout (2C), other admin sections, desktop FAB.
