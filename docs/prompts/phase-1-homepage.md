# فاز ۱ — بازطراحی صفحه اصلی (Gisoo Beauty)

## وضعیت
- فاز: 1 (Homepage Redesign)
- ورودی: کد فعلی `main` (فاز ۰ پیاده شده و مرج شده)
- خروجی: صفحه اصلی مطابق `docs/HOMEPAGE_SPEC.md`

## پرامپت آماده برای اکانت کدنویس
متن زیر را عیناً به اکانت کدنویس بده:

```text
You are implementing Phase 1 (Homepage Redesign) for the Gisoo Beauty e-commerce project in repo `sarmad9281/gisoo-ahvaz`.

## Context
- Phase 0 is already merged into `main`. Start from latest `main` (or merge main into your working branch) before coding.
- Read these files first:
  - `docs/PROJECT_SPEC.md`
  - `docs/HOMEPAGE_SPEC.md`  (PRIMARY source of truth for this phase)
  - `docs/prompts/phase-0.md` (for background only)

## Goal
Redesign the storefront homepage (and the shared header/footer needed to support it) so it matches `docs/HOMEPAGE_SPEC.md` exactly in structure and behavior. Keep the existing PHP/MySQL/shared-hosting architecture.

## Required homepage structure (must match)
1. **Sticky header (always fixed)**
   - Center: brand name in Latin: `Gisoo`
   - Right: hamburger (3-line) button that opens category menu/list
   - Left (guest): search (magnifier) icon + login/register
   - Left (logged-in): search (magnifier) icon + cart icon + account menu
   - Guest can browse and search. Adding to cart requires login/register.
   - If a guest clicks add-to-cart, show a friendly modal/prompt with login/register CTA (do not silently fail).

2. **Story highlights row under header**
   - Instagram/Telegram-like circular highlights
   - Each highlight can contain multiple stories
   - Stories are image-only for now
   - Clicking a highlight opens a lightweight story viewer (image, next/prev, progress/close)
   - Must be mobile-friendly and smooth
   - Use sample data now, but structure code/data so admin can manage later (DB table or clean config/seed structure).

3. **Categories row (horizontal scroll)**
   - One row, scrollable left/right
   - Cards relatively large with image support (not too big)
   - 3D/depth feel while scrolling (subtle rotateY/scale/perspective via CSS transforms) — NOT plain flat carousel
   - Must stay smooth (no lag/jank). No heavy 3D/WebGL libraries.

4. **Special weekend deals section**
   - "تخفیف‌های ویژه" style section (Digikala-like concept)
   - Admin-selectable products with per-product discount percent
   - Time window support (e.g. Thursday–Friday, configurable start/end datetime)
   - Countdown timer
   - Horizontal scroll row
   - For now seed/sample deals are OK, but implement real data shape/logic (not hardcoded HTML only).

5. **Newest products row ("جدیدترین‌های گیسو")**
   - Newest products, admin-controllable later
   - Horizontal scroll row

6. **Trust/assurance section**
   - ضمانت اصالت کالا
   - ارسال به تمامی نقاط کشور
   - امکان بازگشت کالا
   - مشاوره
   - Use 3D-style icons consistent with brand.

7. **Footer/contact section**
   - Contact info
   - Instagram link
   - Address
   - Location/map link
   - About us block/text
   - Enamad placeholder area (lower in footer)

## Technical constraints
- Stack remains: PHP 8.x + MySQL/MariaDB + vanilla HTML/CSS/JS. No Node.js runtime required on production server.
- Keep RTL, Persian UI, Toman formatting.
- Keep shared-hosting/cPanel compatibility.
- Keep existing routes working; do not break category/product pages.
- Keep security basics: PDO prepared statements, output escaping, CSRF.
- No heavy JS libraries. Prefer CSS scroll-snap + lightweight vanilla JS.

## Implementation guidance
- Update shared header/footer partials to match the new spec.
- Rework homepage template/sections to the new structure.
- Add minimal data structures/tables/seed rows needed for: story highlights, stories, deals (product + discount_percent + start/end), and homepage settings if useful.
- Keep sample content realistic (Gisoo Beauty / cosmetics).
- If auth/cart backend is not fully implemented yet, implement clean placeholder behavior:
  - search works for everyone
  - add-to-cart for guest opens login-required modal
  - cart icon visible for logged-in state (or show gracefully when auth not implemented, but do not break UI)
- Make sure the page is responsive and smooth on mobile.

## Acceptance criteria
- Homepage visually/structurally matches `docs/HOMEPAGE_SPEC.md`.
- Header is sticky and matches the specified left/center/right layout.
- Story highlights render and open a working image-only viewer.
- Categories row is horizontally scrollable with a subtle 3D/depth effect and no noticeable lag.
- Deals section shows discount cards and a working countdown timer.
- Newest products section renders.
- Trust section + footer (contact/Instagram/address/map/about/Enamad placeholder) render.
- Guest add-to-cart shows login/register prompt; no broken flow.
- No PHP fatal errors, no broken layout on mobile/desktop.
- Any DB changes are included in schema/seed/migration-safe SQL.

## Handoff (required in your final message)
- What changed (by section)
- Files changed/created
- DB changes (if any) + how to apply
- How to run/check locally
- Known limitations / what is left for next phases
```
