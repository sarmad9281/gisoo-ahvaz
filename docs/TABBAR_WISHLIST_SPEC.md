# Glassy Tab Bar + Wishlist (Phase 2 UI)

Confirmed direction: **glassy / glossy** (premium, feminine, lightweight). No heavy 3D/WebGL libs.

## 1) Bottom mobile tab bar
Add a fixed bottom navigation on mobile (and small screens). Glassy/3D style, not plain.

### Items (4)
1. **خانه** → `/`
2. **دسته‌بندی‌ها** → opens the existing category drawer/menu (same behavior as header menu button)
3. **سبد خرید** → `/cart` (show cart count badge when > 0)
4. **حساب من** → `/auth` (guest) or `/account` later; for now `/auth` is fine

### Behavior / style
- Glassy frosted surface (`backdrop-filter` blur with solid fallback), soft border/highlight, rounded.
- Active item has a clear 3D/glossy indicator (not just color change).
- Safe-area padding for mobile (`env(safe-area-inset-bottom)`).
- Does not cover content (add bottom padding to page when tab bar visible).
- Hidden/adjusted appropriately on desktop if layout already has header nav; mobile-first priority.
- Lightweight animations only (`transform`/`opacity`).

## 2) Header change
- Replace the logged-in cart icon in header with a **wishlist/favorites** icon/link (`/wishlist`).
- Cart remains available in bottom tab bar.
- Keep search and account/login behavior.

## 3) Wishlist (favorites)
Simple wishlist feature (login-gated like cart).

### Data
- Table `wishlists` (or `wishlist_items`): `id`, `user_id`, `product_id`, unique(user_id, product_id), timestamps.
- Add idempotent migration file under `database/migrations/`.

### Routes
- `GET /wishlist` — wishlist page (requires login; guest sees friendly login prompt/redirect behavior consistent with site)
- `POST /wishlist/toggle` — add/remove product (CSRF, login required)

### UI
- Heart/wishlist button on product cards and product page.
- Guest click: show existing login-required modal (reuse pattern) with appropriate message.
- Logged-in click: toggle via POST form/fetch-safe progressive enhancement (works without JS as normal POST).
- Wishlist page: list saved products with remove action and empty state.

## Constraints
- PHP 8 + MySQL PDO, no Node build, no new heavy deps.
- CSRF on all POSTs.
- Keep performance good; no large libraries.
- `/admin` remains reserved for future store admin panel.
