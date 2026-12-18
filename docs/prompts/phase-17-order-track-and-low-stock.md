# Phase 17 — Clearer order tracking in account + low-stock line on cards

## 1. Goal
1. From the customer account, **پیگیری سفارش** must be obvious: latest orders, status in plain Persian, one tap to details. `/order/track` already redirects to `/account/orders` — keep that, but make `/account` and `/account/orders` look like a tracking hub (not a hidden list).
2. On product cards (home + catalog), if remaining stock is **1–5**, show `فقط {n} عدد` (Persian digits). Stock `0` stays `ناموجود`. Do not show this when stock `> 5`.

## 2. Guardrails
- Zero DB/migrations. Zero `/admin` `/malek` except no changes.
- Keep checkout copy, receipt flow, Playwright selectors (`form.add-to-cart`, stepper, `۳ کالا در سبد شما`, sparkle, font-size).
- Keep buy button and `+ 1 -` on cards. Low-stock text must **not** cover the button or stepper.
- Do not change `/order/track` redirect target (`/account/orders`). Guests hitting `/order/track` still go to login then orders.
- Zero `innerHTML`. Storefront font `<= 14.5px`.
- Variant cards: use existing `$stock` on the product row (same as `ناموجود` today). Do not invent per-variant math on the card.

## 3. Account tracking UX
`account-nav.php`: add link **پیگیری سفارش** → `/account/orders` (can share `orders` active state). Label can be `سفارش‌ها و پیگیری` **or** keep `سفارش‌های من` and add a second link — prefer **one** nav item: `پیگیری سفارش` pointing to `/account/orders`.

`account-dashboard.php`:
- Primary button copy: `پیگیری سفارش‌ها` (href still `/account/orders`).
- Each recent order row: keep order_no, date, status pill, total; add one short **next-step** line in simple Persian, e.g.:
  - `awaiting_payment` → `رسید را بفرستید`
  - `pending` / review → `در حال بررسی رسید`
  - `processing` → `در حال آماده‌سازی`
  - `shipped` → `ارسال شده؛ جزئیات را ببینید`
  - `completed` → `تحویل شده`
  - `cancelled` / `refunded` → `لغو / مرجوع`
- Row still links to `/account/orders/{id}`.

`account-orders` page (find the view): `<h1>` **پیگیری سفارش** (or keep existing h1 if Playwright locks it — grep tests first; if no lock, use پیگیری سفارش). Intro sentence: `شماره سفارش و وضعیت ارسال اینجاست.` Empty state already OK.

Order detail: if a tracking/post code field already exists on the order, show it large with `dir="ltr"`. Do not add new columns.

## 4. Low stock on cards
`product-card.php` and `home-product-card.php` (and product page buy area if a compact stock hint already exists — optional one line under price, not on the sticky CTA):

```php
<?php if ($stock > 0 && $stock <= 5): ?>
  <span class="product-card__lowstock">فقط <?= e(fa_num($stock)) ?> عدد</span>
<?php endif; ?>
```

CSS (`style.css` / `homepage.css`, `body.storefront`): small, `#A32929` or existing `--danger`, not a huge banner. Place in the card **body** near price (not over the image if it hides the photo). `ناموجود` overlay can stay on the image when stock is 0.

## 5. Tests
- `php -l`
- Do not break Playwright account/checkout. If a test looks for `سفارش‌های من` in nav, update to the new label **or** keep both strings.
- Phase 4A green.

## 6. Out of scope
SMS tracking, post-company APIs, new order fields, footer, catalog photos.
