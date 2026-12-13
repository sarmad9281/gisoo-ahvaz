# Prompt: Phase 2 Tab Bar + Header Polish/Fix

You are the coding agent for `sarmad9281/gisoo-ahvaz` (PHP 8 + MySQL/PDO, no framework, RTL Persian storefront). Implement the bugfix/polish spec in `docs/TABBAR_HEADER_FIX_SPEC.md` on top of current `main`.

## Read first
- `docs/TABBAR_HEADER_FIX_SPEC.md` (source of truth)
- `docs/TABBAR_WISHLIST_SPEC.md` (previous feature context)
- `src/views/partials/bottom-tabs.php`
- `src/views/partials/header.php`
- `src/views/layouts/main.php`
- `public/assets/css/wishlist-tabs.css`
- `public/assets/css/style.css` (has existing `.bottom-nav` / mobile header rules — avoid conflicts)
- `public/assets/js/app.js`
- `src/helpers.php` (`asset()`)
- `src/controllers/CategoryController.php`, `src/models/Category.php`, `src/router.php`, `public/index.php`

## What to change

### 1) Fix stale-JS/cache issue
- Add cache-busting for local assets so updated JS/CSS is fetched after deploy.
- Preferred simple approach: make `asset()` append a version query (`?v=...`) using filemtime of the local asset file (fallback to app version constant/file). Keep it safe when file missing.
- Ensure layout uses versioned URLs for at least `public/assets/js/app.js` and local CSS files.

### 2) Bottom tab bar behavior + style
- Keep 4 tabs: خانه `/`, دسته‌بندی‌ها `/categories`, سبد خرید `/cart`, حساب من `/auth`.
- Change Categories tab from a drawer-opening `<button>` to a normal link to `/categories`.
- Active state must detect `/categories` and `/category/*` as Categories active.
- Make the bar smaller/more delicate (all 4 tabs): reduce min-height, paddings, icon size, label size, gaps, inset, radius, shadow; reduce body mobile bottom padding to match. Keep it comfortable to tap (>=44px target).
- Remove blue tap highlight on `.bottom-nav__item` (`-webkit-tap-highlight-color: transparent`) and add `touch-action: manipulation`; add subtle quick pressed feedback.
- Make switching/active feel nicer with lightweight transform/opacity/color transition (respect `prefers-reduced-motion`). No heavy animation.
- Resolve conflicts with old `.bottom-nav` rules in `public/assets/css/style.css` (old mobile `display:flex` and `body padding-bottom:74px`). The new glassy nav styles must be authoritative.
- Keep safe-area bottom inset.

### 3) New categories page
- Add `GET /categories` route and controller/view.
- Show active categories in a simple, pretty mobile-first grid/list (image or clean placeholder + Persian name). Each item links to the existing `/category/{slug}` page.
- Reuse existing Category model/query patterns; do not break existing category detail pages.
- Add proper page title/meta/canonical.

### 4) Mobile header more delicate
- On mobile, reduce header vertical bulk: tighten paddings/gaps, make logo mark/text a bit smaller, make icon buttons/search field slightly more compact.
- Keep header usable and readable; do not break desktop.
- Keep hamburger drawer working from the header button.

## Constraints
- No framework, no build step, no new deps.
- Do not touch unrelated features.
- Do not regress `/malek` owner panel, maintenance lock behavior, wishlist, cart badge, or existing routes.
- Keep routes/controllers split by concern (add a small controller/view for categories index if needed; don't overload unrelated controllers badly).

## Acceptance checks
- `php -l` on changed PHP files.
- `node --check public/assets/js/app.js`.
- Manual sanity: bottom nav links go to `/`, `/categories`, `/cart`, `/auth`; categories no longer opens drawer; drawer still opens from header hamburger; no blue tap highlight; tab bar smaller; header smaller on mobile; active states correct; cart badge still renders.
- `git diff --check`.

## Deliverable
- Commit on the assigned arena branch, push, and report commit SHA + changed files + checks run. Do not merge.
