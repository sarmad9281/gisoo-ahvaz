# Prompt: Phase 2A Auth — fixes from PM review

You are the coding agent for `sarmad9281/gisoo-ahvaz` (PHP 8 + MySQL/PDO, no framework, RTL Persian storefront).

Your Phase 2A commit `d5ad8c678a7b9b8ddc339ff9c88370b3a5fd193b` (branch `arena/62b83ddd-gisoo-ahvaz`, based on `main` at `67126cc`) passed the main functional review. PM ran it on a real PHP 8.2 runtime against a real MySQL 5.7 database and in a real Chromium browser (desktop-emulated mobile viewport). Register, login, logout, PIN reset, CSRF, session rotation, rate limiting, wishlist, owner panel and site lock all behave as specified — see "Review results" at the bottom.

Two defects must be fixed before this can be merged. Keep the change minimal; do not redesign the phase.

## Fix 1 (required) — mobile `pattern` is an invalid regex in modern browsers

`src/views/pages/auth.php` (login + register mobile fields) and `src/views/pages/auth-forgot.php` (mobile field) use:

```html
pattern="[0-9۰-۹٠-٩+()\s-]{10,20}"
```

Chromium 143 compiles `pattern` with the `v` flag, where these are syntax errors inside a character class: a literal `(`, `)` and a `-` placed at the end of the class. The browser logs

```
Pattern attribute value [0-9۰-۹٠-٩+()\s-]{10,20} is not a valid regular expression:
Uncaught SyntaxError: Invalid regular expression: .../v: Invalid character in character class
```

and then **ignores the pattern entirely** — I verified that `abcdefghijk` is accepted as a valid mobile number in the browser. The server-side normalization still rejects it, but the stated requirement is "numeric keypad + appropriate pattern" and a console error on every page load of `/auth` is not acceptable.

Fix: keep the same accepted character set, but write a `v`-mode-safe pattern. Verified in Chromium 143:

- `[0-9۰-۹٠-٩+\(\)\s\-]{10,20}` — accepted characters still pass, `abcdefghijk` is rejected ✅
- `[0-9۰-۹٠-٩+\s\-]{10,20}` — also works if parentheses are dropped (the server strips them anyway) ✅
- `[0-9۰-۹٠-٩+()\s-]{10,20}` — current value, broken ❌

PIN fields already use `pattern="[0-9۰-۹٠-٩]*"`, which has no `v`-mode problem and stays as is.

Please confirm the final pattern in Chromium (devtools console: no `Pattern attribute value ... is not a valid regular expression` warning, and typing letters must block form submission). If you can't run a browser, use `new RegExp(pattern, 'v')` in Node 22 to check validity, and say so in your report.

## Fix 2 (required) — a password reset does not end existing sessions

I logged in with the old password in browser A, then reset the password from browser B (correct PIN). Browser A stayed logged in and kept full access to `/auth` and `/wishlist`; only the new password is required for future logins. The spec does not spell out session invalidation, but with a 4–6 digit recovery PIN as the only secondary secret, "someone who knows/guessed the PIN and reset the password" would otherwise leave the real owner's stolen session alive, and vice versa: after the owner resets a compromised account, the attacker's session must die.

Fix: on successful reset (`AuthController::resetPassword()`), end the customer sessions for that user. Simplest option that does not change the schema shape much:

- Add a `users.session_version` (INT UNSIGNED NOT NULL DEFAULT 1) column in the same idempotent migration, or a `session_invalidated_at` DATETIME NULL column.
- On reset success: increment the version (or set the timestamp).
- When validating a logged-in customer, compare `$_SESSION['user_id']` against `User::findActiveCustomerById()` and log the user out if the version stored in the session is stale.

If you have a simpler, equally correct approach (e.g. deleting/storing the session id, shared-server safe), use it — but do not rely on `session_destroy()` or a per-session-name list that only works on one server.

Keep the owner session untouched: the owner panel and site lock must keep working exactly as today for the owner, before and after a customer reset.

Update the migration file, `database/schema.sql`, and — if relevant — regenerate nothing else. If you add a column that the migration must create, it must be idempotent with the same INFORMATION_SCHEMA + prepared-statement pattern you already use.

## Do not change
- The generic error messages (verified identical for unknown vs. wrong credentials).
- The rate-limit numbers (4 failures then a 15-minute lock, per mobile and per IP) — verified working, including 40 concurrent attempts.
- `safeReturnTo()` behavior — verified: `//evil.example`, `https://evil.example/`, `javascript:`, `/auth/forgot` all fall back to `/`.
- Owner lock (`/malek`), wishlist, cart placeholder, header account menu, bottom tabs.
- Do not introduce SMS/email/OTP.

## Review results (context — no action needed unless noted)
- `php -l` on PHP 8.2.20: all 13 changed PHP files clean.
- Migration idempotent on both old and fresh schemas; ran twice, sample rows preserved.
- Register (Persian/Arabic digits accepted and normalized), login (`+98`, `0098`, spaces/parens accepted), logout, forgot/reset correct flow, duplicate signup, inactive user, PIN `123`/`1234567`/`12ab` rejected, PIN rate limit, login rate limit, CSRF on register/login/logout/reset, session rotation on login/register/logout — all pass.
- Owner login, site lock over `/auth`, `/admin`, `/categories` with `noindex, nofollow`, owner session survives customer login/logout — all pass.
- Login-required modal from a guest wishlist attempt opens and the CTA goes to `/auth?return_to=...` — passes.
- I did **not** test on the production host, PHP version there, or from an actual phone network. Note the PHP version your host reports in your summary if you learn it.

## Checks to report
- `git diff --check`
- `php -l` (or `php-parser` if PHP is unavailable, and say so)
- Browser check of Fix 1 (or Node regex-flag check)
- A short note on how you verified Fix 2 across two browser contexts, or what you could not verify
