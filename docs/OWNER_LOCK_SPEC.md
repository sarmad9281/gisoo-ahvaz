# Owner Panel & Site Lock (Phase: pre-next)

This phase adds a permanent **owner panel** (`/malek`) with a site-lock (maintenance) switch.
It is a permanent product feature (not temporary scaffolding).

## Goals
- Let the owner lock the public site while work is in progress.
- Keep the owner able to log in and preview/manage the real site.
- Keep `/admin` reserved for the future store/client admin panel.

## Routes / Areas
- `/malek/login` (GET, POST) — owner login
- `/malek/logout` (POST) — owner logout
- `/malek` (GET) — owner dashboard (site lock control)
- `/malek/site-lock` (POST) — toggle/update lock settings

`/admin/*` remains reserved for the future store admin panel (do not implement client admin now).

## Authentication (owner)
- Credentials come from config (NOT committed, NOT in DB):
  - `owner.username` (string)
  - `owner.password` (string, plain) compared with `hash_equals()`
  - optional: `owner.password_hash` (password_hash) compared with `password_verify()` (if present, prefer it)
- Session key must be separate from customer auth, e.g. `$_SESSION['owner_authenticated'] === true` and `$_SESSION['owner_username']`.
- Login form uses CSRF. Logout is POST with CSRF.
- If owner config is missing, `/malek/login` shows a safe error ("owner access is not configured") and does not allow login.

## Site lock behavior
Settings keys (stored in existing `settings` table):
- `site_lock_enabled` (bool, default false)
- `site_lock_message` (string, default friendly Persian message)

When `site_lock_enabled` is true:
- All public storefront routes show a branded maintenance page (HTTP 503 + Retry-After header is fine) with the configured message.
- Routes that remain accessible: `/malek`, `/malek/login`, `/malek/logout`, `/malek/site-lock` (and any required POST targets for them).
- Static assets must still load (existing public-file rewrite already handles this).
- An authenticated owner can bypass the lock and browse the real site normally.
- Non-owner visitors (including future client/admin users) see the maintenance page.

When `site_lock_enabled` is false:
- Site behaves normally.

## Owner dashboard UI (`/malek`)
Minimal but clean/branded:
- Current lock status (on/off)
- Toggle control + message textarea
- Save button
- Link to view site
- Logout button

## Maintenance page UI
- Branded Gisoo Beauty page (RTL, feminine, polished, mobile-first)
- Shows configured message
- No sensitive/internal details
- Uses existing design language (fonts/colors/buttons) where practical

## Implementation notes
- Add `Setting::set(string $key, mixed $value): void` (upsert) and clear/invalidate `Setting` cache after write.
- Add owner controller/views (separate from storefront pages).
- Add a central maintenance guard (front controller or router hook) that:
  - starts session safely
  - allows `/malek/*` routes
  - allows authenticated owner bypass
  - renders maintenance view when locked
- Do not break the existing cron deploy flow.
- Keep secrets out of git; document required `config.local.php` keys.

## Manual test checklist
- Without owner config: `/malek/login` shows safe "not configured" message.
- With owner config: wrong password rejected; correct password logs in.
- Owner can enable lock + set message.
- Logged-out visitor sees maintenance page on `/` and product/category pages.
- Logged-in owner can browse normal site while lock is on.
- Owner can disable lock; public site returns.
- CSRF required for login/toggle/logout.
