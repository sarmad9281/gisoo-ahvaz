# Prompt: Phase 2C — Checkout (login-gated, card-to-card only, settings-driven)

You are the coding agent for `sarmad9281/gisoo-ahvaz` (PHP 8 + MySQL/PDO, no framework, RTL Persian storefront).

## Read first
- `docs/CHECKOUT_SPEC.md` — **source of truth for this phase.** Follow it literally; it contains the owner decisions, the settings values, the readiness rule, the order transaction and the 24-item acceptance checklist.
- `docs/CART_SPEC.md` — the cart contract you are building on (guest cart, merge-on-login, 50-row cap, stock clamping).
- `docs/AUTH_SPEC.md` — how `$_SESSION['user_id']` is set; `AuthController::safeReturnTo` already accepts `/checkout` as `return_to`.
- `src/controllers/CartController.php` — POST + CSRF + `safeReturnPath` + `validatedInt` + `renderUnavailable` patterns to copy.
- `src/models/Cart.php` — `items()`, `resolveCart()`, `invalidateCountCache()`, `currentKey()`; the transaction/locking style to follow.
- `src/controllers/AuthController.php` — `normalizeMobile` / `normalizeDigits` / `characterLength` (private). Either reuse by extracting shared helpers or duplicate carefully; do not break auth.
- `src/models/Setting.php` — `get()` / `all()` and the config fallbacks for `shipping_*` and `payment_*`.
- `src/views/pages/cart.php` + `public/assets/css/cart.css` + `public/assets/css/auth.css` — the visual language for checkout (glassy cards, RTL, mobile-first).
- `src/views/partials/login-required-modal.php` — how login is requested elsewhere (you will use a plain redirect to `/auth?return_to=…` instead).
- `database/schema.sql` (`orders`, `order_items`, `payments`, `addresses`, `settings`) and `database/seed.sql` (settings block).
- `database/migrations/2026_12_13_0001_homepage_phase1.sql` (tail: how it writes `settings` rows) and `database/migrations/2026_12_14_0001_auth_phase2a.sql` (idempotent style).
- `docs/DEPLOY.md` §«پیکربندی و رفتار» and `README.md` §«ویژگی‌ها» — two sentences to update (spec §۳-۲).

## Start
```bash
git fetch origin
git checkout arena/<your-branch>
git merge origin/main          # should be clean (main = 212c559)
```

## Required implementation (summary — details in the spec)

### 1) Settings values (spec §۳-۲)
- `settings`: `shipping_ahvaz_cost = 100000`, `shipping_post_cost = 195000`, `card_number = ""`, `card_owner = ""`. Keep `payment_zarinpal = false`, `payment_card_transfer = true`.
- Code fallbacks to the new amounts: `config/config.example.php` (`shipping.ahvaz_cost`, `shipping.post_cost`), `src/models/Setting.php` fallbacks, `src/sample_data.php` (only those four values), `database/seed.sql` (only those four values).
- **New small idempotent migration** `database/migrations/2026_12_15_0001_checkout_phase2c.sql` that touches **only `settings`**, with the conditional rules in spec §۳-۲ (update costs only when the row is absent or still the old placeholder 50000/80000; clear `card_number` only when it is the placeholder `۶۰۳۷-۹۹**-****-****`; clear `card_owner` only when it is `گیسو بیوتی`; insert flags only when absent). No table/column DDL.
- Update `docs/DEPLOY.md` and `README.md` sentences listed in spec §۳-۲.

### 2) Readiness + shipping rules
- `Checkout::cardTransferReady(): array` (spec §۴-۱): ready only when `payment_card_transfer` truthy, `payment_zarinpal` false, `card_number` has ≥16 digits after digit normalization and contains no `*`/`×`, and `card_owner` is non-empty after trim. Return `['ready'=>bool,'card_number'=>string,'card_owner'=>string,'reason'=>?string]`.
- `Checkout::shippingFor(string $province, string $city): array` → `ahvaz_courier` (+`setting('shipping_ahvaz_cost', 100000)`) only when province is خوزستان and city is اهواز; otherwise `post` (+`setting('shipping_post_cost', 195000)`). Never read costs from `$_POST`.
- Display formatting for the card number: Persian digits, groups of 4 joined by `-`, always `e()`d. Never log it.

### 3) Checkout page & order placement
- `CheckoutController::index()` at `GET /checkout` and `CheckoutController::placeOrder()` at `POST /checkout` (wire in `public/index.php`, require classes in `src/bootstrap.php`, remove the placeholder route from `PageController`).
- Guest → redirect `/auth?return_to=%2Fcheckout` (optionally with a flash note). Empty/unbuyable cart → empty state with links to `/cart` and `/products`.
- `ready=false` → the «به‌زودی» card with order summary and **no active order form, no sample card number anywhere in the DOM**.
- `ready=true` → full form per spec §۵-۳ (recipient name/mobile, province select of 31 Iranian provinces, city, mandatory postal code, address, note, shipping method derived from province/city), order summary with subtotal + shipping, card-to-card card. Normalize Persian/Arabic digits and remove spaces/hyphens; require exactly 10 digits on the server in both shipping preview and final order placement. Never rely only on browser `required` validation; preserve other old input when returning a field error. Legacy saved addresses with no code are not automatically changed, but checkout requires the customer to enter a valid code manually.
- `placeOrder()` per spec §۶: CSRF → auth → `ready` check (refuse to create any order when not ready) → buyable cart → validate → single DB transaction: re-check active/stock/price under lock, unique `order_no` (`GS-YYYYMMDD-` + 6 random uppercase/digits, retry on duplicate key), insert `orders` (`status='awaiting_payment'`, `payment_method='card_transfer'`, `payment_status='pending'`, `discount_toman=0`, `total=subtotal+shipping`), `order_items`, `payments` (`gateway='card_transfer'`, `status='initiated'`, `amount_toman=total`, `receipt_image=NULL`), clear the user's cart items, redirect to `/order/success/{order_no}`. Roll back on any failure; Persian 503 page; no SQL in output. **Do not decrement `products.stock`** in this phase (spec §۳-۱, §۱۱).

### 4) Order success page
- `GET /order/success/{order_no}` — only for the owning logged-in user, otherwise 404 (no leak). Content per spec §۸. Private page: no canonical, `ogUrl => false` (same pattern as search), `title` = `سفارش ثبت شد | گیسو بیوتی`.
- `/order/track` stays the «فاز ۳» placeholder.

### 5) Views / CSS
- `src/views/pages/checkout.php`, `src/views/pages/order-success.php`, `public/assets/css/checkout.css` (loaded in `src/views/layouts/main.php` only for those two views; remove the old placeholder-conditional `cart.css` loading if it was only for the checkout placeholder).
- RTL, mobile-first, no horizontal overflow at 320/390px, ≥44px touch targets, `inputmode`/`dir` on tel/postal fields, labelled fields, `aria-invalid`/`aria-describedby` on errors, old input preserved after a validation error.
- Progressive enhancement only: with JS disabled the form must still work (cheap shipping preview via a non-mutating request, or plain server round-trip — your choice, state it in the report).

## Constraints
- **No schema change**; no column DDL. The only new migration is the `settings`-only file above.
- No new PHP/JS dependency, no Node build step, no new icons (`public/assets/icons/3d/` only).
- Do not break: `/malek` owner panel, site lock, wishlist, header search, bottom tabs, cart badge, guest cart + merge-on-login, `/auth/*`, `/cart`, `/products`, `/product/{slug}`, homepage deals, FAB, announcement bar.
- Prepared statements everywhere, `e()` on every output, CSRF on every POST, prices/subtotal/shipping/total always computed server-side from the DB and `settings`.
- Persian, friendly, non-technical error messages. No «فاز» / placeholder wording on the new pages.
- Do **not** add any order/admin UI to `/malek`.

## Checks to report
- `git diff --check`
- `php -l` on every changed/new PHP file (if PHP CLI is unavailable, say so and use `php-parser`).
- Which of the 24 acceptance scenarios in `docs/CHECKOUT_SPEC.md` §۱۲ you exercised, how (browser / HTTP / DB), and which you could not test (the `ready=true` path needs `UPDATE settings SET value_json='"6063-1234-5678-9012"' WHERE \`key\`='card_number'` (plus a `card_owner`) in a test database — do it there, never commit real card data).
- Confirm the migration is idempotent on: fresh `schema.sql`+`seed.sql`, the old placeholder values (50000/80000 + sample card), and a database where an admin already set custom values (must not overwrite).
- The exact commit SHA and `git push` result.

## Out of scope
Receipt upload, payment confirmation/rejection, order status management, any employer admin panel, `/account/*`, `/order/track`, coupons, Zarinpal, SMS/OTP, stock decrement, `/malek` changes.
