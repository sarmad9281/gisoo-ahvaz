# Bugfix: mild 3D coverflow for homepage rails

Base: current `main`. Frontend-only polish.

## Target rails (homepage only)
1. `#categoryRail` / `.category-rail`
2. `.deal-rail`
3. `.newest-rail`

## Desired feel (owner-approved)
A lightweight **3D Coverflow** look while scrolling horizontally:
- center card feels closest/front (largest, facing forward, fully clear)
- side cards angle inward toward center, sit slightly back (smaller), and are slightly less prominent
- smooth/nice during scroll; clearly 3D (more noticeable than current), but not extreme

## Constraints
- Must stay fast on mobile (performance first). No libraries.
- Animate only compositor-friendly properties (`transform`, `opacity`). Do not animate heavy box-shadow/blur/filter per frame.
- Reuse/extend the existing rAF-throttled scroll/resize depth logic in `public/assets/js/app.js`.
- Keep horizontal scroll, snap, spacing, and card content/layout intact.
- Keep add-to-cart, wishlist heart, links, deal countdown, and tap targets fully usable/readable.
- Respect `prefers-reduced-motion: reduce` (disable depth motion).
- Do not affect other pages.

## Implementation notes
- Category cards already have `data-depth-card`; deal/newest use `.home-product-card`.
- Tune values so effect is visible (coverflow-like) but product cards remain readable/clickable.
- Static base shadow is fine; avoid per-frame shadow recalculation.

## Checks
- `node --check public/assets/js/app.js`
- `git diff --check`
- Manual: scroll all 3 rails on mobile width; center card pops, side cards angle back; no jank; taps still work.

## Deliverable
Commit on assigned arena branch, push, report SHA.
