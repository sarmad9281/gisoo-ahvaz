# Prompt: Phase 2B — Shopping cart (guest + customer)

You are the coding agent for `sarmad9281/gisoo-ahvaz` (PHP 8 + MySQL/PDO, no framework, RTL Persian storefront).

## Read first
- `docs/CART_SPEC.md` — **source of truth for this phase.** Follow it literally; it contains the data model, merge rules, validation limits and the 20-item acceptance checklist.
- `docs/AUTH_SPEC.md` — how `$_SESSION['user_id']` is set (Phase 2A, already merged).
- `src/controllers/WishlistController.php` — the POST+CSRF+`safeReturnPath` pattern to copy.
- `src/models/Wishlist.php` — the per-request static cache pattern to copy.
- `src/models/Product.php` — `final_price()`/`discount_percent()` helpers live in `src/helpers.php`; products already expose `stock`, `is_active`.
- `src/controllers/PageController.php` — current placeholder `cart()` / `checkout()` / `cartAdd()`.
- `src/views/partials/product-card.php`, `home-product-card.php`, `src/views/pages/product.php` — the three "add to cart" buttons.
- `src/views/partials/bottom-tabs.php` — cart badge.
- `src/views/pages/wishlist.php` + `public/assets/css/wishlist-tabs.css` — the visual language for a list page (glassy, feminine, RTL).

## Start
```bash
git fetch origin
git checkout arena/62b83ddd-gisoo-ahvaz
git merge origin/main          # should be clean
```

## Required implementation

### 1) Data — no migration
`carts` and `cart_items` already exist with the exact columns you need (see spec §2). **Do not add a migration.** Do not change `schema.sql` unless you find a real mismatch with the existing tables — and if you do, report it instead of silently altering it.

### 2) `src/models/Cart.php`
Implement at minimum:
- `currentKey(): string` → `'user:{id}'` for a logged-in customer, otherwise `'guest:' . session_id()` (spec §3).
- `resolveCart(bool $create = false): ?array` — find-or-create the row for the current key. Use `INSERT ... ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)` so a race between two tabs cannot create duplicates.
- `items(): array` — join `cart_items` → `products` → `categories`, plus the first `product_images` row, returning `final_price` and the stock so the view needs no extra queries.
- `count(): int` — `SUM(quantity)`, cached statically per request (spec §7).
- `add(int $productId, int $quantity): array` — returns a result descriptor (`['ok'=>bool,'quantity'=>int,'limited'=>bool,'stock'=>int,'message'=>?string]`) so the controller stays thin. Must clamp to `stock`, refuse `stock = 0`, and enforce the 50-row cap.
- `updateQuantity(int $itemId, int $quantity): array`, `remove(int $itemId): bool`, `clear(): void`.
- `mergeGuestInto(int $userId, ?string $guestSessionId): void` — the exact rules in spec §4, inside a transaction, and it must **never** throw into the login/register flow.
- `pruneStaleGuestCarts(): void` — spec §9, probabilistic, silent on failure.
- Every query prepared; every method tolerates `Database::connection() === null` (the site renders from sample data when the DB is absent — do not fatal).

### 3) `src/controllers/CartController.php`
- `index()` — renders the cart page. Replaces `PageController::cart()`.
- `add()`, `update()`, `remove()`, `clear()` — POST + CSRF, `filter_var` validation, friendly Persian flash messages, redirect back to a validated `return_to` (same `safeReturnPath` rules as wishlist, default `/cart`).
- Keep the route path `/cart/add` unchanged (existing forms point at it). Wire the new routes in `public/index.php` and remove `PageController::cartAdd`.
- Leave `PageController::checkout()` as the placeholder.

### 4) Views
- `src/views/pages/cart.php` — according to spec §6: item rows with thumbnail, name link, brand, unit price, quantity stepper, row total, delete button; order summary; empty state; trust card.
- `public/assets/css/cart.css` — glassy/feminine, mobile-first, RTL. Load it from `src/views/layouts/main.php` the same way `auth.css` is loaded (only where needed).
- Update the three add-to-cart buttons so a **guest** can add (remove `data-login-required` from cart buttons only — wishlist keeps its login modal).
- Update `bottom-tabs.php` (and the header if it shows a cart icon) to read the badge count from `Cart::count()`.

### 5) Auth tie-in
- In `AuthController::register()` and `AuthController::login()`, after `session_regenerate_id(true)` and setting `$_SESSION['user_id']`, call `Cart::mergeGuestInto(...)` **before** the redirect. Wrap it in `try/catch` and `error_log` so a cart failure can never block authentication.
- On logout, reset the cart badge (`unset($_SESSION['cart_count'])`) and leave the customer's cart rows intact.

## Constraints
- No migration, no schema change.
- No new heavy dependencies; no Node build step.
- Do not break: `/malek` owner panel, site lock, wishlist, header account menu, bottom tabs, categories, `/auth/*`.
- Prices always come from the DB (`final_price()`), never from the request.
- Prepared statements everywhere, `e()` on every output, CSRF on every POST.
- Persian, friendly, non-technical error messages. No SQL or stack traces to the user.

## Checks to report
- `git diff --check`
- `php -l` on every changed PHP file (if PHP CLI is unavailable, say so and use `php-parser`).
- Which of the 20 acceptance scenarios in `docs/CART_SPEC.md` §12 you actually exercised, and how (browser / HTTP / DB), plus which you could not test.
- The exact commit SHA and `git push` result.
- Confirm explicitly: **no migration was added**, and the existing `carts`/`cart_items` columns were sufficient.

## Out of scope
Addresses, shipping calculation, checkout order creation, coupons, Zarinpal, card-transfer receipt upload — all Phase 2C/5.
