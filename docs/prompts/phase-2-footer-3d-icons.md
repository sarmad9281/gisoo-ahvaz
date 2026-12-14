# Polish: replace footer quick-link emojis with 3D icons

Base: current `main`. Frontend-only.

## Owner feedback
- Quick-access footer links currently use plain emojis. Owner asked for proper 3D icons (not plain emoji).

## Required changes
- Replace plain emoji characters in "دسترسی سریع" footer links with small 3D SVG icons (same visual language as existing `public/assets/icons/3d/` icons).
- Use existing icons where they fit:
  - تماس با ما -> `support.svg`
  - راهنمای ارسال -> `truck.svg`
- For missing items, create matching 3D SVG icons in `public/assets/icons/3d/` in the same style (soft pink/gold gradients, subtle shadow, sparkle accent, 64x64 viewBox):
  - درباره ما -> new icon (e.g. `about.svg`, beauty/heart/sparkle badge feel)
  - سوالات متداول -> new icon (e.g. `faq.svg`, question bubble feel)
  - بازگشت کالا -> new icon (e.g. `return.svg`, return/package arrow feel)
- Render icons as small `<img>` (decorative, `alt="" aria-hidden="true"`) or inline-safe image next to label; keep links/text/URLs unchanged.
- Keep footer compact layout from previous change.
- No emoji characters for these icons.

## Constraints
- Keep assets lightweight (small SVGs).
- No JS.
- No regressions to footer layout/links.

## Checks
- `git diff --check`
- Manual: footer quick links show 3D icons (not emoji).

## Deliverable
Commit on assigned arena branch, push, report SHA.
