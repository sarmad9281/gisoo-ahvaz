# Phase 14 — Footer quick-link icon contrast + address map tile

## 1. Goal
On the dark footer (live screenshot): the last four «دسترسی سریع» icons (درباره / سوالات / ارسال / بازگشت / حریم خصوصی) disappear because they are dark plum line-art on a dark chip. The address row uses the **headset** (`support.svg`) which is wrong. The separate «مشاهده موقعیت روی نقشه» text link is weak — put a **small 3D-looking map tile** with the address instead.

## 2. Guardrails
- Zero DB migrations. Zero `/admin` product forms. Zero checkout.
- **Do not edit** `public/assets/icons/3d/support.svg`, `phone.svg`, `whatsapp.svg`, `instagram.svg`.
- Do **not** change homepage category/assurance icons globally (those files stay dark plum for **light** backgrounds). Fix **footer rendering only**.
- Keep owner settings, SARMAD credit, sample-address hide rule, map URL validation.
- Zero `innerHTML`. Bottom nav / FAB untouched.
- Keep Playwright footer defaults (tagline, no sample address, enamad hidden by default). Update assertions if icon `src` or `.map-link` markup changes — if `.map-link` remains, keep `href` tests working (class can stay on the map tile `<a>`).

## 3. Quick-link / contact icons on dark footer
In `homepage.css` for `.site-footer` only:

- Chips stay ~30×30, `background: rgba(255,255,255,.14)` (or slightly lighter).
- Phone / WhatsApp `<img>` (the colorful 3D assets) stay **unfiltered**.
- The **line-art** icons used for about / faq / truck / return / lock (and any other dark `#4E2278` asset in this footer) must read as **cream/gold on dark**:
  - Preferred: CSS `filter` only on those imgs, e.g. a class `.footer-icon--line img { filter: brightness(0) invert(1) sepia(1) saturate(3) hue-rotate(5deg); }` so they become light gold, **or**
  - Footer-only inline SVGs `stroke="#E8D4B0"` `fill="none"` (do not overwrite the 12 shared files).
- Instagram header button can stay as now.

Do not invert phone/whatsapp.

## 4. Address + 3D map tile
In `footer.php` «ارتباط با گیسو»:

- Stop using `support.svg` for the address.
- If address is shown (non-empty, not sample):
  - Remove the lone text row «مشاهده موقعیت روی نقشه» **as a separate weak link**.
  - Render one **map card** (`.footer-map`):
    - Mini isometric/3D map illustration: **inline SVG** (roads + pin), gold/cream/`#C9A36A` pin, light fills on dark (`#2A1A38` card, rounded 12px, max-width 100%). Not a Google embed, not an external image CDN.
    - Address text on/under the tile.
    - If `shop_map_url` is valid: wrap the card in `<a class="map-link" href="..." target="_blank" rel="noopener">` (keep class `map-link` for tests).
    - If no valid map URL: same card, not a link (address still visible).
- Pin icon if still needed beside phone/whatsapp: small inline gold map-pin SVG, not headset.

## 5. Tests
- `php -l`
- Existing owner footer Playwright: `.map-link` href still `https://example.com/map` when set; sample address still absent; address text still matches when owner saves a real address.
- Phase 4A green.

## 6. Out of scope
Real Enamad image, changing SARMAD, new icon files that replace shared 3d set.
