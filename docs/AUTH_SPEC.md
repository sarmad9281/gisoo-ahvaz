# AUTH SPEC — Phase 2A (Customer mobile + password)

Status: approved by owner for implementation (2026-12-14).

## Goal
Replace `/auth` placeholder with real customer authentication (mobile + password) so customers can register/login/logout and use login-gated features (wishlist now, cart/checkout/account later).

## Decisions (owner-confirmed)
- Auth method now: **mobile number + password** (NOT SMS OTP now).
- No SMS purchase/OTP in this phase.
- Password recovery: **self-service inside the site** (no email, no Telegram/bot, no SMS).
- Recovery method: user sets a **recovery PIN (4-6 digits)** during registration; forgot-password flow uses `mobile + recovery PIN + new password`.
- UX constraints:
  - Mobile/phone input must open numeric keypad on phones (`type="tel"`, `inputmode="numeric"`, appropriate autocomplete/pattern).
  - Recovery PIN input must also use numeric keypad.
  - Password/PIN rules must be simple: **minimum 4 characters**. No uppercase/lowercase/special-char complexity rules.
  - Keep UI glassy/feminine and lightweight (performance-first, no heavy animation).

## Scope

### 1) Routes / pages
- `GET /auth`:
  - guest: show login/register UI (with link to forgot password)
  - logged-in customer: show minimal account screen (name/mobile + logout button; "coming soon" note for profile/orders is ok)
- `POST /auth/register` (CSRF)
- `POST /auth/login` (CSRF)
- `POST /auth/logout` (CSRF, logged-in only)
- `GET /auth/forgot` (guest form)
- `POST /auth/forgot` (CSRF)

All customer-auth routes stay under `/auth*` (not `/malek`, not `/admin`).

### 2) Registration
Fields:
- `name` (optional, trimmed, max reasonable length)
- `mobile` (required, Iranian mobile format; normalize common inputs)
- `password` (required, min 4 chars)
- `password_confirmation` (required, must match)
- `recovery_pin` (required, 4-6 digits)

Behavior:
- Normalize mobile to canonical `09xxxxxxxxx` (accept `09...`, `+98...`, `0098...`, whitespace/dashes).
- Validate mobile format (`^09\d{9}$` after normalization).
- If mobile already exists: show friendly Persian error (do not crash).
- Store `password_hash` with `password_hash()`.
- Store `recovery_pin_hash` with `password_hash()` (never plain text).
- Create active customer user (`role=customer`, `is_active=1`).
- Regenerate session id on success, set `$_SESSION['user_id']`.
- Redirect to safe `return_to` (if provided) or home.

### 3) Login
Fields:
- `mobile`
- `password`

Behavior:
- Normalize/validate mobile input.
- Verify user exists, is active customer, has password hash, and `password_verify()` passes.
- Generic Persian error on invalid credentials (do not reveal which part failed).
- Regenerate session id on success, set `$_SESSION['user_id']`.
- Redirect to safe `return_to` or home.

### 4) Forgot password (PIN reset)
Fields:
- `mobile`
- `recovery_pin`
- `new_password`
- `new_password_confirmation`

Behavior:
- Normalize/validate mobile and PIN format (4-6 digits).
- If user exists and recovery pin hash verifies: update password hash.
- If PIN is not set / invalid / user missing: show same generic failure message (do not leak account existence details beyond what is necessary; keep it simple/safe).
- On success: clear throttle counter for that target, flash success, redirect to `/auth` (login).
- Do not auto-login after reset (ok either way; prefer explicit login for clarity).

### 5) Logout
- POST only + CSRF.
- Unset customer auth session keys (`user_id` and any customer-only keys), regenerate session id.
- Do not touch owner session keys.

### 6) Rate limiting / abuse protection (minimal but real)
- Throttle repeated failed login attempts and repeated failed reset attempts.
- Minimum acceptable: per mobile (and optionally per IP) window/counter; temporary lockout with friendly Persian message.
- Implement simply (DB table or equivalent) with idempotent migration.
- Do not log passwords/PINs.

### 7) UI/UX
- `/auth` should feel like the site (glassy/feminine), not a plain placeholder.
- Mobile-first, clear labels/errors, fast.
- Use numeric keypad for mobile and recovery PIN inputs.
- Use password inputs for password/PIN? (PIN can be `inputmode="numeric"` with `type="password"` or `type="tel"` masked only if using password style; prefer masked `type="password"` + numeric inputmode/pattern so keypad is numeric but value is hidden.)
- Keep "login required" modal linking to `/auth` working.
- Header account menu should include logout action (POST form) when logged in.

### 8) Data / schema
- `users` table already exists with `mobile`, `password_hash`.
- Add `recovery_pin_hash` (nullable VARCHAR(255)) for existing DBs via idempotent migration and include in `database/schema.sql` for fresh installs.
- Add any small rate-limit table needed via idempotent migration.

## Security requirements
- CSRF on every POST.
- `password_hash()` / `password_verify()` for passwords and recovery PIN.
- `session_regenerate_id(true)` on login/register.
- Escape output, validate/normalize input.
- No secrets in repo.
- Do not expose whether mobile exists during login/reset beyond generic messages.

## Non-goals (this phase)
- SMS OTP / Kavenegar.
- Full profile edit, addresses CRUD, order history.
- Cart/checkout.
- Admin/customer management.

## Acceptance criteria
- Guest can register with mobile+password+PIN and becomes logged in.
- Logged-in user sees account state and can logout.
- User can login with mobile+password.
- User can reset password with mobile+recovery PIN.
- Numeric keypad opens for mobile/PIN fields on mobile.
- Password/PIN min 4 chars; no complex composition rules.
- Invalid attempts are rate-limited.
- Wishlist/login-required flows continue to work.
- No regression to `/malek` owner panel, site lock, tab bar, categories page.
