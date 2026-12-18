# Phase 18 — Homepage banner carousel (swipe) + light mobile PageSpeed

## 1. Goal
User dislikes the current **two stacked** homepage banners. Replace with **one horizontal row**: several banners, swipe **چپ/راست** (RTL: next is physically left), snap per card. Admin can add many banners; they all appear in that strip.

Also: PageSpeed mobile **Performance ~79**. Do **small** safe wins only (images/LCP). Do not chase 100. Do not add webpack, CDNs, or a new JS framework.

## 2. Guardrails
- Zero DB migrations. `banners.position` stays (`hero` / `promo`); carousel **concatenates all active banners** ordered by `sort_order`, `id` (hero and promo together in one rail).
- Keep banner admin forms, `HomepageAdmin::normalizeInternalLink`, jalali tests.
- `tests/integration/phase4e-jalali-banners.php`: still no `object-fit:contain` on the media img; cover/crop OK. Update if markup class names change.
- Playwright: no horizontal page overflow at 390px (`scrollWidth <= innerWidth + 1`). The **rail** may scroll internally.
- Zero `innerHTML`. Keep gold announcement bar. Bottom nav / FAB untouched.
- First carousel image: `fetchpriority="high"`; later images `loading="lazy"`.
- Do not change `/admin` beyond nothing required; listing already supports multiple banners.

## 3. Data
Add `Banner::activeAll(): array` (or extend existing) selecting active rows `ORDER BY sort_order ASC, id ASC`. Cap at **12**. HomeController passes `$homeBanners` instead of (or in addition to) single hero/promo.

If **zero** banners: render nothing (same as today).

## 4. Markup (`home.php` / `home-banner.php`)
Remove the two separate `require home-banner.php` stacks.

One block:

```html
<section class="home-banners" aria-label="بنرها">
  <div class="home-banners__rail" data-banner-rail>
    <!-- each banner: article.home-banners__slide -->
  </div>
  <div class="home-banners__nav">
    <button type="button" data-banner-prev aria-label="بنر قبلی">…</button>
    <button type="button" data-banner-next aria-label="بنر بعدی">…</button>
  </div>
</section>
```

Each slide: image + optional title/subtitle + internal link only (existing normalizer). Image `alt` = title. `width`/`height` attributes if known; otherwise CSS aspect-ratio `16/9` or current clamp height so no layout shift.

RTL: `direction: rtl` on the rail; `scroll-snap-type: x mandatory`; each slide `scroll-snap-align: start`; `flex: 0 0 88%` (mobile) so the next banner peeks. Desktop: `min(640px, 70%)` or 2 peeking cards.

Hide prev/next if only **one** banner. Buttons still work with `scrollBy` in `app.js` (no innerHTML): `rail.scrollBy({ left: ±slideWidth, behavior: 'smooth' })` accounting for RTL (`dir=rtl` → next is negative left in LTR coords — test both).

Touch swipe = native overflow-x (do not disable). `scrollbar-width: none`.

## 5. Light performance (homepage only, optional tiny global)
- Carousel imgs: lazy except first.
- Product/category catalog imgs already lazy — keep.
- Ensure announcement/fonts unchanged (Vazirmatn `font-display: swap` already).
- Do **not** minify a new pipeline. Do **not** remove CSS.
- If homepage CSS has huge unused blocks, do not delete blindly.

Target: fewer huge banner decodes on first paint. Accept Performance still ~80s on shared hosting.

## 6. Tests
- `php -l`
- phase4e banners assertion updated if needed.
- 390px: `document.querySelector('.home-banners__rail').scrollWidth >= innerWidth` when 2+ banners (rail scrolls) AND `document.documentElement.scrollWidth <= innerWidth + 1`.
- Phase 4A green.

## 7. Out of scope
Autoplay, dots library, Swiper.js CDN, WebP conversion pipeline, Agentic Browsing score, rewriting admin banner positions.
