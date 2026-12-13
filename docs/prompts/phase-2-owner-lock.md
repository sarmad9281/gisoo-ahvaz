# Prompt for coding agent: Owner panel + site lock (Gisoo Beauty)

You are the coding agent for **Gisoo Beauty** (`sarmad9281/gisoo-ahvaz`).
The PM has already defined the task. **Do not ask the user questions. Do not do discovery. Implement it.**

## Read first
- `docs/PROJECT_SPEC.md`
- `docs/OWNER_LOCK_SPEC.md`

## Goal
Add a permanent **owner panel** at `/malek` with a site-lock/maintenance switch so the owner can temporarily block public access while the site is being worked on.

This is a permanent product feature. It is **not** the future store/client admin panel (`/admin` is reserved for later).

## Confirmed requirements (treat as acceptance criteria)
- Owner login uses **username + password** configured in `config.local.php` (not committed, not in DB).
- Routes:
  - `GET /malek/login`, `POST /malek/login`
  - `POST /malek/logout`
  - `GET /malek`
  - `POST /malek/site-lock`
- When site lock is ON: **everyone** (visitors and future client/admin users) sees a branded maintenance/updating page; only the **logged-in owner** can browse the real site and access `/malek`.
- `/malek/*` must remain accessible while locked.
- Owner can edit the maintenance message from the panel.
- Use existing `settings` table (`site_lock_enabled`, `site_lock_message`).
- Keep `/admin` reserved for the future store admin panel (do not build it now).

## Implementation constraints
- Stack: PHP 8 + MySQL PDO + plain HTML/CSS/JS (no Node build/runtime, no framework, no Composer deps).
- Keep it working on shared DirectAdmin/cPanel hosting and compatible with the current cron-pull deploy flow.
- Security: CSRF on login/logout/toggle; session-based owner auth; `hash_equals()` for plain password compare; support `owner.password_hash` with `password_verify()` if provided.
- Owner session must be separate from future customer sessions.
- If owner config is missing, do not allow login; show a safe message.
- Do not commit secrets. Only update `config/config.example.php` with placeholder keys; never create/commit real `config.local.php`.
- Reuse existing design system (Vazirmatn, RTL, Gisoo colors/components). Maintenance page should look polished/branded, not default.

## Suggested approach (you may adjust)
- Add `Setting::set()` (upsert JSON value) and invalidate Setting cache.
- Add owner auth helper/controller and minimal views for login + dashboard.
- Add a central maintenance guard before dispatch (front controller or router hook) that allows `/malek/*` and logged-in owner bypass.
- Add a maintenance view (HTTP 503 is fine) and minimal CSS/JS only if needed.

## Required config shape (document for deploy)
```php
'owner' => [
    'username' => 'malek',
    'password' => 'change-me-strong-password',
    // optional: 'password_hash' => password_hash('...', PASSWORD_DEFAULT),
],
```

## Deliverables
1. Implement the feature end-to-end.
2. Run `php -l` on all changed PHP files (or a syntax check if php is unavailable) and fix issues.
3. Update docs if needed (brief note in README or a small deploy note is enough) describing the required `config.local.php` keys.
4. Commit with a clear message and **push your branch to GitHub**.
5. Reply with: branch name, commit SHA, changed files list, how to set config and test (enable lock, confirm visitor blocked, confirm owner bypass, disable lock), and any risks/follow-ups.

## Do NOT
- Do not ask questions.
- Do not merge.
- Do not touch unrelated features.
- Do not weaken CSRF/auth.
- Do not store secrets in git.
