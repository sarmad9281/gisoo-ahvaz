# Polish: compact mobile footer

Base: current `main`. Frontend-only.

## Owner feedback
- Footer content is stacked vertically on mobile and takes too much space.
- "دسترسی سریع" items should each have a suitable small 3D emoji/icon.

## Required changes
- Make footer more compact on mobile (less vertical space/padding/gap).
- Mobile layout:
  - Row 1 (full width): brand + short about + Instagram link.
  - Row 2: "دسترسی سریع" and "ارتباط با گیسو" side-by-side in 2 columns (compact).
  - Trust row and bottom row remain, but tighter.
- "دسترسی سریع" links: show a small suitable 3D icon/emoji next to each item ( tasteful, consistent). Suggested mapping (can use existing 3D assets in `public/assets/icons/3d/` where they fit, or tasteful emoji):
  - درباره ما
  - تماس با ما
  - سوالات متداول
  - راهنمای ارسال (truck icon exists)
  - بازگشت کالا
- Keep all existing links/content/URLs intact.
- Keep desktop footer layout looking good (can keep current multi-column feel).
- Respect existing visual style (dark footer, pink accents) and performance.

## Constraints
- No JS needed.
- No new heavy assets/dependencies.
- Keep accessibility (links remain real links, icons decorative).

## Checks
- `git diff --check`
- Manual mobile sanity: footer is shorter, 2-column quick-access/contact area, icons visible, links work.

## Deliverable
Commit on assigned arena branch, push, report SHA.
