# Phase 10 — Fix `/admin/reviews` mobile layout, stray purple tiles, and broken href

## 1. Goal
On live mobile Chrome, `/admin/reviews` shows **two stray purple rounded tiles**. Tapping them navigates to:

`/admin/%3C!doctype%20html%3E%3Chtml%20lang=`

(`<!doctype html><html lang=` URL-encoded) and then the “سرویس موقتاً در دسترس نیست” card, with the reviews heading still bleeding through. Tabs/empty-state copy also look messy.

Fix **only** this admin reviews UX + the mobile sidebar leak that creates clickable ghost tiles. Do **not** restyle the whole admin, do **not** touch storefront, `/malek`, DB, or checkout.

## 2. Guardrails
- Zero database / schema / seed / contract edits.
- Zero storefront CSS/JS/views except if a Playwright assertion must stay green.
- Do **not** change `/malek`, login, CSRF, session, or `public/index.php` routing table (except you may add **no** new public routes).
- Keep Playwright contracts: first `form[action="/admin/logout"]` clickable at 390px, `body` font-size `>= 14.5px`, single `<h1>` on products/categories pages, coupon `section.admin-card`, `confirm()` on deletes, no `innerHTML`.
- Keep review moderation POST URLs, hidden `status` fields, `admin_note` name, `confirm('این دیدگاه برای همیشه حذف شود؟')`.

## 3. Root cause to fix (must verify in the PR)

### 3A. Ghost purple tiles = off-canvas sidebar still hit-testable
`public/assets/css/admin-panel.css` currently:

```css
@media (max-width: 959px) {
  html.has-panel-js .panel-sidebar { display: none; }
  html.has-panel-js .panel-sidebar.is-open { display: flex; position: fixed; ... }
}
```

When JS has not applied `.has-panel-js`, or when `display:none` fails to remove SVG/link hit targets, **sidebar-link** (`background` hover / `#5B308F`-like) and **icons** paint as floating purple rounded squares. A broken/unclosed `<a class="sidebar-link">` can swallow the rest of the document so `href` becomes `<!doctype html><html lang=`.

**Required CSS** (mobile `<960px`), whether or not `.has-panel-js` is present:

- `.panel-sidebar` always `position: fixed; inset-block: 0; inset-inline-start: 0; width: min(280px, 86vw); z-index: 400;`
- When **not** `.is-open`: `visibility: hidden; pointer-events: none; transform: translateX(110%);` (RTL: use `translateX(110%)` from inline-start — prefer `translateX(calc(110% * var(--panel-dir, 1)))` **or** `inset-inline-start: auto; inset-inline-end: 100%;` so it is fully off-canvas). Simplest robust approach: `visibility: hidden; pointer-events: none; transform: translate3d(100%,0,0);` on LTR is wrong for RTL — use **`transform: translateX(110%)` with `html[dir=rtl] .panel-sidebar` as `translateX(-110%)`** OR hide with `visibility` + `pointer-events: none` + `display: none !important` when not `.is-open`.
- When `.is-open`: `display: flex; visibility: visible; pointer-events: auto; transform: none;`
- `overflow: hidden` on `.panel-sidebar` so SVGs cannot paint outside.
- Sidebar `<svg>` must keep `width: 20px; height: 20px; flex: none; overflow: visible` **inside** the clipped sidebar only.
- Overlay stays `hidden` until open.

**Required markup** in `src/views/layouts/admin.php`:

- Every `<svg>` in the sidebar: add `width="24" height="24"` attributes (not only CSS) so they cannot expand to the viewport.
- Every `<a class="sidebar-link">` must have a **quoted** `href="<?= e(url($path)) ?>"` and must be **explicitly closed** `</a>` with no PHP that can skip the closer.
- Do not wrap the rest of the layout in a sidebar `<a>`.

### 3B. Broken URL must never happen
- Grep admin views/layout: every `href=` / `action=` must use quoted `<?= e(url(...)) ?>`.
- No `<a href>` without value. No unquoted href.
- Router 404 for unknown `/admin/...` should **not** render the admin shell + unavailable hybrid. If an unknown admin path is requested, keep current storefront 404 **or** render `unavailable` **without** shell (`useShell=false`) — never nest a second `<!doctype html>` inside the first page.

### 3C. `/admin/reviews` page organization (`src/views/admin/reviews-list.php`)
Keep filters, counts, approve/reject/delete behavior.

Rebuild the page so on **390px** it is a simple vertical stack:

1. **One `<h1>`**: `مدیریت دیدگاه‌ها` only. Remove the extra `گیسو بیوتی · مدیریت فروشگاه` brand link (the shell already has Gisoo).
2. Tabs: `در انتظار تأیید` / `تأییدشده` / `ردشده` / `همه` with counts; wrap neatly (`flex-wrap`), full-width-friendly, no orphan “همه” looking like a stray chip if possible (grid `repeat(2, minmax(0,1fr))` on `<600px` is OK).
3. Empty state: one card, calm sentence: `هنوز دیدگاهی برای بررسی نیست.` (no extra chrome).
4. Each review = one `.admin-card`:
   - product name, user, mobile (`dir="ltr"`), date
   - stars `#D99B26`
   - status badge + buyer/non-buyer badge
   - comment
   - **Actions stacked**, not a broken flex row:
     - Approve button
     - Reject: label + `.admin-input` **not** `width:100%` inside `.admin-nav` — use a block form: `display:flex; flex-direction:column; align-items:stretch; gap:8px; width:100%` so the note field is a normal full-width input **above** `رد دیدگاه`, then `حذف` on its own row.
5. Copy `.review-badge`, `.review-badge--buyer`, `.review-badge--nonbuyer` into `admin-panel.css` (they currently live only in `style.css`; keep those storefront rules too).

### 3D. Unavailable card (`src/views/admin/unavailable.php`)
When shown **without** shell, it must be the only content (already `useShell=false`). Title must not wrap into a one-word-per-line column: `h1 { overflow-wrap: normal; word-break: normal; }` on `.panel-auth__card h1`. Do not place `panel-auth__card` inside the reviews shell.

## 4. Tests
- `php -l` on touched PHP.
- Add a small assertion in `tests/browser/admin-cart-session.cjs` **or** `tests/integration/phase6-reviews.php`:
  - HTML of `/admin/reviews` (when logged in in the existing admin browser test, if a session already visits admin) must **not** contain `href="<!doctype` or `href=<!doctype`.
  - At `390px`, `.panel-sidebar` without `.is-open` is not clickable (`pointer-events: none` or `display: none`). Prefer extending the existing Playwright admin visit at 390px: `document.querySelectorAll('.panel-sidebar a')` bounding boxes should not be in the viewport when the menu is closed.
- Do not weaken existing Playwright selectors.
- Phase 4A verification must stay green.

## 5. Out of scope
Storefront palette, FAB, bottom tabs, product/order/coupon forms (unless a shared layout CSS change is required for 3A — then keep visual look of those pages).
