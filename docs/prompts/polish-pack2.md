# Prompt: Polish Pack 2 — about / FAQ / returns / privacy pages, footer privacy + trust badge removal, link fixes, hide empty deals, small Pack 1 follow-ups

You are the coding agent for `sarmad9281/gisoo-ahvaz` (PHP 8 + MySQL/PDO, no framework, RTL Persian storefront).

## Read first
- `docs/POLISH_PACK2_SPEC.md` — **source of truth.** Exact copy, routes, tables and the 14-item acceptance checklist.
- `src/views/pages/contact.php` and `src/views/pages/shipping-policy.php` — the exact pattern to follow (`.page-shell` → `.container` → `.page-head` with `.page-eyebrow` / `.page-title` / `.page-intro` → `.policy-card` / `.policy-section` / `.policy-link`).
- `public/assets/css/pages.css` — existing shared classes; you only **append** new rules (`.faq-list`, `.faq-item`, `.faq-item summary`, `.faq-item__body`, `.page-actions`, reduced-motion line).
- `src/controllers/PageController.php` — `placeholder()` is currently called by `about()`, `faq()`, `returnsPolicy()`, `privacyPolicy()`; replace those four with renders of new views. Leave `checkout()` and `orderTrack()` on `placeholder()`.
- `src/views/partials/footer.php` + `public/assets/css/homepage.css` (`.enamad-placeholder`, `.enamad-placeholder__seal` around line 208; `.deals-empty` around line 122; `.footer-links` icon sizing).
- `src/views/pages/cart.php` (3 links to `/categories`: lines ~31, ~46, ~115), `src/views/pages/404.php` (line ~15 `/#categories`).
- `src/views/pages/home.php` (deals section ~lines 81–103 with the `else` branch `.deals-empty`).
- `src/helpers.php` `absolute_url()` (~line 41) and `src/views/layouts/main.php` `<head>` (`$ogUrl`, ~line 13), `src/controllers/HomeController.php` render array.
- `docs/HOMEPAGE_SPEC.md` §4/§7, `docs/CART_SPEC.md` lines 115–116, `README.md` «ویژگی‌ها».

## Start
```bash
git fetch origin
git checkout <branch given by PM>
git merge origin/main        # should be clean
```

## Required implementation (details and exact copy in the spec)
1. **Four real pages** (new views `src/views/pages/about.php`, `faq.php`, `returns-policy.php`, `privacy-policy.php`; `PageController` renders them with `title`, `metaDescription`, `canonicalUrl` per the table in the spec):
   - `/about`: 4 `policy-section` blocks, two `.policy-link`s (`/policy/shipping`, `/contact`), `.page-actions` with «دیدن همه‌ی محصولات» → `/products` and «تماس با ما» → `/contact`.
   - `/faq`: 8 `<details class="faq-item">` items (no JS), item 8 body ends with `.policy-link` «شرایط مرجوعی و تعویض» → `/policy/returns`; `.page-actions` with «تماس با پشتیبانی» → `/contact` and «راهنمای ارسال و تحویل» → `/policy/shipping`.
   - `/policy/returns`: 6 `policy-section` blocks, `.policy-link` «تماس با پشتیبانی» → `/contact` in section 4.
   - `/policy/privacy`: 6 `policy-section` blocks, `.policy-link` «تماس با ما» → `/contact` in section 5.
   - Use the exact section titles and paragraphs from the spec; no numbers/years/founder claims beyond what the spec states; no “فاز ۵” / «به‌زودی» wording.
2. **Footer** (`footer.php` + `homepage.css`): add the «حریم خصوصی» link with `icons/3d/lock.svg` to «دسترسی سریع» after «بازگشت کالا»; delete the whole `.enamad-placeholder` block (text «جایگاه نماد اعتماد» must appear nowhere); delete the `.enamad-placeholder` / `.enamad-placeholder__seal` CSS rules.
3. **Link fixes**: `cart.php` → three `/categories` links become `url('/products')`; `404.php` «مشاهده دسته‌ها» → `url('/categories')`. Do not touch the bottom tab bar.
4. **Hide empty deals**: in `home.php` wrap the whole `<section class="deals-section">…</section>` in `if ($deals !== [])` and delete the `else` `.deals-empty` branch; delete the `.deals-empty` CSS rule. Active deals must render exactly as before.
5. **Pack 1 follow-ups**:
   - `absolute_url()`: tighten the hostname pattern (each label starts/ends with `[a-z0-9]`, only `a-z0-9-` inside, max 63 chars per label; IPv6 literal and `:port` ≤ 65535 still allowed; total host > 255 → relative). Test with the examples listed in §7-1 of the spec (accepted: `gisooahvaz.ir`, `www.gisooahvaz.ir:8443`, `localhost:8000`, `127.0.0.1:8080`, `[::1]:8080`; rejected → relative: `-bad-.com`, `bad-.com`, `.com`, `a..b`, `evil.com/x`, `evil.com:99999`, empty).
   - `og:url` on search: `layouts/main.php` must skip printing `<meta property="og:url">` when `ogUrl === false` (otherwise keep current precedence: `ogUrl` string → `canonicalUrl` → current path; all via `absolute_url()` + `e()`). `HomeController::index` passes `'ogUrl' => $searchQuery === '' ? null : false`.
6. **CSS** (`pages.css`, additive): `.faq-list`, `.faq-item`, `.faq-item summary` (hide default marker, custom `+`/`−` indicator via `::after`, focus-visible outline), `.faq-item__body`, `.page-actions`; add reduced-motion override for the summary indicator. No overflow at 320px.
7. **Docs**: update `docs/HOMEPAGE_SPEC.md` §4 (hide section when no active deals) and §7 (enamad not shown until official code), `docs/CART_SPEC.md` lines 115–116 (`/products`), `README.md` features bullet about the guide/trust pages.

## Constraints
- **No migration, no schema/seed change, no new dependency, no Node build, no new icon files.** `src/sample_data.php` and `database/seed.sql` untouched.
- No sample/fake data rendered; no «فاز ۵» / «به‌زودی» on the new pages; escape everything with `e()`; no external links added.
- Do not break: support FAB, 4-tab bottom bar + cart badge, gold announcement bar, guest add-to-cart (no modal), wishlist login modal, `/malek`, `/auth`, `/cart`, product page sticky add-to-cart, header search, mobile menu. No horizontal scroll at 320/390.
- Leave `/checkout` and `/order/track` placeholders and the contact/shipping pages untouched. Do not touch `login-required-modal.php`, `bottom-tabs.php`, `app.js`.

## Checks to report
- `git diff --check`; `php -l` (or parser) on every changed PHP file; PHP CLI unit test output for `absolute_url()`.
- Which of the 14 acceptance items in `docs/POLISH_PACK2_SPEC.md` §10 you actually exercised and how (HTTP/DB); list what you could not test.
- Exact commit SHA and push result.
- Confirm explicitly: no migration, no new dependency, no new icons, seed untouched.

## Out of scope
Checkout / 2C, `/order/track` / phase 3, real Enamad integration, admin panel, OTP, sitemap/robots/JSON-LD, new icons, `/auth` placeholder notes, mobile menu changes, tab bar changes, editing address/map from `/malek`.
