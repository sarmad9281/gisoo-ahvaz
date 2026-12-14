# Bugfix: homepage rails depth effect (no tilt)

Base: current `main`. Frontend-only.

## Target rails (homepage only)
1. `#categoryRail` / `.category-rail`
2. `.deal-rail`
3. `.newest-rail`

## Owner feedback (must fix)
- Current coverflow is not good.
- First/last cards on right/left edges cannot be fully seen properly.
- Center card does not sit straight; it looks crooked.

## Desired feel (owner-approved: option 1)
A clean premium **3D depth** effect, **without tilt/rotation**:
- The card closest to the rail center is the "hero": largest, front/clear, full opacity.
- Side cards step back smoothly: slightly smaller and slightly more faded.
- No rotateY / no crooked angle. Cards stay straight and readable.
- Feels 3D/premium, but clean and usable for product cards.

## Required fixes
- Remove rotateY tilt from the rail depth effect.
- Use compositor-friendly properties only (`transform`, `opacity`) in the rAF scroll handler. No per-frame box-shadow/blur/filter changes.
- Make the centered card visually straight/stable (no crooked state at center).
- Ensure first/last cards are fully visible/selectable: add proper inline scroll padding (or equivalent) so edge cards can come into the center/focus position instead of being stuck clipped/half-seen.
- Keep horizontal scroll + snap behavior smooth.
- Keep wishlist button, add-to-cart, links, countdown, and text fully usable.
- Respect `prefers-reduced-motion: reduce` (disable the motion effect).
- Apply consistently to all 3 rails.

## Checks
- `node --check public/assets/js/app.js`
- `git diff --check`
- Manual mobile sanity: first/last cards fully visible; center card straight; side cards smaller/faded; no jank.

## Deliverable
Commit on assigned arena branch, push, report SHA.
