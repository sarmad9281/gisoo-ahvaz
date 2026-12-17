# Phase 12 — Compact homepage footer gap, Enamad slot, owner tagline, SARMAD credit

## 1. Goal
Mobile homepage footer (screenshot): too much cream space under the two assurance cards; footer feels tall. Also prepare a blank Enamad slot, an **owner-editable** center line, and a blue clickable **ساخته‌شده توسط SARMAD** that opens the developer’s Telegram / WhatsApp / Instagram (values come from `/malek`, may be empty at first).

## 2. Guardrails
- Zero schema/migrations/contract. Use existing `settings` key-value (`Setting::set` / `setting()`).
- Do **not** restyle `/admin` product forms. Do **not** touch checkout, reviews, bottom tabs markup, or support FAB (`support-fab.php` / blue `#2F6BFF`).
- Keep shop support channels (`support_phone`, `support_whatsapp`, `support_instagram_url`) **separate** from developer credit links.
- No fake Enamad image/logo. Empty reserved box only.
- Zero `innerHTML`. No new CDNs. Storefront font-size `<= 14.5px` unchanged.
- Keep existing footer links and shop contact block. Do not copy competitor footers.

## 3. Spacing (CSS, mainly `homepage.css`, mobile-first)
- `.assurance-section` mobile `padding-block`: cut bottom (e.g. `18px 12px` instead of `28px 42px`). Desktop can stay a bit airier but not huge.
- `.homepage { padding-bottom }` keep enough for sticky bottom nav (do not let footer sit under the tab bar). Prefer tightening **assurance→footer** gap, not stealing tab clearance.
- `.site-footer` mobile: smaller top radius if needed (`20px`), less inner padding on `.footer-grid`, `.footer-about` / titles; keep readable (`>= 11px` for links).
- Do not remove Instagram, quick links, or contact rows.

## 4. Enamad slot
In `footer.php` inside `.footer-trust-row` or `.footer-bottom` (start/right in RTL is fine):

```html
<div class="footer-enamad" aria-label="نماد اعتماد">
  <!-- reserved; image added later -->
</div>
```

CSS: `min-height: 64px; min-width: 64px;` dashed subtle border on dark footer (`rgba(255,255,255,.2)`), empty. No placeholder PNG.

## 5. Owner-editable center line
New setting key: `footer_tagline` (string, max 160 chars, UTF-8).

- Default if empty: `ساخته‌شده با عشق در اهواز`
- Render **centered** in `.footer-bottom` (replace the current left/right split of copyright vs that sentence, or: copyright small on one line, tagline centered on its own line).
- Copyright `© {year} گیسو بیوتی — تمامی حقوق محفوظ است.` can stay as a quiet separate line (not owner-edited) **or** sit above the tagline. Do not drop legal copyright.

`/malek` dashboard: new small card or extra fields on the support form (same POST `/malek/support` **or** a dedicated `/malek/footer` POST — prefer **extending** `/malek/support` with extra optional fields to avoid new routes if tests pin the action; if you add a route, register it in `public/index.php` next to existing owner routes).

Fields (plain text, CSRF, `e()` on output):
- `footer_tagline`
- `maker_telegram` (URL or `@username` — normalize to `https://t.me/{user}` when `@` or bare username)
- `maker_whatsapp` (same rules as existing shop WhatsApp parser if one exists; otherwise phone digits → `https://wa.me/98...` or accept `https://wa.me/` / `https://t.me/` only)
- `maker_instagram` (same Instagram rules as shop support)

Validate like existing support fields; empty = hidden channel. Persist with `Setting::set`.

Keep `form[action="/malek/support"]` field names already tested; **add** new `name`s, do not rename old ones.

## 6. SARMAD credit (storefront)
Below the tagline, centered:

```html
<button type="button" class="footer-maker" data-maker-open>ساخته‌شده توسط SARMAD</button>
```

- Color: clear blue link (`#3B82F6` or `#2F6BFF` to match FAB), underline or font-weight 800 so it looks tappable.
- Click opens a small bottom sheet / dialog (existing modal patterns OK; `z-index` below toast `1200`, above bottom-nav `350` — use `~500`).
- Panel title: `ارتباط با سازنده`
- List only channels that have a saved setting, each a real `<a href="..." target="_blank" rel="noopener">`.
- If **all three empty**: still open the panel with one line `راه‌های ارتباطی به‌زودی اینجا قرار می‌گیرد.` (no fake numbers).
- Close: overlay click, Escape, and a بستن button.
- JS in `app.js` only with `createElement` / `textContent`. Do not use `innerHTML`.
- Do **not** use shop support numbers here.

## 7. Tests
- `php -l` on touched PHP.
- Playwright: do not break checkout/admin. If a test looks for `ساخته‌شده با عشق در اهواز`, keep that as **default** tagline so it still matches until owner changes it.
- Phase 4A green.

## 8. Out of scope
Real Enamad widget, changing announcement bar gold, admin reviews, product form.
