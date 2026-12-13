# Prompt for coding agent: Glassy tab bar + wishlist (Gisoo Beauty)

You are the coding agent for **Gisoo Beauty** (`sarmad9281/gisoo-ahvaz`).
The PM has already defined the task. **Do not ask the user questions. Do not do discovery. Implement it.**

## Read first
- `docs/PROJECT_SPEC.md`
- `docs/TABBAR_WISHLIST_SPEC.md`

## Goal
Add a distinctive **glassy/3D bottom mobile tab bar** and a **wishlist (favorites)** feature, matching the confirmed Gisoo visual direction: glossy/glassy, premium, feminine, but lightweight.

## Confirmed requirements (acceptance criteria)
- Bottom mobile tab bar (fixed) with 4 items: **خانه** (`/`), **دسته‌بندی‌ها** (opens existing category drawer), **سبد خرید** (`/cart`, count badge), **حساب من** (`/auth`).
- Tab bar style: glassy/frosted, 3D/glossy active indicator, smooth but light animation (`transform/opacity` only), safe-area bottom padding, no content overlap.
- Header: replace logged-in cart icon with **wishlist/favorites** icon/link; cart remains in bottom tab bar.
- Wishlist:
  - DB table + idempotent migration in `database/migrations/` (new file, do not break existing migrations).
  - `GET /wishlist` page (login-gated; guest gets friendly login-required behavior consistent with site).
  - `POST /wishlist/toggle` (CSRF required; login required).
  - Heart/wishlist button on product cards and product page.
  - Guest click shows existing login-required modal pattern.
  - Logged-in toggle works (progressive enhancement; normal POST must work).
- No Node build, no heavy libraries, no WebGL. Keep performance good.

## Implementation constraints
- Stack: PHP 8 + MySQL PDO + plain HTML/CSS/JS.
- Reuse existing helpers/patterns (`csrf_field()`, `csrf_verify()`, `flash_set()`, `setting()`, login modal pattern, router/controller/view structure).
- All POST actions CSRF-protected.
- Keep `/malek` owner panel and `/admin` reservation intact.
- Keep secrets out of git.
- Update README/DEPLOY only if needed (brief migration note).

## Deliverables
1. Implement end-to-end.
2. Run `php -l` (or php-parser syntax check if php unavailable) on changed PHP files and fix issues.
3. Commit with clear message and **push your branch to GitHub**.
4. Reply with: branch name, commit SHA, changed files, how to test (tab bar, header wishlist icon, guest wishlist click, logged-in toggle/page, migration), and risks/follow-ups.

## Do NOT
- Do not ask questions.
- Do not merge.
- Do not break existing routes/auth/owner lock.
- Do not add heavy dependencies.
