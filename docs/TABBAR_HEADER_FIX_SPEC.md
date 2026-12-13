# TABBAR + HEADER FIX SPEC (Phase 2 polish)

Status: approved by owner (2026-12-14) for implementation on top of current `main`.

## Context / confirmed bugs
- Mobile bottom tab bar shipped (PR #18) but needs UX fixes.
- Incognito test confirmed speed is fine; the earlier "Categories does nothing" was caused by stale cached `app.js` (same filename, no cache-busting). `wishlist-tabs.css` was a new filename so it loaded fresh.
- Blue tap highlight still appears on tab tap (CSS issue).
- Owner decision: Categories tab must NOT open the hamburger/drawer; it must open a dedicated categories page.

## Owner decisions (must follow)
1. Remove the blue/default mobile tap highlight on bottom tab items.
2. Bottom tab "دسته‌بندی‌ها" must navigate to a real categories page (not open the hamburger drawer).
3. `/categories` page should be simple: a clean grid/list of all active categories (image/icon + name), each linking to `/category/{slug}`. Same glassy/lightweight visual language as the site.
4. Make the bottom tab bar smaller/more delicate (all 4 tabs), while keeping touch targets comfortable (>=44px).
5. Make tab switching feel nicer/prettier (small, lightweight transition/indicator motion; respect `prefers-reduced-motion`).
6. Make the mobile header more delicate/compact (less vertical space; smaller/tighter logo/search/header padding) without hurting readability or usability.
7. Add cache-busting for static assets (at least `app.js`, and `wishlist-tabs.css` / other local CSS as appropriate) so future deploys do not get stuck on stale cached JS/CSS.

## Scope

### A) Bottom tab bar
- Keep 4 tabs: Home (`/`), Categories (`/categories`), Cart (`/cart`, badge), Account (`/auth`).
- Categories becomes a normal link to `/categories` (remove drawer-open button behavior from the tab).
- Active state: Home on `/`; Categories on `/categories` and `/category/*`; Cart on `/cart`; Account on `/auth` and `/account*`.
- Visual: smaller height/padding/icon/label/gap/radius/insets; reduce body bottom padding to match. Keep glassy look but lighter.
- Interaction: `-webkit-tap-highlight-color: transparent;` on tab items; `touch-action: manipulation;` and a quick subtle active/pressed feedback. No blue flash.
- Motion: smooth but subtle active-indicator/tab transition (transform/opacity only). Must feel nicer when moving between tabs/pages; no heavy animation.
- Safe-area: keep `env(safe-area-inset-bottom)` padding.

### B) Categories page
- Route: `GET /categories` (public storefront route).
- Content: all active categories (reuse existing Category model/data), showing name + image/icon/placeholder + link to existing category page.
- Empty state: friendly Persian message if no categories.
- SEO: proper title/meta/canonical using existing helpers.
- Keep existing `/category/{slug}` pages unchanged.

### C) Mobile header
- Reduce vertical bulk on mobile: tighten header-main padding, logo mark/text size, icon button sizes, search field height/padding.
- Keep sticky behavior, search toggle, hamburger menu, logo, and account/wishlist/login actions working.
- Do not break desktop layout.

### D) Cache busting
- Add a small asset versioning strategy for local assets (e.g. `asset()` appends `?v=` based on filemtime or app version file). Apply to `app.js` and local CSS includes in layout.
- Keep it simple and compatible with DirectAdmin/shared hosting.

## Non-goals
- No redesign of category product pages.
- No cart/checkout/auth backend changes.
- No new dependencies/build step.

## Acceptance criteria
- On normal mobile browser refresh (not only incognito), new JS loads after deploy (cache-busted URL).
- Tapping Categories tab opens `/categories` page (not hamburger drawer).
- `/categories` shows active categories and links work to `/category/{slug}`.
- No blue tap highlight on bottom tabs; tap feedback feels clean and responsive.
- Bottom tab bar is visibly smaller/more delicate but still easy to tap.
- Active tab indicator/switch feels nicer (subtle).
- Mobile header is visibly more compact/delicate with no broken layout.
- Desktop unaffected; bottom nav hidden >=900px.
- No regression: wishlist toggle, cart badge, drawer from header hamburger, `/malek`, maintenance lock.
