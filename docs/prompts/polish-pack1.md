# Prompt: Polish Pack 1 — footer contacts, contact & shipping pages, /products, guest-cart wording, OG meta

You are the coding agent for `sarmad9281/gisoo-ahvaz` (PHP 8 + MySQL/PDO, no framework, RTL Persian storefront).

## Read first
- `docs/POLISH_PACK1_SPEC.md` — **source of truth.** It has the exact behaviour, copy, routes, CSS expectations and the 12-item acceptance checklist.
- `src/models/Support.php` — `Support::channels()` returns validated channels `['key' => 'phone'|'whatsapp'|'instagram', 'label', 'href', 'icon']`, Persian digits normalised, unsafe URLs already rejected. **Use it — never hard-code phone/Instagram values.**
- `src/views/partials/footer.php` — the footer you will rewire (currently reads `shop_mobile`, `shop_instagram_url`, `shop_map_url`, `shop_address`).
- `src/views/pages/category.php` + `src/controllers/CategoryController.php` — the pattern for a product listing page with `<select name="sort">` and `product-card.php`.
- `src/models/Product.php` — `byCategory()`/`sortSample()`; add `allActive()` next to them.
- `src/views/partials/header.php` (mobile menu nav) and `src/views/pages/home.php` line ~110 (the «دیدن محصولات» link).
- `src/views/layouts/main.php` — `<head>` (add OG/Twitter tags after description/canonical) and the stylesheet list (add `pages.css`).
- `src/helpers.php` (`url`, `asset`, `public_asset_path`, `fa_num`, `e`), `src/bootstrap.php` (how the scheme from `HTTPS`/`X-Forwarded-Proto` is detected).
- `src/views/partials/login-required-modal.php`, `public/assets/js/app.js` (the `[data-login-required]` block around line 238).
- `docs/HOMEPAGE_SPEC.md` §1 and `README.md` «ویژگی‌ها» + «موارد باقی‌مانده» — stale wording to fix.
- `public/assets/css/categories.css` + `public/assets/css/style.css` (~lines 716–775, 900–965) — the visual house style for cards/page heads.

## Start
```bash
git fetch origin
git checkout <branch given by PM>
git merge origin/main        # should be clean
```

## Required implementation (details and exact copy in the spec)
1. **Footer** (`src/views/partials/footer.php`): build `$supportChannels` from `Support::channels()`; Instagram block only when the `instagram` channel exists (drop `shop_instagram_url`); contact column = phone row (Persian-digit text, Latin `tel:` href) → WhatsApp row (`target="_blank" rel="noopener noreferrer"`, text «گفتگو در واتساپ») → fallback row «راه‌های ارتباط با ما» linking `/contact`; address row only if `shop_address` is non-empty **and** not the sample «اهواز، خیابان نادری، مجتمع تجاری گیسو، طبقه همکف»; map link only if `shop_map_url` is `http(s)` and not `https://maps.google.com/?q=Ahvaz`. Remove the `preg_replace` tel bug.
2. **`/contact`** → new `src/views/pages/contact.php` rendered by `PageController::contact()` with `Support::channels()`; channel cards with 3D icon (54px), title/subtitle/CTA per the table in the spec; empty-state when no channels. **`/policy/shipping`** → new `src/views/pages/shipping-policy.php` with the four sections exactly as in the spec; **no sample amounts** (۵۰٬۰۰۰/۸۰٬۰۰۰ must not appear).
3. **`/products`**: `Product::allActive(string $sort = 'newest')`; `ProductController::index()`; route `GET /products` in `public/index.php`; view `src/views/pages/products.php` (breadcrumb, head, toolbar with count + sort form to `/products`, `.product-grid` with `product-card.php`, empty state); home «دیدن محصولات» → `url('/products')`; mobile menu link «همه محصولات» after «خانه».
4. **Guest-cart wording**: neutral defaults in `login-required-modal.php` («ورود به حساب گیسو» / «برای ادامه وارد حساب کاربری شو.» / empty product span); `app.js` hides the product-name span when `data-product-name` is empty; fix `docs/HOMEPAGE_SPEC.md` §1 and the two stale sentences in `README.md`. Do **not** change guest add-to-cart behaviour (guests can add; the modal is for wishlist only).
5. **OG/Twitter meta**: `absolute_url()` helper in `src/helpers.php`; tags in `layouts/main.php` built from `$ogTitle`, `$ogType` (website|product|article), `$ogImage` (asset path), `$canonicalUrl`/current path; per-controller `metaDescription`/`ogTitle`/`ogType`/`ogImage`/`canonicalUrl` for product (product type, image only if jpg/jpeg/png/webp else `img/hero.jpg`), category, home (only when not searching), products, contact, shipping. Everything escaped with `e()`.
6. **`public/assets/css/pages.css`** (new, loaded in `main.php` after `categories.css`): `.page-shell`, `.page-head`, `.page-eyebrow`, `.page-title`, `.page-intro`, `.contact-grid`, `.contact-card`, `.policy-card`, `.policy-section`, `.policy-link`; mobile-first, 1 → 3 columns at 640px for contact cards, house palette variables, hover/active like `categories-directory__card`, `prefers-reduced-motion`, no overflow at 320px.

## Constraints
- **No migration, no schema/seed change**, no new dependency, no Node build.
- No sample/fake data rendered: `۰۹۱۲۳۴۵۶۷۸۹`, «مجتمع تجاری گیسو», empty `instagram.com/`, `maps…q=Ahvaz`, ۵۰٬۰۰۰/۸۰٬۰۰۰.
- Escape with `e()`; hrefs only `tel:`/`http(s)`; external links get `target="_blank" rel="noopener noreferrer"`.
- Do not break: support FAB (blue circle + 3 icons + 3D animation), 4-tab bottom bar + cart badge, gold announcement bar, guest add-to-cart (no modal), wishlist login modal (with product name), `/malek`, `/auth`, `/cart`, product page sticky add-to-cart, header search, mobile menu. No horizontal scroll at 320/390.
- Do not touch `/about`, `/faq`, `/policy/returns`, `/policy/privacy` (still placeholders).

## Checks to report
- `git diff --check`; `php -l` (or parser) on every changed PHP file; `node --check public/assets/js/app.js`.
- Which of the 12 acceptance items in `docs/POLISH_PACK1_SPEC.md` §9 you actually exercised and how (HTTP/DB); list what you could not test.
- Exact commit SHA and push result.
- Confirm explicitly: no migration, no new dependency, seed untouched.

## Out of scope
Checkout / 2C, `/about`, `/faq`, `/policy/returns`, `/policy/privacy`, editing address/map from `/malek`, admin panel, OTP, sitemap/robots/JSON-LD, new icon files.
