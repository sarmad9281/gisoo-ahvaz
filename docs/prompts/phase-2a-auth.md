# Prompt: Phase 2A Customer Auth (mobile + password)

You are the coding agent for `sarmad9281/gisoo-ahvaz` (PHP 8 + MySQL/PDO, no framework, RTL Persian storefront). Implement `docs/AUTH_SPEC.md` on top of current `main`.

## Read first
- `docs/AUTH_SPEC.md` (source of truth)
- `docs/PROJECT_SPEC.md` (overall product)
- `public/index.php` (routes)
- `src/bootstrap.php` (manual requires / boot)
- `src/helpers.php` (csrf/flash/redirect/url/asset/view)
- `src/controllers/PageController.php` (current `/auth` placeholder)
- `src/controllers/WishlistController.php` (session `user_id` convention + safe return_to pattern)
- `src/controllers/Controller.php`
- `src/models/Setting.php` / other models for style
- `src/views/partials/header.php`, `src/views/partials/login-required-modal.php`, `src/views/partials/bottom-tabs.php`
- `database/schema.sql` and existing migrations in `database/migrations/`

## Required implementation

### 1) Data/schema
- `users` already has `mobile`, `password_hash`, `role`, `is_active`.
- Add `recovery_pin_hash` (nullable VARCHAR(255)) for password reset PIN.
- Update `database/schema.sql` for fresh installs.
- Add idempotent migration file (e.g. `database/migrations/2026_12_14_0001_auth_phase2a.sql`).
  - Must be safe to run repeatedly.
  - Use MySQL/MariaDB-compatible idempotent pattern (for `ADD COLUMN`, use INFORMATION_SCHEMA + prepared statement; `CREATE TABLE IF NOT EXISTS` is fine for new tables).
- Add a small rate-limit table if you use DB throttling (idempotent), e.g. action+identifier key with attempt count/window.

### 2) Routes
Replace placeholder auth with real routes:
- `GET /auth` => AuthController::show (guest: login/register UI; logged-in: minimal account screen)
- `POST /auth/register` => AuthController::register
- `POST /auth/login` => AuthController::login
- `POST /auth/logout` => AuthController::logout
- `GET /auth/forgot` => AuthController::forgot
- `POST /auth/forgot` => AuthController::resetPassword

Keep `/malek` and `/admin` behavior untouched.

### 3) Auth behavior
- Normalize Iranian mobile input to canonical `09xxxxxxxxx` (accept `09...`, `+98...`, `0098...`, spaces/dashes).
- Validate normalized mobile with `^09\d{9}$`.
- Password: min 4 chars, max reasonable (e.g. 72). NO complexity rules (no required uppercase/symbol/etc.).
- Recovery PIN: 4-6 digits only. Store hashed with `password_hash()`; verify with `password_verify()`. Never store plain PIN.
- Registration fields: name (optional), mobile, password, password_confirmation, recovery_pin.
- Login fields: mobile, password.
- Forgot/reset fields: mobile, recovery_pin, new_password, new_password_confirmation.
- On register/login success: `session_regenerate_id(true)`, set `$_SESSION['user_id']` (int), redirect to safe `return_to` or `/`.
- Logout: POST+CSRF, clear only customer session keys (`user_id` etc.), regenerate session id. Do not touch owner session keys.
- Generic Persian errors for bad credentials/reset failures (do not leak account existence).
- Rate limit failed login and failed reset attempts (simple per mobile and/or IP window). Friendly Persian lockout message.

### 4) UI (owner-confirmed)
- Glassy/feminine look matching site, lightweight (no heavy libs/animation). Small tasteful motion is ok.
- Mobile-first.
- Numeric keypad for mobile and PIN fields: use `type="tel"` or `type="text"` with `inputmode="numeric"` and `autocomplete`/`pattern` as appropriate.
- Mobile field: `autocomplete="tel"`, `inputmode="numeric"`, `dir="ltr"` is fine.
- PIN field: numeric keypad, masked (`type="password"` + `inputmode="numeric"` + `pattern="[0-9]*"`), min 4 max 6.
- Password fields: `type="password"`, min 4.
- Auth page should support switching between login/register (tabs or toggle) and a clear link to forgot password.
- Minimal logged-in account screen on `/auth`: greeting/name/mobile + logout button + small note that profile/orders come later.
- Header account menu (logged-in): include logout POST form/button.
- Login-required modal stays pointed at `/auth`.

### 5) Code structure
- Add `src/controllers/AuthController.php`.
- Add `src/models/User.php` (and small throttle model/helper if needed).
- Add views under `src/views/pages/` (e.g. `auth.php`, `auth-forgot.php` or one structured view) and CSS under `public/assets/css/` if needed.
- Register new files in `src/bootstrap.php`.
- Update routes in `public/index.php`.
- Remove/stop using placeholder auth method for `/auth` (can keep other placeholders).

## Safety
- CSRF on every POST.
- Escape all output.
- No secrets.
- Do not break `/malek` owner panel, site lock, wishlist, cart placeholder POST, bottom tabs, categories.
- Keep manual-require/bootstrap style.

## Checks
- `php -l` for changed PHP files (or node php-parser if php unavailable).
- `node --check public/assets/js/app.js` (if JS changed).
- `git diff --check`.
- Report commit SHA + files + checks + migration path.

## Deliverable
Commit on assigned arena branch, push, report SHA. Do not merge.
