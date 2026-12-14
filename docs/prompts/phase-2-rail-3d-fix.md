# Bugfix: 3D feel for homepage horizontal rails

Base: current `main`. Small frontend polish only.

## Target rails (homepage)
1. Categories rail (`#categoryRail` / `.category-rail`)
2. Weekend deals rail (`.deal-rail`)
3. Newest products rail (`.newest-rail`)

## Issue
When scrolling these rails left/right on mobile, the 3D feel is missing/too weak.
- Category rail already has JS depth vars (`--depth-rotate`, `--depth-scale`) but effect is too subtle.
- Deal/newest rails have no depth effect.

## Required fix
- Add the same lightweight 3D scroll-depth effect to deal and newest rails (and keep/tune category rail) so cards feel like they subtly tilt/rotate and pop toward center while scrolling.
- Use transform/opacity only (GPU-friendly). No heavy shadows/filters per frame.
- Apply to the visible card elements in those rails (`home-product-card` in deal/newest; category cards already have `data-depth-card`).
- Keep performance: reuse one rAF-throttled scroll/resize handler pattern (like existing category rail logic), passive listeners.
- Respect `prefers-reduced-motion: reduce`: disable the depth motion/animation.
- Keep snap scrolling, layout, click/tap targets, wishlist heart, add-to-cart, and card content unchanged.
- Do not affect other pages.

## Acceptance
- On mobile, scrolling each of the 3 rails shows a noticeable but tasteful 3D tilt/depth effect.
- No jank/lag on normal phones.
- Desktop still looks fine.
- Reduced-motion disables the effect.

## Checks
- `node --check public/assets/js/app.js`
- `git diff --check`
- Report commit SHA.
