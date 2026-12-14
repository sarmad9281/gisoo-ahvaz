# Prompt: Announcement bar v2 — FIX the empty-bar bug (one CSS line)

Your commit `a76761d` on `arena/96667f4f-gisoo-ahvaz` was reviewed in a real browser. Everything
passes **except one blocking bug**: the bar is empty most of the time.

## Bug (measured)
In the RTL container, `.announcement-bar__track` (`width: max-content`) is pinned to the **right**
edge. Your keyframes `from { translateX(-50%) } to { translateX(0) }` move the whole track 2199px
to the **left**, off-screen:

```
track rect: left=-6208 right=-1809   → itemsInViewport = 0 for the whole cycle
```

## Fix — exactly this, in `public/assets/css/style.css`

```css
@keyframes announcement-marquee {
    from { transform: translateX(0); }
    to   { transform: translateX(50%); }
}
```

Everything else stays as you wrote it (gold bar, two identical halves × 3 repetitions, `direction: rtl`,
JS `--announcement-duration = halfWidth / 90`, reduced-motion block). Do not touch the partial or JS.

Full review: `docs/ANNOUNCEMENT_BAR_V2_FIX.md` (on main).

## After the fix — verify in a real browser and report numbers
1. At 390px, for one full cycle (~25s), sample every 200ms the count of
   `.announcement-bar__item` elements whose rect intersects the viewport — **must never be 0**
   (expect ≥ 2 at all times).
2. Direction: `new DOMMatrixReadOnly(getComputedStyle(track).transform).m41` must **increase** over time
   (content entering from the left, moving right).
3. Speed 90px/s (acceptable 70–110).
4. Widths 390, 1280, 2560: max left gap = 0, max right gap = 0, `document.documentElement.scrollWidth <= window.innerWidth`.
5. reduced-motion (only sentence 1, centred, animation none) and JS-disabled (CSS animation still runs, ≥2 items visible) still pass.
6. `git diff --check`, `php -l`/parser, `node --check`.
7. Attach a 390px screenshot of the top of the page showing text inside the gold bar.

Report the exact commit SHA and push result.
