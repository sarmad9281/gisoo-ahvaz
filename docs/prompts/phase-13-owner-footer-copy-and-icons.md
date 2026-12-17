# Phase 13 — Owner-only footer copy (incl. copyright, tagline, address) + richer footer icons

## 1. Goal
All **changeable footer wording** is edited only in `/malek` (not `/admin`). Restore more attractive icon tiles on «دسترسی سریع» and «ارتباط با گیسو» (light chip + existing `icons/3d` artwork) on the dark footer.

Also: always show **shop address** in the footer contact block when the owner has saved one.

## 2. Guardrails
- Zero migrations/schema/contract. `settings` key-value only.
- Do **not** change `/admin` product forms, checkout, reviews, bottom tabs, or support FAB files (`support-fab.php/css`, `support.svg` / `phone.svg` / `whatsapp.svg` / `instagram.svg` **files** may be *displayed* in the footer as `<img>` but do **not rewrite those four SVG files**).
- Keep `form[action="/malek/support"]` and existing support field `name`s. **Add** fields; do not rename.
- Keep SARMAD button + maker overlay from Phase 12.
- Keep quick-link **URLs** (`/about`, `/contact`, `/faq`, `/policy/shipping`, `/policy/returns`, `/policy/privacy`). Owner does not delete those pages here.
- Zero `innerHTML`. CSRF on owner save. `e()` all output.
- Sample address `'اهواز، خیابان نادری، مجتمع تجاری گیسو، طبقه همکف'` still must **not** show on the public footer (same as today).

## 3. New/used setting keys (all optional strings)
| Key | Default if empty | Where shown |
| --- | --- | --- |
| `footer_slogan` | `زیبایی، با انتخابی مطمئن` | H2 under Gisoo wordmark |
| `shop_about` | existing default about sentence | `.footer-about` |
| `footer_trust` | `خرید مطمئن همراه با پشتیبانی گیسو بیوتی` | `.footer-trust-row p` |
| `footer_tagline` | `ساخته‌شده با عشق در اهواز` | already Phase 12 |
| `footer_copyright` | `تمامی حقوق محفوظ است.` (**year + «گیسو بیوتی» stay in template**) | copyright line |
| `shop_address` | empty | contact list if non-empty and not sample |
| `shop_map_url` | empty | map link if valid http(s) and not the sample Ahvaz maps URL |
| `footer_enamad_visible` | `0` | show/hide empty `.footer-enamad` box |
| `maker_*` | already Phase 12 | unchanged |

Copyright render:

`© {fa_year()} گیسو بیوتی — {footer_copyright}`

Owner edits only the part after the em dash (or a single text field for that suffix). Year stays automatic.

## 4. `/malek` UI
On the existing support form, a clear block **«متن و آدرس فوتر»** (Persian labels, no jargon):

- شعار زیر نام فروشگاه (`footer_slogan`, max 80)
- معرفی فروشگاه (`shop_about`, textarea max 400)
- جمله اعتماد (`footer_trust`, max 120)
- متن وسط پایین (`footer_tagline`, already there)
- متن حقوق (`footer_copyright`, max 80, placeholder `تمامی حقوق محفوظ است.`)
- آدرس مغازه (`shop_address`, max 220)
- لینک نقشه (`shop_map_url`, max 300, http(s) only)
- checkbox نمایش جای اینماد (`footer_enamad_visible` value `1`)
- maker telegram/whatsapp/instagram (already there)

Validate UTF-8 + length. Reuse Support normalizers for maker links. Empty address hides the address row. Saving stays one transaction with support fields.

## 5. Footer icons (visual only)
Replace thin inline stroke SVGs in **quick links** and **contact rows** with 3D/duotone files already in `public/assets/icons/3d/` inside a **light 28–32px rounded square** (`background: rgba(255,255,255,.12)` or `#F4EEF9` chip so they read on dark purple):

- about → `about.svg`
- contact → `phone.svg` (file untouched)
- faq → `faq.svg`
- shipping → `truck.svg`
- returns → `return.svg`
- privacy → `lock.svg`
- phone contact → `phone.svg`
- whatsapp contact → `whatsapp.svg`
- instagram CTA can keep current circle **or** `instagram.svg` in the same chip (file untouched)

`<img src="<?= e(asset('icons/3d/...')) ?>" alt="" width="22" height="22">` inside `.footer-links__icon` / `.footer-contact__icon`. Do not use `filter: drop-shadow` that muddies them.

## 6. Address row
If `shop_address` is non-empty and not the sample string, show it under «ارتباط با گیسو» with the map pin icon (3d or inline). If `shop_map_url` is a real http(s) URL (not sample), keep «مشاهده موقعیت روی نقشه».

## 7. Tests
- `php -l`
- Playwright: default tagline still `ساخته‌شده با عشق در اهواز` until owner changes it.
- Owner form still `form[action="/malek/support"]`; new inputs exist.
- Invalid map URL rejected; sample address never appears in public footer HTML.
- Phase 4A green.

## 8. Out of scope
Real Enamad image, changing SARMAD label, storefront header, admin panel chrome.
