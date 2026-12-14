# Prompt: Announcement bar v2 — gold marquee ticker

You are the coding agent for `sarmad9281/gisoo-ahvaz` (PHP 8 + MySQL/PDO, no framework, RTL Persian storefront).

The owner rejected the v1 behaviour (pink bar invisible against the pink site, one sentence at a time with fade). This task **replaces** it.

## Read first
- `docs/ANNOUNCEMENT_BAR_SPEC.md` — **source of truth (v2, rewritten).** Follow it literally: gold background, all three sentences visible in one line at once, continuous marquee moving to the right (entering from the left), ~90px/s, seamless loop, reduced-motion fallback shows only sentence 1.
- current files to change:
  - `src/views/partials/announcement-bar.php` (structure: track + two identical halves, 3 repetitions of the 3 sentences per half, first 3 items not aria-hidden, the rest `aria-hidden="true"`)
  - `public/assets/css/style.css` — the `.announcement-bar*` block (around line 177) and the `.topbar`-free area. Replace the absolute-positioned `.announcement-bar__item { position:absolute; opacity:0 }` + `.is-active` scheme completely.
  - `public/assets/js/app.js` — **delete** the `announcementBar` `setInterval`/`is-active` rotation block (lines ~72–84). Motion must be pure CSS. Optional: set `--announcement-duration` from measured half-width / 90 (px per second), guarded so it works without JS too (CSS default 20s).

## Exact texts (do not change wording)
1. `ارسال سریع در اهواز — همان روز یا حداکثر ۲۴ ساعت`
2. `ضمانت اصالت کالا — اورجینال و باکیفیت`
3. `ارسال به سراسر ایران با پست`

Separator between sentences: CSS `::after` with `content: '✦'` (or similar), colour `#8A5A2B`, not in the DOM text.

## Key implementation points
- `.announcement-bar`: height 34px, width 100%, `overflow: hidden`, `background: var(--grad-gold)`, `color: var(--text)` (#2B1E24), `direction: rtl`.
- `.announcement-bar__track`: `display:flex; width:max-content; height:100%; align-items:center; animation: announcement-marquee var(--announcement-duration, 20s) linear infinite; will-change: transform;`
- `@keyframes announcement-marquee { from { transform: translateX(-50%); } to { transform: translateX(0); } }` — content moves **to the right**, entering from the left; halves are identical so the loop is seamless.
- Font size 12.5–13px, weight 700, `white-space: nowrap`.
- Reduced motion: `@media (prefers-reduced-motion: reduce)` → `animation: none`, only sentence 1 centred, hide other items and the `::after` separator, `text-overflow: ellipsis` if needed.
- The bar is **not** inside the sticky header (keep it before `<header>` in `header.php`, as today).
- No horizontal page scroll at 320/390px.

## Constraints
- No new dependencies, no Node build, no migration, no schema/settings changes, no new PHP variables from controllers.
- No PHP notices/warnings; escape with `e()`.
- Do not break sticky header, mobile menu, search, account menu, cart badge, bottom tabs, `/malek`, `/auth`, `/cart`.

## Checks to report
- `git diff --check`, `php -l` (or parser) on changed PHP, `node --check public/assets/js/app.js`.
- Which of the 10 acceptance items in `docs/ANNOUNCEMENT_BAR_SPEC.md` §5 you exercised and how; list what you could not test.
- Confirm the old `is-active` rotation JS is gone and motion is pure CSS.
- The exact commit SHA and `git push` result.
