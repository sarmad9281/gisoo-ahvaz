# Prompt: Announcement bar (تیکر بالای سایت)

You are the coding agent for `sarmad9281/gisoo-ahvaz` (PHP 8 + MySQL/PDO, no framework, RTL Persian storefront).

## Read first
- `docs/ANNOUNCEMENT_BAR_SPEC.md` — **source of truth for this task.** Follow it literally; it lists the exact three sentences, the visual/behaviour rules, and the 10-item acceptance checklist.
- `src/views/partials/header.php` — where the bar goes (before `<header class="site-header">` or as the first child of it — see spec §2).
- `public/assets/css/style.css` — brand tokens `--grad-primary`, `--radius-pill`, existing `.topbar` (unused leftover) styles you can rename/replace; global `prefers-reduced-motion` rule at the end.
- `src/views/layouts/main.php` — how stylesheets are loaded.
- `public/assets/js/app.js` — where to add the tiny rotation script (no libraries).

## Start
```bash
git fetch origin
git checkout <branch given by PM>
git merge origin/main        # should be clean
```

## Required implementation
1. New partial `src/views/partials/announcement-bar.php` (included from `header.php` right before the `<header>` tag or at its top) rendering all three sentences as `<span class="announcement-bar__item">`, the first with class `is-active` by default.
   Exact texts (do not change wording):
   - `ارسال سریع در اهواز — همان روز یا حداکثر ۲۴ ساعت`
   - `ضمانت اصالت کالا — اورجینال و باکیفیت`
   - `ارسال به سراسر ایران با پست`
2. CSS for `.announcement-bar` (gradient `var(--grad-primary)`, white text, ~30–34px tall, one line, RTL, `text-overflow: ellipsis`, fade transition ~300ms between `.is-active` items). Put it in `style.css` (or a new `announcement.css` loaded in `main.php`). Fix/remove the dead `.topbar` leftover styles only if you replace them cleanly — don't leave duplicates.
3. In `public/assets/js/app.js`: rotate `.is-active` every 4000ms; guard with `matchMedia('(prefers-reduced-motion: reduce)')` (if reduced → never start the interval); no JS → first sentence stays.
4. Do **not** make the bar part of the sticky header (keep it above; the header's sticky behaviour must stay exactly as today).

## Constraints
- No new dependencies, no Node build, no migration, no schema/settings changes.
- No PHP notices/warnings; escape text with `e()`.
- Do not break: sticky header, mobile menu, search, account menu, cart badge, bottom tabs, `/malek`, `/auth`, `/cart`.

## Checks to report
- `git diff --check`
- `php -l` on every changed PHP file.
- Which of the 10 acceptance items in `docs/ANNOUNCEMENT_BAR_SPEC.md` §5 you exercised and how; list anything you could not test.
- The exact commit SHA and `git push` result.
- Confirm: no migration, no new dependency, header behaviour unchanged.

## Out of scope
Editable-from-admin texts (Phase Admin), any other header change, phase 2C checkout.
