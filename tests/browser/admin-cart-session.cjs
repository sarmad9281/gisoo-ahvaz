const assert = require('node:assert/strict');
const fs = require('node:fs');
const { spawnSync } = require('node:child_process');
const { chromium } = require('playwright');

(async () => {
  const base = (process.env.PHASE4A_BASE_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');
  const username = process.env.PHASE4A_ADMIN_USERNAME;
  const password = process.env.PHASE4A_ADMIN_PASSWORD;
  const customerMobile = process.env.PHASE4A_CUSTOMER_MOBILE;
  const customerPassword = process.env.PHASE4A_CUSTOMER_PASSWORD;
  if (!username || !password || !customerMobile || !customerPassword) {
    throw new Error('Synthetic CI admin/customer credentials are missing from the environment.');
  }

  const browser = await chromium.launch({ headless: true });
  try {
    const context = await browser.newContext();
    const page = await context.newPage();
    const productUrl = `${base}/product/lancome-la-vie-est-belle`;
    // Phase 9B: keep the storefront cream/white with lilac actions at mobile and desktop sizes.
    const palettePage = await context.newPage();
    for (const width of [390, 1280]) {
      await palettePage.setViewportSize({ width, height: 844 });
      await palettePage.goto(`${base}/`, { waitUntil: 'networkidle' });
      assert.equal(await palettePage.locator('body').evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(251, 246, 240)', 'Storefront canvas must remain cream.');
      assert.equal(await palettePage.locator('.footer-copyright').evaluate(el => getComputedStyle(el).fontSize), width < 768 ? '14px' : '15px');
      assert.equal(await palettePage.locator('.footer-tagline').count(), 0);
      assert.ok(await palettePage.locator('body').evaluate(el => parseFloat(getComputedStyle(el).fontSize) <= 14.5), 'Storefront font remains compact.');
      assert.equal(await palettePage.locator('.site-header').evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(255, 255, 255)', 'Header must remain white.');
      assert.match(await palettePage.locator('.announcement-bar').evaluate(el => getComputedStyle(el).backgroundImage), /rgb\(232, 212, 176\).*rgb\(201, 163, 106\)/, 'Announcement remains champagne gold.');
      const bannerRail = palettePage.locator('[data-banner-rail]');
      const slides = bannerRail.locator('.home-banners__slide');
      assert.equal(await bannerRail.count(), 1, 'Homepage has one banner rail.');
      assert.equal(await slides.count(), 2, 'Both active positions appear together.');
      assert.equal(await slides.nth(0).locator('img').getAttribute('fetchpriority'), 'high');
      assert.equal(await slides.nth(1).locator('img').getAttribute('loading'), 'lazy');
      assert.equal(await slides.nth(0).locator('img').evaluate(el => getComputedStyle(el).objectFit), 'cover');
      assert.ok(await bannerRail.evaluate(el => el.scrollWidth > el.clientWidth), 'Rail must scroll internally.');
      assert.ok(await palettePage.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Banner rail must not overflow the page.');
      if (width === 390) assert.ok(await bannerRail.evaluate(el => el.scrollWidth >= innerWidth));
      await palettePage.locator('[data-banner-next]').click();
      await palettePage.waitForFunction(() => document.querySelector('[data-banner-rail]').scrollLeft < -50);
      await palettePage.locator('[data-banner-prev]').click();
      await palettePage.waitForFunction(() => Math.abs(document.querySelector('[data-banner-rail]').scrollLeft) < 2);
      // The same controls follow computed direction if embedded in an LTR context.
      await bannerRail.evaluate(el => { el.style.direction = 'ltr'; el.scrollLeft = 0; });
      await palettePage.locator('[data-banner-next]').click();
      await palettePage.waitForFunction(() => document.querySelector('[data-banner-rail]').scrollLeft > 50);
      await palettePage.locator('[data-banner-prev]').click();
      await palettePage.waitForFunction(() => Math.abs(document.querySelector('[data-banner-rail]').scrollLeft) < 2);
      await bannerRail.evaluate(el => { el.style.direction = ''; });
      const categoryArt = palettePage.locator('.home-category-card[href$="/category/perfume"] img');
      assert.match(await categoryArt.getAttribute('src'), /img\/catalog\/cat-perfume\.jpg/);
      assert.ok(await categoryArt.evaluate(img => img.complete && img.naturalWidth > 0));
      const perfumeCard = palettePage.locator('.home-product-card__image[href$="/product/lancome-la-vie-est-belle"] img').first();
      assert.match(await perfumeCard.getAttribute('src'), /img\/catalog\/p-perfume\.jpg/);
      const card = palettePage.locator('.home-product-card').first();
      if (await card.count()) assert.equal(await card.evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(255, 255, 255)', 'Product cards must remain white.');
      if (await card.count()) { assert.equal(await card.locator('.home-product-card__image').evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(255, 255, 255)'); assert.equal(await card.locator('.home-product-card__image img').evaluate(el => getComputedStyle(el).objectFit), 'contain'); }
      const homeLow = palettePage.locator('.home-product-card').filter({ has: palettePage.locator('a[href$="/product/dior-sauvage"]') }).first();
      assert.equal(await homeLow.locator('.product-card__lowstock').innerText(), 'فقط ۵ عدد');
      assert.equal(await homeLow.locator('.product-card__lowstock').evaluate(el => getComputedStyle(el).color), 'rgb(163, 41, 41)');
      const homeBoxes = await homeLow.evaluate(el => { const hint=el.querySelector('.product-card__lowstock').getBoundingClientRect(); const action=el.querySelector('[data-cart-control]').getBoundingClientRect(); return {hint:hint.bottom, action:action.top}; });
      assert.ok(homeBoxes.hint <= homeBoxes.action, 'Low-stock hint must not overlap home purchase controls.');
      await palettePage.goto(`${base}/categories`, { waitUntil: 'networkidle' });
      assert.match(await palettePage.locator('.categories-directory__card[href$="/category/skincare"] img').getAttribute('src'), /img\/catalog\/cat-skincare\.jpg/);
      await palettePage.goto(`${base}/products`, { waitUntil: 'networkidle' });
      assert.match(await palettePage.locator('.product-card__media[href$="/product/lancome-la-vie-est-belle"] img').first().getAttribute('src'), /img\/catalog\/p-perfume\.jpg/);
      const lowCard = palettePage.locator('.product-card').filter({ has: palettePage.locator('a[href$="/product/chanel-coco-mademoiselle"]') }).first();
      assert.equal(await lowCard.locator('.product-card__lowstock').innerText(), 'فقط ۳ عدد');
      const catalogueFive = palettePage.locator('.product-card').filter({ has: palettePage.locator('a[href$="/product/dior-sauvage"]') }).first();
      assert.equal(await catalogueFive.locator('.product-card__lowstock').innerText(), 'فقط ۵ عدد');
      const plenty = palettePage.locator('.product-card').filter({ has: palettePage.locator('a[href$="/product/lancome-la-vie-est-belle"]') }).first();
      assert.equal(await plenty.locator('.product-card__lowstock').count(), 0);
      const zero = palettePage.locator('.product-card').filter({ has: palettePage.locator('a[href$="/product/double-sided-pocket-mirror"]') }).first();
      assert.equal(await zero.locator('.product-card__lowstock').count(), 0);
      assert.equal(await zero.locator('.product-card__out').innerText(), 'ناموجود');
      const lowBoxes = await lowCard.evaluate(el => { const hint=el.querySelector('.product-card__lowstock').getBoundingClientRect(); const action=el.querySelector('[data-cart-control]').getBoundingClientRect(); return {hint:hint.bottom, action:action.top}; });
      assert.ok(lowBoxes.hint <= lowBoxes.action, 'Low-stock hint must not overlap catalog purchase controls.');
      await palettePage.goto(productUrl, { waitUntil: 'networkidle' });
      assert.equal(await palettePage.locator('form.add-to-cart button[type="submit"]').first().evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(126, 79, 184)', 'Add-to-cart stays lilac.');
      assert.match(await palettePage.locator('.product-gallery__main > img').getAttribute('src'), /img\/catalog\/p-perfume\.jpg/);
      assert.equal(await palettePage.locator('.product-gallery__main').evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(255, 255, 255)');
      assert.equal(await palettePage.locator('.product-gallery__main > img').evaluate(el => getComputedStyle(el).objectFit), 'contain');
      assert.ok(await palettePage.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Storefront must not overflow horizontally.');
    }
    // Footer credit has its own validated settings, not the shop support contacts.
    await palettePage.setViewportSize({ width: 390, height: 844 });
    await palettePage.goto(`${base}/`, { waitUntil: 'networkidle' });
    assert.equal(await palettePage.locator('.footer-tagline').count(), 0);
    assert.doesNotMatch(await palettePage.locator('.site-footer').innerText(), /ساخته‌شده با عشق در اهواز/);
    assert.equal(await palettePage.locator('.footer-copyright').evaluate(el => getComputedStyle(el).fontSize), '14px');
    assert.equal(await palettePage.locator('.footer-enamad img').count(), 0);
    assert.equal(await palettePage.locator('.footer-enamad').count(), 0, 'Enamad placeholder is hidden by default.');
    assert.equal(await palettePage.locator('.footer-links__icon .footer-icon--line').count(), 5);
    assert.ok(await palettePage.locator('.footer-links__icon .footer-icon--line').evaluateAll(icons => icons.every(icon => getComputedStyle(icon).stroke === 'rgb(232, 212, 176)')));
    assert.equal(await palettePage.locator('.footer-links__icon img').count(), 1);
    assert.equal(await palettePage.locator('.footer-links__icon img').evaluate(el => getComputedStyle(el).filter), 'none');
    assert.ok(await palettePage.locator('.footer-links__icon img').evaluateAll(imgs => imgs.every(img => img.complete && img.naturalWidth > 0)));
    assert.doesNotMatch(await palettePage.locator('.site-footer').innerText(), /اهواز، خیابان نادری، مجتمع تجاری گیسو، طبقه همکف/);
    assert.ok(await palettePage.evaluate(() => document.querySelector('.site-footer').getBoundingClientRect().top - document.querySelector('.assurance-section').getBoundingClientRect().bottom < 30));
    const makerButton = palettePage.locator('[data-maker-open]');
    await palettePage.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
    assert.ok(await makerButton.evaluate(el => el.getBoundingClientRect().bottom <= document.querySelector('.bottom-nav').getBoundingClientRect().top), 'Credit must clear mobile tabs at the page bottom.');
    await makerButton.click();
    assert.equal(await palettePage.locator('[data-maker-overlay]').isVisible(), true);
    assert.equal(await palettePage.locator('#maker-dialog').evaluate(el => getComputedStyle(el).animationDuration), '0.28s');
    await palettePage.locator('#maker-dialog').evaluate(el => Promise.all(el.getAnimations().map(animation => animation.finished)));
    assert.deepEqual(await palettePage.locator('#maker-dialog').evaluate(el => {
      const style = getComputedStyle(el), matrix = new DOMMatrixReadOnly(style.transform);
      return { overflow: style.overflowY, rotationY: matrix.m23, rotationZ: matrix.m32, scaleY: matrix.m22, scaleZ: matrix.m33 };
    }), { overflow: 'visible', rotationY: 0, rotationZ: 0, scaleY: 1, scaleZ: 1 });
    assert.equal(await palettePage.evaluate(() => document.documentElement.classList.contains('maker-open') && getComputedStyle(document.body).position === 'fixed'), true);
    assert.equal(await makerButton.getAttribute('aria-expanded'), 'true');
    assert.match(await palettePage.locator('#maker-dialog').innerText(), /راه‌های ارتباطی به‌زودی/);
    await palettePage.keyboard.press('Escape');
    assert.equal(await palettePage.locator('[data-maker-overlay]').isVisible(), false);
    assert.equal(await makerButton.getAttribute('aria-expanded'), 'false');
    assert.equal(await makerButton.evaluate(el => document.activeElement === el), true);
    await makerButton.click();
    await palettePage.locator('[data-maker-overlay]').click({ position: { x: 5, y: 5 } });
    assert.equal(await palettePage.locator('[data-maker-overlay]').isVisible(), false);
    await palettePage.emulateMedia({ reducedMotion: 'reduce' });
    await makerButton.click();
    assert.equal(await palettePage.locator('#maker-dialog').evaluate(el => getComputedStyle(el).animationName), 'none');
    await palettePage.locator('[data-maker-close]').click();
    assert.equal(await palettePage.locator('[data-maker-overlay]').isVisible(), false);
    await palettePage.emulateMedia({ reducedMotion: 'no-preference' });
    const owner = await context.newPage();
    await owner.goto(`${base}/malek/login`);
    await owner.locator('[name="username"]').fill(process.env.PHASE4A_OWNER_USERNAME);
    await owner.locator('[name="password"]').fill(process.env.PHASE4A_OWNER_PASSWORD);
    await Promise.all([owner.waitForURL(`${base}/malek`), owner.locator('form button[type="submit"]').click()]);
    const ownerForm = owner.locator('form[action="/malek/support"]');
    const footerFields = ['footer_slogan', 'shop_about', 'footer_trust', 'footer_tagline', 'footer_copyright', 'shop_address', 'shop_map_url', 'maker_telegram', 'maker_whatsapp', 'maker_instagram', 'maker_website'];
    const originalFooter = {};
    for (const name of footerFields) originalFooter[name] = await ownerForm.locator(`[name="${name}"]`).inputValue();
    const enamadCheckbox = ownerForm.locator('input[type="checkbox"][name="footer_enamad_visible"]');
    const originalEnamad = await enamadCheckbox.isChecked();
    await ownerForm.locator('[name="footer_slogan"]').fill('شعار آزمایشی');
    await ownerForm.locator('[name="shop_about"]').fill('معرفی آزمایشی');
    await ownerForm.locator('[name="footer_trust"]').fill('اعتماد آزمایشی');
    await ownerForm.locator('[name="footer_copyright"]').fill('حقوق آزمایشی');
    await ownerForm.locator('[name="shop_address"]').fill('اهواز، خیابان نادری، مجتمع تجاری گیسو، طبقه همکف');
    await ownerForm.locator('[name="shop_map_url"]').fill('https://example.com/map');
    await enamadCheckbox.check();
    await ownerForm.locator('[name="footer_tagline"]').fill('پیام تست فوتر');
    await ownerForm.locator('[name="maker_telegram"]').fill('@examplemaker');
    await ownerForm.locator('[name="maker_whatsapp"]').fill('09123456789');
    await ownerForm.locator('[name="maker_instagram"]').fill('@example_maker');
    await ownerForm.locator('[name="maker_website"]').fill('');
    await Promise.all([owner.waitForNavigation({ waitUntil: 'networkidle' }), ownerForm.locator('button').click()]);
    await palettePage.reload({ waitUntil: 'networkidle' });
    assert.equal(await palettePage.locator('.footer-tagline').count(), 0);
    assert.doesNotMatch(await palettePage.locator('.site-footer').innerText(), /پیام تست فوتر/);
    assert.equal(await ownerForm.locator('[name="footer_tagline"]').inputValue(), 'پیام تست فوتر', 'Owner setting remains saved.');
    assert.equal(await palettePage.locator('.footer-about-block h2').innerText(), 'شعار آزمایشی');
    assert.equal(await palettePage.locator('.footer-about').innerText(), 'معرفی آزمایشی');
    assert.equal(await palettePage.locator('.footer-trust-row p').innerText(), 'اعتماد آزمایشی');
    assert.match(await palettePage.locator('.footer-bottom').innerText(), /©\s*[۰-۹0-9]+ گیسو بیوتی — حقوق آزمایشی/);
    assert.equal(await palettePage.locator('.footer-map').count(), 0, 'Sample address must not produce a map card.');
    assert.doesNotMatch(await palettePage.locator('.site-footer').innerText(), /اهواز، خیابان نادری، مجتمع تجاری گیسو، طبقه همکف/);
    assert.ok(await palettePage.locator('.footer-enamad').evaluate(el => el.offsetWidth >= 64 && el.offsetHeight >= 64));
    assert.equal(await palettePage.locator('.footer-enamad img').count(), 0);

    await makerButton.click();
    assert.equal(await palettePage.locator('#maker-dialog a').filter({ hasText: 'وب‌سایت' }).count(), 0, 'Empty website is not rendered.');
    await palettePage.locator('[data-maker-close]').click();
    const websiteField = ownerForm.locator('[name="maker_website"]');
    assert.equal(await websiteField.getAttribute('type'), 'url');
    assert.equal(await websiteField.getAttribute('maxlength'), '300');
    await websiteField.fill('https://example.com/resume?lang=fa');
    await Promise.all([owner.waitForNavigation({ waitUntil: 'networkidle' }), ownerForm.locator('button').click()]);
    assert.equal(await websiteField.inputValue(), 'https://example.com/resume?lang=fa');
    await palettePage.reload({ waitUntil: 'networkidle' });
    await makerButton.click();
    const websiteLink = palettePage.locator('#maker-dialog a').filter({ hasText: 'وب‌سایت' });
    assert.equal(await websiteLink.getAttribute('href'), 'https://example.com/resume?lang=fa');
    assert.equal(await websiteLink.getAttribute('target'), '_blank');
    assert.equal(await websiteLink.getAttribute('rel'), 'noopener noreferrer');
    assert.ok(new URL(await websiteLink.locator('img').getAttribute('src'), base).pathname.endsWith('/icons/3d/globe.svg'));
    assert.deepEqual(await palettePage.locator('#maker-dialog a').evaluateAll(links => links.map(a => a.href)), ['https://t.me/examplemaker', 'https://wa.me/989123456789', 'https://instagram.com/example_maker/', 'https://example.com/resume?lang=fa']);
    assert.deepEqual(await palettePage.locator('#maker-dialog a').evaluateAll(links => links.map(a => [getComputedStyle(a).backgroundColor, getComputedStyle(a).color])), Array(4).fill(['rgb(255, 255, 255)', 'rgb(42, 22, 51)']));
    assert.equal(await palettePage.locator('#maker-dialog').evaluate(el => {
      const rules = [...document.styleSheets].flatMap(sheet => { try { return [...sheet.cssRules]; } catch { return []; } });
      return rules.some(rule => rule.selectorText === 'a.maker-dialog__channel:visited' && rule.style.color === 'rgb(42, 22, 51)' && rule.style.backgroundColor === 'rgb(255, 255, 255)');
    }), true, 'Visited channels retain the same colors.');
    await palettePage.locator('[data-maker-close]').click();
    await palettePage.setViewportSize({ width: 390, height: 300 });
    await makerButton.click();
    await palettePage.locator('#maker-dialog').evaluate(el => Promise.all(el.getAnimations().map(animation => animation.finished)));
    assert.equal(await palettePage.locator('.maker-dialog__list').evaluate(el => el.scrollHeight > el.clientHeight && getComputedStyle(el).overflowY === 'auto'), true);
    assert.ok(await palettePage.locator('#maker-dialog').evaluate(el => { const r = el.getBoundingClientRect(); return Math.abs((r.top + r.bottom) / 2 - innerHeight / 2) < 1 && r.top >= 0 && r.bottom <= innerHeight; }), 'Short viewport keeps dialog centered and visible.');
    await palettePage.locator('.maker-dialog__list').evaluate(el => { el.scrollTop = el.scrollHeight; });
    assert.ok(await palettePage.locator('.maker-dialog__list').evaluate(el => el.scrollTop > 0), 'Channel list scrolls internally.');
    await palettePage.locator('[data-maker-close]').click();
    await palettePage.setViewportSize({ width: 390, height: 844 });
    await makerButton.click();
    await palettePage.locator('[data-maker-close]').click();
    await ownerForm.locator('[name="shop_address"]').fill('اهواز، آدرس واقعی آزمون');
    await ownerForm.locator('[name="shop_map_url"]').fill('javascript:alert(1)');
    let mapError = await Promise.all([owner.waitForResponse(r => r.url().endsWith('/malek/support') && r.request().method() === 'POST'), ownerForm.locator('button').click()]);
    assert.equal(mapError[0].status(), 422, 'Invalid map URLs are rejected.');
    await palettePage.reload({ waitUntil: 'networkidle' });
    assert.equal(await palettePage.locator('.footer-map').count(), 0, 'Invalid settings do not partially save.');
    await ownerForm.locator('[name="shop_map_url"]').fill('https://example.com/map');
    await Promise.all([owner.waitForNavigation({ waitUntil: 'networkidle' }), ownerForm.locator('button').click()]);
    await palettePage.reload({ waitUntil: 'networkidle' });
    assert.match(await palettePage.locator('.footer-map').innerText(), /اهواز، آدرس واقعی آزمون/);
    assert.equal(await palettePage.locator('a.footer-map.map-link').getAttribute('href'), 'https://example.com/map');
    assert.equal(await palettePage.locator('.footer-map svg').count(), 1);
    assert.equal(await palettePage.locator('.footer-contact-block img[src$="/support.svg"]').count(), 0);
    assert.doesNotMatch(await palettePage.locator('.footer-contact-block').innerText(), /مشاهده موقعیت روی نقشه/);
    await ownerForm.locator('[name="shop_map_url"]').fill('');
    await Promise.all([owner.waitForNavigation({ waitUntil: 'networkidle' }), ownerForm.locator('button').click()]);
    await palettePage.reload({ waitUntil: 'networkidle' });
    assert.equal(await palettePage.locator('div.footer-map').count(), 1, 'Address is shown without a clickable link when map URL is empty.');
    assert.equal(await palettePage.locator('.map-link').count(), 0);
    assert.match(await palettePage.locator('.footer-map').innerText(), /اهواز، آدرس واقعی آزمون/);
    for (const invalid of ['javascript:alert(1)', 'https://example.com/a b', 'ftp://example.com']) {
      await websiteField.fill(invalid);
      await ownerForm.evaluate(form => { form.noValidate = true; });
      const response = await Promise.all([owner.waitForResponse(r => r.url().endsWith('/malek/support') && r.request().method() === 'POST'), ownerForm.locator('button').click()]);
      assert.equal(response[0].status(), 422, 'Invalid website rejected server-side.');
      await palettePage.reload({ waitUntil: 'networkidle' });
      await makerButton.click();
      assert.equal(await palettePage.locator('#maker-dialog a').filter({ hasText: 'وب‌سایت' }).getAttribute('href'), 'https://example.com/resume?lang=fa', 'Invalid website was not saved.');
      await palettePage.locator('[data-maker-close]').click();
    }
    await websiteField.fill('https://example.com/resume?lang=fa');
    await ownerForm.locator('[name="maker_telegram"]').fill('https://evil.example/test');
    const invalidResponse = await Promise.all([owner.waitForResponse(r => r.url().endsWith('/malek/support') && r.request().method() === 'POST'), ownerForm.locator('button').click()]);
    assert.equal(invalidResponse[0].status(), 422);
    await palettePage.reload({ waitUntil: 'networkidle' });
    await makerButton.click();
    assert.equal(await palettePage.locator('#maker-dialog a').first().getAttribute('href'), 'https://t.me/examplemaker', 'Invalid writes are atomic.');
    await palettePage.locator('[data-maker-close]').click();
    for (const name of footerFields) await ownerForm.locator(`[name="${name}"]`).fill(originalFooter[name]);
    await enamadCheckbox.setChecked(originalEnamad);
    await Promise.all([owner.waitForNavigation({ waitUntil: 'networkidle' }), ownerForm.locator('button').click()]);
    await owner.close();
    await palettePage.close();
    await page.goto(productUrl, { waitUntil: 'networkidle' });
    await page.locator('form.add-to-cart button[type="submit"]').first().waitFor();
    const originalCustomerToken = await page.locator('form.add-to-cart input[name="_token"]').first().inputValue();
    await page.evaluate(() => window.scrollTo(0, 120));
    await Promise.all([
      page.waitForResponse(r => r.url().includes('/cart/add') && r.request().method() === 'POST' && r.status() === 200),
      page.locator('form.add-to-cart button[type="submit"]').first().click(),
    ]);
    assert.equal(page.url(), productUrl, 'AJAX add-to-cart must keep the shopper on the current page without redirecting.');
    await page.locator('[data-toast-region] [data-flash-toast]').first().waitFor({ state: 'visible' });
    const mainControl = page.locator('.cart-action--lg[data-cart-control]');
    await mainControl.locator('[data-cart-stepper]').waitFor({ state: 'visible' });
    assert.equal(await mainControl.locator('[data-cart-add-form]').isVisible(), false, 'Add-to-cart button must hide once product is in cart.');
    assert.equal((await mainControl.locator('[data-cart-qty]').innerText()).trim(), '۱');
    assert.equal(await mainControl.locator('[data-cart-dec]').evaluate(el => el.classList.contains('is-remove')), true);
    await Promise.all([
      page.waitForResponse(r => r.url().includes('/cart/set') && r.request().method() === 'POST' && r.status() === 200),
      mainControl.locator('[data-cart-inc]').click(),
    ]);
    await mainControl.locator('[data-cart-qty]', { hasText: '۲' }).waitFor();
    await page.reload({ waitUntil: 'networkidle' });
    await mainControl.locator('[data-cart-stepper]').waitFor({ state: 'visible' });
    assert.equal((await mainControl.locator('[data-cart-qty]').innerText()).trim(), '۲', 'Stepper quantity must persist across reloads.');
    await Promise.all([
      page.waitForResponse(r => r.url().includes('/cart/set') && r.request().method() === 'POST' && r.status() === 200),
      mainControl.locator('[data-cart-dec]').click(),
    ]);
    await mainControl.locator('[data-cart-qty]', { hasText: '۱' }).waitFor();
    await Promise.all([
      page.waitForResponse(r => r.url().includes('/cart/set') && r.request().method() === 'POST' && r.status() === 200),
      mainControl.locator('[data-cart-dec]').click(),
    ]);
    await mainControl.locator('[data-cart-add-form]').waitFor({ state: 'visible' });
    assert.equal(await mainControl.locator('[data-cart-stepper]').isVisible(), false, 'Removing the last item must restore Add-to-Cart.');
    await Promise.all([
      page.waitForResponse(r => r.url().includes('/cart/add') && r.request().method() === 'POST' && r.status() === 200),
      mainControl.locator('[data-cart-add-form] button[type="submit"]').click(),
    ]);
    await mainControl.locator('[data-cart-stepper]').waitFor({ state: 'visible' });
    await page.goto(`${base}/product/dior-sauvage`, { waitUntil: 'networkidle' });
    await Promise.all([
      page.waitForResponse(r => r.url().includes('/cart/add') && r.request().method() === 'POST' && r.status() === 200),
      page.locator('form.add-to-cart button[type="submit"]').first().click(),
    ]);
    await page.goto(`${base}/product/chanel-coco-mademoiselle`, { waitUntil: 'networkidle' });
    await Promise.all([
      page.waitForResponse(r => r.url().includes('/cart/add') && r.request().method() === 'POST' && r.status() === 200),
      page.locator('form.add-to-cart button[type="submit"]').first().click(),
    ]);
    await page.goto(`${base}/cart`, { waitUntil: 'networkidle' });
    assert.match(await page.locator('body').innerText(), /ادکلن زنانه لانکوم لا وی است بل/);
    assert.match(await page.locator('body').innerText(), /۳ کالا در سبد شما/);

    const cookieName = process.env.PHP_SESSION_NAME || 'PHPSESSID';
    const getSessionId = async () => {
      const cookie = (await context.cookies(base)).find(item => item.name === cookieName);
      assert.ok(cookie && cookie.value, 'PHP session cookie is missing.');
      assert.ok(cookie.expires > Math.floor(Date.now() / 1000) + 20 * 86400, 'PHP session cookie should have a persistent multi-week lifetime.');
      return cookie.value;
    };
    const guestSession = await getSessionId();

    await page.goto(`${base}/admin/login`, { waitUntil: 'networkidle' });
    await page.locator('input[name="username"]').fill(username);
    await page.locator('input[name="password"]').fill(password);
    await Promise.all([
      page.waitForURL(`${base}/admin`),
      page.locator('form[action="/admin/login"] button[type="submit"]').click(),
    ]);
    assert.ok(await page.evaluate(() => parseFloat(getComputedStyle(document.body).fontSize) >= 14.5), 'Admin font must remain unchanged.');
    const adminSession = await getSessionId();
    assert.notEqual(adminSession, guestSession, 'Admin login did not rotate PHP session ID.');

    await page.setViewportSize({ width: 390, height: 844 });
    // Phase 10: the closed sidebar is never visible or hit-testable, and review HTML remains a single document.
    const reviewsResponse = await page.goto(`${base}/admin/reviews`, { waitUntil: 'networkidle' });
    assert.equal(reviewsResponse.status(), 200, 'Reviews must render successfully rather than a partial 503.');
    const reviewsHtml = await reviewsResponse.text();
    assert.equal((reviewsHtml.match(/<!doctype\s+html/gi) || []).length, 1, 'A failed render must not append a second document.');
    assert.doesNotMatch(reviewsHtml, /href\s*=\s*["']?\s*(?:<!doctype|%3c!doctype)/i, 'A link must never absorb the unavailable page.');
    assert.equal(await page.locator('h1').count(), 1);
    assert.equal(await page.locator('h1').innerText(), 'مدیریت دیدگاه‌ها');
    assert.equal(await page.locator('.review-tabs a').count(), 4);
    assert.equal(await page.locator('.review-tabs a.is-active').getAttribute('href'), '/admin/reviews?status=pending');
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Review tabs and cards must fit mobile.');
    const sidebar = page.locator('.panel-sidebar');
    assert.equal(await sidebar.isVisible(), false, 'Closed mobile sidebar must be hidden.');
    assert.equal(await sidebar.evaluate(el => getComputedStyle(el).pointerEvents), 'none', 'Closed sidebar cannot intercept taps.');
    assert.equal(await sidebar.locator('a').count(), 11, 'All navigation links are confined to the sidebar.');
    assert.ok(await sidebar.locator('a').evaluateAll(links => links.every(link => {
      const rect = link.getBoundingClientRect();
      return !rect.width || !rect.height || rect.right <= 0 || rect.left >= innerWidth;
    })), 'Closed sidebar links have no hit targets inside the viewport.');
    assert.ok(await page.locator('a').evaluateAll(links => links.every(link => {
      const href = link.getAttribute('href');
      return href && !/(?:<!doctype|%3c!doctype)/i.test(href);
    })), 'Every rendered admin link has a non-empty, well-formed href.');
    await page.locator('[data-panel-menu-open]').click();
    assert.equal(await sidebar.isVisible(), true, 'Menu opens on mobile.');
    assert.equal(await sidebar.evaluate(el => getComputedStyle(el).pointerEvents), 'auto');
    await page.keyboard.press('Escape');
    assert.equal(await sidebar.isVisible(), false, 'Escape closes the menu.');
    await page.locator('[data-panel-menu-open]').click();
    await page.locator('#panelOverlay').click({ position: { x: 5, y: 100 } });
    assert.equal(await sidebar.isVisible(), false, 'The overlay closes the menu.');
    await page.goto(`${base}/admin/reviews?status=approved&page=2`, { waitUntil: 'networkidle' });
    assert.equal(await page.locator('.review-tabs a.is-active').getAttribute('href'), '/admin/reviews?status=approved', 'Filter state reaches the view.');
    assert.equal(await page.locator('a[href="/admin/reviews?status=approved&page=1"]').count(), 1, 'Integer page number reaches pagination.');
    assert.doesNotMatch(await page.locator('body').innerText(), /سرویس موقتاً در دسترس نیست/);
    const noJsContext = await browser.newContext({ storageState: await context.storageState(), viewport: { width: 390, height: 844 }, javaScriptEnabled: false });
    try {
      const noJsPage = await noJsContext.newPage();
      await noJsPage.goto(`${base}/admin/reviews`, { waitUntil: 'networkidle' });
      assert.equal(await noJsPage.locator('.panel-sidebar').isVisible(), false, 'Sidebar remains hidden even before JS initializes.');
      assert.equal(await noJsPage.locator('.panel-sidebar').evaluate(el => getComputedStyle(el).pointerEvents), 'none');
    } finally { await noJsContext.close(); }
    const unknownAdmin = await page.goto(`${base}/admin/phase10-route-does-not-exist`, { waitUntil: 'networkidle' });
    assert.equal(unknownAdmin.status(), 404, 'Unknown admin paths retain the existing 404.');
    assert.equal(((await unknownAdmin.text()).match(/<!doctype\s+html/gi) || []).length, 1);
    await page.goto(`${base}/admin/coupons/new`, { waitUntil: 'networkidle' });
    assert.equal(await page.locator('input[type="datetime-local"]').count(), 0, 'Gregorian native inputs must be absent.');
    await page.locator('[data-jwp-trigger]').first().click();
    assert.equal(await page.locator('.jwp-dialog').count(), 1, 'Jalali picker opens.');
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'Picker must fit mobile viewport.');
    await page.locator('.jwp-dialog [data-confirm]').click();
    assert.match(await page.locator('input[name="starts_at"]').inputValue(), /^14\d\d\/\d\d\/\d\d \d\d:\d\d$/);
    await page.locator('.jwp-field').first().locator('[data-jwp-clear]').click();
    assert.equal(await page.locator('input[name="starts_at"]').inputValue(), '');
    await page.locator('input[name="code"]').fill('browser-۱۲');
    await page.locator('input[name="value"]').fill('۱۰');
    await Promise.all([page.waitForURL(`${base}/admin/coupons`), page.locator('form[action="/admin/coupons/save"] button[type="submit"]').click()]);
    const couponCard = page.locator('section.admin-card').filter({ hasText: 'BROWSER-12' });
    assert.equal(await couponCard.count(), 1, 'Normalized coupon must be listed.');
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'Coupons must fit a 390px viewport.');
    const couponDeleteConfirm = page.waitForEvent('dialog').then(dialog => dialog.accept());
    await Promise.all([page.waitForURL(`${base}/admin/coupons`), couponCard.locator('form[action$="/delete"] button').click()]);
    await couponDeleteConfirm;
    assert.equal(await page.locator('section.admin-card').filter({ hasText: 'BROWSER-12' }).count(), 0);
    await page.goto(`${base}/admin/products`, { waitUntil: 'networkidle' });
    assert.match(await page.locator('h1').innerText(), /محصولات/);
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'Admin product list should fit a 390px mobile viewport without page-level horizontal overflow.');
    const firstProduct = page.locator('.product-list tbody tr').first();
    assert.equal(await firstProduct.evaluate(el => getComputedStyle(el).display), 'block');
    for (const action of [firstProduct.locator('a'), firstProduct.locator('form button').first(), firstProduct.locator('form button').last()]) {
      assert.ok(await action.evaluate(el => el.getBoundingClientRect().height >= 44));
    }
    for (const suffix of ['toggle-active', 'purge-images']) {
      assert.equal(await page.evaluate(async suffix => (await fetch(`/admin/products/1/${suffix}`, { method: 'POST', credentials: 'same-origin' })).status, suffix), 419);
    }
    await page.goto(`${base}/admin/categories`, { waitUntil: 'networkidle' });
    assert.match(await page.locator('h1').innerText(), /دسته/);
    await page.goto(`${base}/admin/products/new`, { waitUntil: 'networkidle' });
    assert.ok(await page.locator('input[name="inventory_version"]').count());
    const csrfFailure = await page.evaluate(async () => (await fetch('/admin/categories/save', { method: 'POST', credentials: 'same-origin' })).status);
    assert.equal(csrfFailure, 419, 'Catalogue mutations must reject missing CSRF tokens.');
    const productCsrfFailure = await page.evaluate(async () => (await fetch('/admin/products/save', { method: 'POST', credentials: 'same-origin' })).status);
    assert.equal(productCsrfFailure, 419, 'Product mutations must reject missing CSRF tokens.');

    // Exercise the real product insert and update forms for Phase 4D fields.
    await page.locator('input[name="name"]').fill('Phase 4D CI product');
    assert.equal(await page.locator('input[name="sku"]').getAttribute('required'), null);
    assert.equal(await page.locator('input[name="sku"]').inputValue(), '');
    assert.equal(await page.locator('label.admin-label--sale').first().innerText(), 'قیمت تخفیف‌خورده (اختیاری)');
    await page.locator('select[name="category_id"]').selectOption('1');
    await page.locator('input[name="price_toman"]').fill('10000');
    await page.locator('input[name="stock"]').fill('2');
    await page.locator('textarea[name="short_description"]').fill('توضیح کوتاه اولیه');
    await page.locator('input[name="is_featured"]').check();
    await Promise.all([page.waitForURL(`${base}/admin/products`), page.locator('button[name="image_action"][value="keep"]').click()]);
    const newRow = page.locator('tr').filter({ hasText: 'Phase 4D CI product' });
    await newRow.locator('a').click();
    const generatedSku = await page.locator('input[name="sku"]').inputValue();
    assert.match(generatedSku, /^GS[0-9A-F]{8}$/);
    assert.notEqual(await page.locator('input[name="sku"]').getAttribute('required'), null);
    assert.equal(await page.locator('textarea[name="short_description"]').inputValue(), 'توضیح کوتاه اولیه');
    assert.ok(await page.locator('input[name="is_featured"]').isChecked());
    await page.locator('textarea[name="short_description"]').fill('توضیح کوتاه ویرایش‌شده');
    await page.locator('input[name="is_featured"]').uncheck();
    const phase4dUrl = page.url();
    await Promise.all([page.waitForURL(`${base}/admin/products`), page.locator('button[name="image_action"][value="keep"]').click()]);
    await page.goto(phase4dUrl, { waitUntil: 'networkidle' });
    assert.equal(await page.locator('textarea[name="short_description"]').inputValue(), 'توضیح کوتاه ویرایش‌شده');
    assert.equal(await page.locator('input[name="is_featured"]').isChecked(), false);
    assert.equal(await page.locator('input[name="sku"]').inputValue(), generatedSku, 'Edit must retain the generated SKU.');
    const addVariant = page.locator('details').filter({ has: page.locator('summary', { hasText: 'افزودن تنوع جدید' }) });
    await addVariant.locator('summary').click();
    const guide = addVariant.locator('[data-variant-guide]');
    assert.equal(await guide.locator('[name="variant_option_name"]').inputValue(), 'حجم');
    assert.equal(await guide.locator('[name="variant_unit"]').inputValue(), 'میلی‌لیتر');
    assert.equal(await guide.locator('[data-variant-unit-row]').isVisible(), true);
    await guide.locator('[name="variant_option_name"]').selectOption('رنگ');
    assert.equal(await guide.locator('[data-variant-unit-row]').isVisible(), false);
    await guide.locator('[name="variant_option_name"]').selectOption('حجم');
    await guide.locator('[name="variant_label"]').fill('50');
    await addVariant.locator('[name="variant_price_toman"]').fill('10000');
    await addVariant.locator('[name="variant_stock"]').fill('2');
    await Promise.all([page.waitForURL(phase4dUrl), addVariant.getByRole('button', { name: 'افزودن این گزینه' }).click()]);
    assert.match(await page.locator('body').innerText(), /حجم: 50 میلی‌لیتر/);
    const editVariant = page.locator('.admin-variant-row').filter({ hasText: 'حجم: 50 میلی‌لیتر' });
    await editVariant.locator('summary').click();
    assert.equal(await editVariant.locator('[name="variant_label"]').inputValue(), '50');
    assert.equal(await editVariant.locator('[name="variant_unit"]').inputValue(), 'میلی‌لیتر');
    await Promise.all([page.waitForURL(phase4dUrl), editVariant.getByRole('button', { name: 'ذخیره تنوع' }).click()]);
    assert.match(await page.locator('body').innerText(), /حجم: 50 میلی‌لیتر/);


    // Purge on the disposable product without deleting the product or changing activation.
    await page.goto(phase4dUrl, { waitUntil: 'networkidle' });
    await page.locator('input[name="main_image"]').setInputFiles(process.env.PHASE4B_TEST_PNG);
    await Promise.all([page.waitForURL(`${base}/admin/products`), page.locator('button[name="image_action"][value="keep"]').click()]);
    await page.goto(phase4dUrl, { waitUntil: 'networkidle' });
    const purgeImageUrl = await page.locator('img[alt="Phase 4D CI product"]').first().getAttribute('src');
    const purgeDiskPath = require('node:path').join(__dirname, '../../public', new URL(purgeImageUrl, base).pathname);
    assert.ok(fs.existsSync(purgeDiskPath));
    await page.goto(`${base}/admin/products?q=Phase+4D+CI+product&filter=all&page=1`, { waitUntil: 'networkidle' });
    const purgeRow = page.locator('tr').filter({ hasText: 'Phase 4D CI product' });
    const purgeConfirm = page.waitForEvent('dialog').then(dialog => dialog.accept());
    await Promise.all([page.waitForURL(/\/admin\/products\?filter=all&q=Phase/), purgeRow.locator('form[action$="/purge-images"] button').click(), purgeConfirm]);
    assert.equal(await purgeRow.count(), 1);
    assert.match(await purgeRow.innerText(), /فعال/);
    assert.equal(fs.existsSync(purgeDiskPath), false);
    await page.goto(phase4dUrl, { waitUntil: 'networkidle' });
    assert.equal(await page.locator('img[alt="Phase 4D CI product"]').count(), 0);

    // Disposable 45-row search ensures the tested row really is on page three.
    const fixtures = mode => {
      const result = spawnSync('php', ['tests/support/phase25-browser-fixtures.php', mode], { encoding: 'utf8', env: { ...process.env, PHASE4A_TEST_HTTP: 'YES' } });
      assert.equal(result.status, 0, `Phase 25 fixtures ${mode}: ${result.stderr}`);
    };
    fixtures('create');
    try {
      await page.goto(`${base}/admin/products?q=Phase25+fixture&filter=all&page=3`, { waitUntil: 'networkidle' });
      const lastPageRow = page.locator('tr').filter({ hasText: 'Phase25 fixture 00' });
      assert.equal(await lastPageRow.count(), 1);
      const cover = lastPageRow.locator('.admin-product-cover img');
      assert.equal(await cover.getAttribute('alt'), 'Phase25 fixture 00');
      assert.equal(await cover.getAttribute('loading'), 'lazy');
      assert.match(await cover.getAttribute('src'), /^\/uploads\/catalog\/revival\/phase25-fixture\.jpg/);
      assert.deepEqual(await cover.evaluate(el => { const r = el.getBoundingClientRect(); return [r.width, r.height, getComputedStyle(el).objectFit, getComputedStyle(el.parentElement).borderRadius, getComputedStyle(el.parentElement).backgroundColor]; }), [56, 56, 'contain', '8px', 'rgb(255, 255, 255)']);
      assert.equal(await page.locator('tr').filter({ hasText: 'Phase25 fixture 01' }).locator('.admin-product-cover--empty img').count(), 0, 'A missing image does not produce a broken img.');
      const emptyCover = page.locator('tr').filter({ hasText: 'Phase25 fixture 04' }).locator('.admin-product-cover--empty');
      assert.equal(await emptyCover.locator('img').count(), 0, 'No image gets a placeholder.');
      assert.equal(await emptyCover.evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(229, 229, 229)');
      assert.match(await page.locator('tr').filter({ hasText: 'Phase25 fixture 02' }).locator('.admin-product-cover img').getAttribute('src'), /\/assets\/img\/noacne\/phase26-test\.jpg/);
      assert.match(await page.locator('tr').filter({ hasText: 'Phase25 fixture 03' }).locator('.admin-product-cover img').getAttribute('src'), /^\/uploads\/products\/a{64}\.jpg/);
      await page.setViewportSize({ width: 899, height: 844 });
      assert.deepEqual(await cover.evaluate(el => { const r = el.getBoundingClientRect(); return [r.width, r.height]; }), [48, 48]);
      await page.setViewportSize({ width: 1280, height: 844 });
      assert.deepEqual(await cover.evaluate(el => { const r = el.getBoundingClientRect(); return [r.width, r.height]; }), [72, 72]);
      const desktopLayout = await lastPageRow.evaluate(row => {
        const name = row.querySelector('.admin-product-name');
        const text = name.lastElementChild.getBoundingClientRect();
        const sku = row.cells[1].getBoundingClientRect();
        const cover = row.querySelector('.admin-product-cover').getBoundingClientRect();
        const actions = [...row.lastElementChild.querySelectorAll('a, button')].map(el => el.getBoundingClientRect());
        return { gap: text.left - sku.right, nameWidth: row.cells[0].getBoundingClientRect().width,
          alignment: Math.abs((cover.top + cover.bottom) / 2 - (text.top + text.bottom) / 2),
          height: row.getBoundingClientRect().height, actions: actions.map(r => ({ top: r.top, height: r.height })) };
      });
      assert.ok(desktopLayout.gap < 80 && desktopLayout.gap >= 0, `Name and SKU must stay close: ${desktopLayout.gap}`);
      assert.ok(desktopLayout.nameWidth <= 28 * 16 + 24, 'Name column must be bounded.');
      assert.ok(desktopLayout.alignment < 1, 'Name and cover are vertically centered.');
      assert.ok(desktopLayout.height <= 86, `A single-line row stays compact: ${JSON.stringify(desktopLayout)}`);
      assert.equal(desktopLayout.actions.length, 3);
      assert.ok(desktopLayout.actions.every(r => Math.abs(r.top - desktopLayout.actions[0].top) < 1 && r.height >= 44), 'All three actions share one row and remain tappable.');
      await page.setViewportSize({ width: 390, height: 844 });
      const contextMatches = url => { const p = new URL(url).searchParams; return p.get('page') === '3' && p.get('filter') === 'all' && p.get('q') === 'Phase25 fixture'; };
      await Promise.all([page.waitForURL(contextMatches), lastPageRow.locator('form[action$="/toggle-active"] button').click()]);
      assert.equal(await lastPageRow.locator('.admin-badge--neutral').innerText(), 'غیرفعال');
      const dialog = page.waitForEvent('dialog').then(d => d.accept());
      await Promise.all([page.waitForURL(contextMatches), lastPageRow.locator('form[action$="/purge-images"] button').click(), dialog]);
      assert.equal(await lastPageRow.count(), 1);
      assert.equal(await lastPageRow.locator('.admin-product-cover--empty img').count(), 0, 'Purging produces an empty cover.');
      assert.equal(await lastPageRow.locator('.admin-badge--neutral').innerText(), 'غیرفعال');
      assert.equal(fs.existsSync(require('node:path').join(__dirname, '../../public/uploads/catalog/revival/phase25-fixture.jpg')), false);
      await lastPageRow.locator('a').click();
      assert.equal(await page.locator('[name="return_page"]').inputValue(), '3');
      assert.equal(await page.locator('[name="return_q"]').inputValue(), 'Phase25 fixture');
      await Promise.all([page.waitForURL(contextMatches), page.locator('button[name="image_action"][value="keep"]').click()]);
    } finally { fixtures('cleanup'); }

    // Phase 28: product sale price and percentage are synchronized before save.
    await page.goto(`${base}/admin/homepage`, { waitUntil: 'networkidle' });
    assert.equal(await page.locator('.admin-tabs a[href*="tab=deals"]').count(), 0);
    await page.locator('[data-panel-menu-open]').click();
    await Promise.all([page.waitForURL(`${base}/admin/deals`), page.locator('.panel-sidebar a[href="/admin/deals"]').click()]);
    assert.match(await page.locator('h1').innerText(), /تخفیف ویژه/);
    const legacy = await page.request.get(`${base}/admin/homepage/deals/new`, { maxRedirects: 0 });
    assert.equal(legacy.status(), 302);
    assert.equal(legacy.headers().location, '/admin/deals');
    await page.goto(`${base}/admin/products/new`, { waitUntil: 'networkidle' });
    await page.locator('input[name="name"]').fill('Phase28 Ormus test');
    await page.locator('select[name="category_id"]').selectOption('1');
    await page.locator('input[name="price_toman"]').fill('100000');
    await page.locator('input[name="stock"]').fill('3');
    await page.locator('input[name="brand"]').fill('اورموس');
    await Promise.all([page.waitForURL(`${base}/admin/products`), page.locator('button[name="image_action"][value="keep"]').click()]);
    await page.goto(`${base}/admin/deals/new`, { waitUntil: 'networkidle' });
    await page.locator('[data-deal-product]').selectOption({ label: 'Phase28 Ormus test' });
    assert.equal(await page.locator('[data-deal-price]').inputValue(), '100000');
    await page.locator('[data-deal-percent]').fill('20');
    assert.equal(await page.locator('[data-deal-sale]').inputValue(), '80000');
    await page.locator('[data-deal-sale]').fill('80000');
    assert.equal(await page.locator('[data-deal-percent]').inputValue(), '20');
    await page.locator('form[action="/admin/deals/save"]').evaluate(form => { form.querySelector('[name="starts_at"]').value='2026-01-01T00:00'; form.querySelector('[name="ends_at"]').value='2099-01-01T00:00'; });
    await Promise.all([page.waitForURL(`${base}/admin/deals`), page.locator('form[action="/admin/deals/save"] button[type="submit"], form[action="/admin/deals/save"] button:not([type])').last().click()]);
    assert.match(await page.locator('article').filter({ hasText: 'Phase28 Ormus test' }).innerText(), /۸۰٬۰۰۰/);
    await page.goto(`${base}/`, { waitUntil: 'networkidle' });
    const ormus = page.locator('.home-brands__item[aria-label="اورموس"]');
    assert.equal(await ormus.count(), 1);
    const logos = page.locator('.home-brands__item img');
    assert.equal(await logos.count(), 4);
    for (const logo of await logos.all()) {
      await logo.scrollIntoViewIfNeeded();
      await logo.evaluate(img => img.decode());
      assert.ok(await logo.evaluate(img => img.naturalWidth > 0), 'Brand logo must load');
    }
    assert.equal(await page.locator('.home-brands__initial').count(), 0);
    // Phase 30: in RTL, both ends of the swipeable rail remain completely reachable.
    const brandRail = page.locator('.home-brands__rail');
    const brandItems = brandRail.locator('.home-brands__item');
    const logoSize = await ormus.locator('img').evaluate(img => ({ width: img.naturalWidth, height: img.naturalHeight, fit: getComputedStyle(img).objectFit }));
    assert.ok(logoSize.width > logoSize.height * 3 && logoSize.fit === 'contain', 'ORMUS is a readable wordmark, not a square.');
    for (const width of [320, 360, 390, 430]) {
      await page.setViewportSize({ width, height: 844 });
      const sizes = await brandRail.evaluate(el => ({ paddingStart: parseFloat(getComputedStyle(el).paddingInlineStart), paddingEnd: parseFloat(getComputedStyle(el).paddingInlineEnd), scrollStart: parseFloat(getComputedStyle(el).scrollPaddingInlineStart), scrollEnd: parseFloat(getComputedStyle(el).scrollPaddingInlineEnd), overflow: el.scrollWidth > el.clientWidth }));
      assert.ok(sizes.paddingStart > 0 && sizes.paddingEnd > 0 && sizes.scrollStart > 0 && sizes.scrollEnd > 0 && sizes.overflow, 'RTL rail keeps scroll and padded edges.');
      for (const item of [brandItems.first(), brandItems.last()]) {
        await item.scrollIntoViewIfNeeded();
        const bounds = await item.evaluate(el => { const item = el.getBoundingClientRect(), rail = el.parentElement.getBoundingClientRect(); return { left: item.left - rail.left, right: rail.right - item.right, width: item.width }; });
        assert.ok(bounds.left >= -1 && bounds.right >= -1, `End logo must be fully visible at ${width}px: ${JSON.stringify(bounds)}`);
        assert.ok(bounds.width >= 110 && bounds.width <= 130, 'Mobile logo tile is 110–130px.');
      }
      const spacing = await page.evaluate(() => {
        const deal = document.querySelector('.deals-section').getBoundingClientRect();
        const brand = document.querySelector('.home-brands').getBoundingClientRect();
        const logo = document.querySelector('.home-brands__item').getBoundingClientRect();
        const newest = document.querySelector('#newestTitle').getBoundingClientRect();
        return { before: brand.top - deal.bottom, after: newest.top - logo.bottom };
      });
      assert.ok(spacing.before >= 24 && spacing.before <= 32 && spacing.after >= 24 && spacing.after <= 32, `Brand section is distinct: ${JSON.stringify(spacing)}`);
      assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Brand rail must not overflow the page.');
    }
    await page.setViewportSize({ width: 390, height: 844 });
    await Promise.all([page.waitForURL(/\/products\?brand=/), ormus.click()]);
    assert.equal(new URL(page.url()).searchParams.get('brand'), 'اورموس');
    assert.match(await page.locator('body').innerText(), /Phase28 Ormus test/);

    const productEditUrl = `${base}/admin/products/1`;
    const uploadFixture = key => {
      const filePath = process.env[key];
      assert.ok(filePath && fs.existsSync(filePath), `Missing isolated upload fixture ${key}`);
      return filePath;
    };
    await page.goto(productEditUrl, { waitUntil: 'networkidle' });
    const originalImageUrl = await page.locator('img[alt="ادکلن زنانه لانکوم لا وی است بل"]').first().getAttribute('src');
    await page.locator('input[name="main_image"]').setInputFiles(uploadFixture('PHASE4B_TEST_PNG'));
    await Promise.all([
      page.waitForURL(`${base}/admin/products`),
      page.locator('button[name="image_action"][value="keep"]').click(),
    ]);
    await page.goto(productEditUrl, { waitUntil: 'networkidle' });
    let managedImageUrl = await page.locator('img[alt="ادکلن زنانه لانکوم لا وی است بل"]').first().getAttribute('src');
    assert.ok(new URL(managedImageUrl, base).pathname.startsWith('/uploads/products/'), 'asset() must resolve managed image paths to the stable /uploads tree.');
    const imageResponse = await page.request.get(new URL(managedImageUrl, base).href);
    assert.equal(imageResponse.status(), 200);
    assert.match(imageResponse.headers()['content-type'], /image\/jpeg/);
    assert.notEqual(managedImageUrl, originalImageUrl, 'Successful replacement must change only the primary image.');

    // Add and delete an extra image through its separate CSRF-protected forms.
    const galleryCount = await page.locator('form[action$="/delete"]').count();
    await page.locator('input[name="gallery_image"]').setInputFiles(uploadFixture('PHASE4B_TEST_PNG'));
    await Promise.all([page.waitForURL(productEditUrl), page.locator('form[action$="/gallery/add"] button').click()]);
    assert.equal(await page.locator('form[action$="/delete"]').count(), galleryCount + 1);
    const addedGalleryUrl = await page.locator('.admin-gallery-grid img').last().getAttribute('src');
    const managedDiskPath = url => require('node:path').join(__dirname, '../../public', new URL(url, base).pathname);
    assert.ok(fs.existsSync(managedDiskPath(addedGalleryUrl)));
    const galleryDialog = page.waitForEvent('dialog').then(dialog => dialog.accept());
    await Promise.all([page.waitForURL(productEditUrl), page.locator('form[action$="/delete"]').last().locator('button').click()]);
    await galleryDialog;
    assert.equal(await page.locator('form[action$="/delete"]').count(), galleryCount);
    assert.equal(fs.existsSync(managedDiskPath(addedGalleryUrl)), false, 'Deleted gallery file must be removed from disk.');


    await page.locator('input[name="main_image"]').setInputFiles(uploadFixture('PHASE4B_TEST_BAD_IMAGE'));
    await Promise.all([page.waitForURL(productEditUrl), page.locator('button[name="image_action"][value="keep"]').click()]);
    assert.match(await page.locator('body').innerText(), /فقط تصویر JPEG، PNG یا WebP/);
    assert.equal(await page.locator('img[alt="ادکلن زنانه لانکوم لا وی است بل"]').first().getAttribute('src'), managedImageUrl, 'Invalid MIME must preserve the previous image.');

    await page.locator('input[name="main_image"]').setInputFiles(uploadFixture('PHASE4B_TEST_OVERSIZE'));
    await Promise.all([page.waitForURL(productEditUrl), page.locator('button[name="image_action"][value="keep"]').click()]);
    assert.match(await page.locator('body').innerText(), /حجم تصویر باید حداکثر ۵ مگابایت باشد/);
    assert.equal(await page.locator('img[alt="ادکلن زنانه لانکوم لا وی است بل"]').first().getAttribute('src'), managedImageUrl, 'Oversize upload must preserve the previous image.');

    await page.locator('input[name="sku"]').fill('PRF-002');
    await page.locator('input[name="main_image"]').setInputFiles(uploadFixture('PHASE4B_TEST_JPEG'));
    await Promise.all([page.waitForURL(productEditUrl), page.locator('button[name="image_action"][value="keep"]').click()]);
    assert.match(await page.locator('body').innerText(), /SKU تکراری است/);
    assert.equal(await page.locator('img[alt="ادکلن زنانه لانکوم لا وی است بل"]').first().getAttribute('src'), managedImageUrl, 'DB failure must preserve the previous primary image.');

    await page.locator('input[name="main_image"]').setInputFiles(uploadFixture('PHASE4B_TEST_WEBP'));
    await Promise.all([page.waitForURL(`${base}/admin/products`), page.locator('button[name="image_action"][value="keep"]').click()]);
    assert.equal(fs.existsSync(managedDiskPath(managedImageUrl)), false, 'Replaced unreferenced file must be removed from disk.');
    await page.goto(productEditUrl, { waitUntil: 'networkidle' });
    const replacedWebpUrl = await page.locator('img[alt="ادکلن زنانه لانکوم لا وی است بل"]').first().getAttribute('src');
    assert.notEqual(replacedWebpUrl, managedImageUrl, 'Valid WebP replacement must atomically replace the cover.');
    await page.goto(productUrl, { waitUntil: 'networkidle' });
    assert.equal(await page.locator('.product-gallery__thumbs .product-gallery__thumb').count(), 2, 'Replacing the cover must preserve the secondary gallery image.');
    assert.equal(fs.existsSync(managedDiskPath(managedImageUrl)), false);
    await page.goto(productEditUrl, { waitUntil: 'networkidle' });
    const deleteDialog = page.waitForEvent('dialog').then(dialog => dialog.accept());
    await Promise.all([page.waitForURL(`${base}/admin/products`), page.locator('button[name="image_action"][value="delete"]').click()]);
    await deleteDialog;
    assert.equal(fs.existsSync(managedDiskPath(replacedWebpUrl)), false, 'Deleted cover file must be removed from disk.');
    await page.goto(productEditUrl, { waitUntil: 'networkidle' });
    const galleryFallbackUrl = await page.locator('img[alt="ادکلن زنانه لانکوم لا وی است بل"]').first().getAttribute('src');
    assert.ok(new URL(galleryFallbackUrl, base).pathname.endsWith('/assets/icons/3d/sparkle.svg'), 'Deleting the cover must leave the secondary gallery image intact.');
    await page.goto(productUrl, { waitUntil: 'networkidle' });
    assert.equal(await page.locator('.product-gallery__thumbs .product-gallery__thumb').count(), 0, 'Only the primary row was deleted; the retained gallery row becomes the sole image.');

    const duplicateProduct = await context.newPage();
    await duplicateProduct.goto(`${base}/admin/products/new`, { waitUntil: 'networkidle' });
    await duplicateProduct.locator('input[name="name"]').fill('CI duplicate SKU should not persist');
    await duplicateProduct.locator('select[name="category_id"]').selectOption('1');
    await duplicateProduct.locator('input[name="sku"]').fill('PRF-001');
    await duplicateProduct.locator('input[name="price_toman"]').fill('100');
    await duplicateProduct.locator('input[name="stock"]').fill('1');
    await Promise.all([duplicateProduct.waitForURL(`${base}/admin/products/new`), duplicateProduct.locator('form[action="/admin/products/save"] button[type="submit"]').click()]);
    assert.match(await duplicateProduct.locator('body').innerText(), /SKU تکراری است یا دستهٔ انتخاب‌شده معتبر نیست/);
    await duplicateProduct.goto(`${base}/admin/products/new`, { waitUntil: 'networkidle' });
    assert.equal(await duplicateProduct.locator('input[name="main_image"][accept="image/jpeg,image/png,image/webp"]').count(), 1, 'The admin must expose the explicitly bounded image uploader.');
    const invalidStockResponse = await duplicateProduct.evaluate(async () => {
      const token = document.querySelector('input[name="_admin_token"]').value;
      const body = new URLSearchParams({ _admin_token: token, id: '0', name: 'invalid stock fixture', category_id: '1', sku: 'CI-INVALID-STOCK', price_toman: '100', stock: '-1' });
      const response = await fetch('/admin/products/save', { method: 'POST', credentials: 'same-origin', body });
      return { status: response.status, body: await response.text() };
    });
    assert.equal(invalidStockResponse.status, 200);
    await duplicateProduct.goto(`${base}/admin/products?q=CI-INVALID-STOCK`, { waitUntil: 'networkidle' });
    assert.equal(await duplicateProduct.locator('tbody tr').count(), 0, 'Negative stock input must not create a product.');
    await duplicateProduct.close();

    await page.goto(`${base}/admin/products/2`, { waitUntil: 'networkidle' });
    await page.locator('form[action="/admin/products/save"] input[name="is_active"]').uncheck();
    await Promise.all([page.waitForURL(`${base}/admin/products`), page.locator('button[name="image_action"][value="keep"]').click()]);
    await page.goto(`${base}/cart`, { waitUntil: 'networkidle' });
    assert.match(await page.locator('body').innerText(), /۳ کالا در سبد شما/, 'Inactive item quantities remain counted until the shopper removes them.');
    assert.doesNotMatch(await page.locator('body').innerText(), /عطر مردانه دیور ساواج/);
    const hiddenDior = page.locator('.cart-item').filter({ hasText: 'کالای غیرفعال یا پنهان' }).first();
    const hiddenDiorId = await hiddenDior.locator('input[name="item_id"]').inputValue();
    const hiddenDiorCsrf = await hiddenDior.locator('input[name="_token"]').first().inputValue();
    assert.match(await page.locator('.cart-summary__total strong').innerText(), /۸٬۷۸۰٬۰۰۰ تومان/, 'Unavailable product value must be excluded from the total.');
    const hiddenEdit = await page.evaluate(async ({ itemId, token }) => {
      const body = new URLSearchParams({ _token: token, item_id: itemId, quantity: '2', return_to: '/cart' });
      const response = await fetch('/cart/update', { method: 'POST', credentials: 'same-origin', body });
      return response.status;
    }, { itemId: hiddenDiorId, token: hiddenDiorCsrf });
    assert.equal(hiddenEdit, 200);
    await page.goto(`${base}/cart`, { waitUntil: 'networkidle' });
    assert.match(await page.locator('.cart-item').filter({ hasText: 'کالای غیرفعال یا پنهان' }).first().innerText(), /تعداد نگه‌داشته‌شده: ۱/);
    await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), hiddenDior.locator('form[action="/cart/remove"] button').click()]);
    assert.match(await page.locator('body').innerText(), /۲ کالا در سبد شما/);
    assert.match(await page.locator('body').innerText(), /ادکلن زنانه لانکوم لا وی است بل/);
    await page.goto(`${base}/admin/products/2`, { waitUntil: 'networkidle' });
    await page.locator('form[action="/admin/products/save"] input[name="is_active"]').check();
    await Promise.all([page.waitForURL(`${base}/admin/products`), page.locator('button[name="image_action"][value="keep"]').click()]);

    const staleEditor = await context.newPage();
    await staleEditor.goto(productEditUrl, { waitUntil: 'networkidle' });
    for (const stock of [0, 1, 2, 3, 4, 5, 6]) {
      await page.goto(productEditUrl, { waitUntil: 'networkidle' });
      if (stock === 0) await page.locator('form[action="/admin/products/save"]').evaluate(form => {
        const forged = document.createElement('input'); forged.type = 'hidden'; forged.name = 'slug'; forged.value = 'attacker-forged-slug'; form.appendChild(forged);
      });
      await page.locator('form[action="/admin/products/save"] input[name="stock"]').fill(String(stock));
      await Promise.all([
        page.waitForURL(`${base}/admin/products`),
        page.locator('form[action="/admin/products/save"] button[name="image_action"][value="keep"]').click(),
      ]);
      await page.goto(`${base}/product/lancome-la-vie-est-belle`, { waitUntil: 'networkidle' });
      const detail = await page.locator('.product-info__meta').innerText();
      if (stock === 0) assert.match(detail, /ناموجود/);
      else if (stock <= 3) assert.match(detail, new RegExp(`فقط ${['','۱','۲','۳'][stock]} عدد موجود`));
      else assert.doesNotMatch(detail, /فقط [۰-۹]+ عدد موجود/);
      await page.goto(`${base}/products`, { waitUntil: 'networkidle' });
      const productCard = page.locator('.product-card').filter({ hasText: 'ادکلن زنانه لانکوم لا وی است بل' }).first();
      if (stock > 0 && stock <= 5) assert.equal(await productCard.locator('.product-card__lowstock').innerText(), `فقط ${['','۱','۲','۳','۴','۵'][stock]} عدد`);
      else assert.equal(await productCard.locator('.product-card__lowstock').count(), 0);
      if (stock === 0) assert.match(await productCard.innerText(), /ناموجود/);
      await page.goto(`${base}/`, { waitUntil: 'networkidle' });
      const homeCard = page.locator('.home-product-card').filter({ hasText: 'ادکلن زنانه لانکوم لا وی است بل' }).first();
      if (stock > 0 && stock <= 5) assert.equal(await homeCard.locator('.product-card__lowstock').innerText(), `فقط ${['','۱','۲','۳','۴','۵'][stock]} عدد`);
      else assert.equal(await homeCard.locator('.product-card__lowstock').count(), 0);
      if (stock === 0) {
        assert.match(await homeCard.innerText(), /ناموجود/);
        const forgedSlug = await page.goto(`${base}/product/attacker-forged-slug`, { waitUntil: 'networkidle' });
        assert.equal(forgedSlug.status(), 404, 'Submitted slug tampering must be ignored by the server.');
      }
    }
    await page.goto(productEditUrl, { waitUntil: 'networkidle' });
    await page.locator('form[action="/admin/products/save"] input[name="stock"]').fill('1');
    await Promise.all([page.waitForURL(`${base}/admin/products`), page.locator('form[action="/admin/products/save"] button[name="image_action"][value="keep"]').click()]);
    await staleEditor.locator('form[action="/admin/products/save"] input[name="stock"]').fill('2');
    await Promise.all([staleEditor.waitForURL(productEditUrl), staleEditor.locator('form[action="/admin/products/save"] button[name="image_action"][value="keep"]').click()]);
    assert.match(await staleEditor.locator('body').innerText(), /تعارض ویرایش/);
    await staleEditor.close();
    await page.goto(productEditUrl, { waitUntil: 'networkidle' });
    await page.locator('form[action="/admin/products/save"] input[name="stock"]').fill('8');
    await Promise.all([page.waitForURL(`${base}/admin/products`), page.locator('form[action="/admin/products/save"] button[name="image_action"][value="keep"]').click()]);

    await page.goto(`${base}/admin/categories/new`, { waitUntil: 'networkidle' });
    await page.locator('input[name="name"]').fill('Phase 4B child category');
    await page.locator('select[name="parent_id"]').selectOption('1');
    await Promise.all([page.waitForURL(`${base}/admin/categories`), page.locator('form[action="/admin/categories/save"] button[type="submit"]').click()]);
    const childRow = page.locator('tbody tr').filter({ hasText: 'Phase 4B child category' });
    const childUrl = await childRow.locator('a').getAttribute('href');
    const childId = Number(new URL(childUrl, base).pathname.split('/').pop());
    assert.ok(childId > 0, 'Child category fixture must be created.');

    await page.goto(`${base}/admin/categories/1`, { waitUntil: 'networkidle' });
    await page.locator('select[name="parent_id"]').selectOption(String(childId));
    await Promise.all([page.waitForURL(/\/admin\/categories\/save$/), page.locator('form[action="/admin/categories/save"] button[type="submit"]').click()]);
    assert.match(await page.locator('body').innerText(), /چرخهٔ والد\/فرزند/);
    await page.locator('select[name="parent_id"]').selectOption('');
    await Promise.all([page.waitForURL(`${base}/admin/categories`), page.locator('form[action="/admin/categories/save"] button[type="submit"]').click()]);

    await page.goto(`${base}/admin/categories/1`, { waitUntil: 'networkidle' });
    const categoryInvalid = await page.evaluate(async () => {
      const token=document.querySelector('input[name="_admin_token"]').value;
      const form=new URLSearchParams({_admin_token:token,id:'1',name:'عطر و ادکلن',parent_id:'',is_active:'1',description:'x'.repeat(10001)});
      const response=await fetch('/admin/categories/save',{method:'POST',credentials:'same-origin',body:form});
      return {status:response.status,body:await response.text()};
    });
    assert.equal(categoryInvalid.status,422);
    assert.match(categoryInvalid.body,/توضیحات حداکثر/,'Oversized category description must show an inline form error.');
    const missingCategory = await page.evaluate(async () => {
      const token=document.querySelector('input[name="_admin_token"]').value;
      const form=new URLSearchParams({_admin_token:token,id:'99999999',name:'missing category',parent_id:'',is_active:'1',description:''});
      const response=await fetch('/admin/categories/save',{method:'POST',credentials:'same-origin',body:form});
      return {status:response.status,body:await response.text()};
    });
    assert.equal(missingCategory.status,404);
    assert.match(missingCategory.body,/دستهٔ مورد ویرایش دیگر وجود ندارد/);
    const missingParent = await page.evaluate(async () => {
      const token=document.querySelector('input[name="_admin_token"]').value;
      const form=new URLSearchParams({_admin_token:token,id:'1',name:'دستهٔ ورودی حفظ‌شده',parent_id:'99999999',is_active:'1',description:'توضیح حفظ‌شده'});
      const response=await fetch('/admin/categories/save',{method:'POST',credentials:'same-origin',body:form});
      return {status:response.status,body:await response.text()};
    });
    assert.equal(missingParent.status,422);
    assert.match(missingParent.body,/دستهٔ والد باید موجود و فعال باشد/);
    assert.match(missingParent.body,/value="دستهٔ ورودی حفظ‌شده"/,'Category input must remain in the form after parent validation failure.');
    assert.match(missingParent.body,/توضیح حفظ‌شده/,'Category description must remain in the form after validation failure.');

    await page.goto(`${base}/admin/categories/1`, { waitUntil: 'networkidle' });
    await page.locator('form[action="/admin/categories/save"]').evaluate(form => {
      const forged=document.createElement('input');forged.type='hidden';forged.name='slug';forged.value='forged-category-slug';form.appendChild(forged);
    });
    await page.locator('form[action="/admin/categories/save"] input[name="is_active"]').uncheck();
    await Promise.all([page.waitForURL(/\/admin\/categories\/save$/), page.locator('form[action="/admin/categories/save"] button[type="submit"]').click()]);
    assert.match(await page.locator('body').innerText(),/زیردسته‌های فعال/,'An active child must prevent parent deactivation and show a form-level conflict.');
    const parentStillVisible = await page.goto(`${base}/category/perfume`, { waitUntil: 'networkidle' });
    assert.equal(parentStillVisible.status(),200);

    await page.goto(`${base}/admin/categories/${childId}`, { waitUntil: 'networkidle' });
    await page.locator('form[action="/admin/categories/save"] input[name="is_active"]').uncheck();
    await Promise.all([page.waitForURL(`${base}/admin/categories`), page.locator('form[action="/admin/categories/save"] button[type="submit"]').click()]);
    await page.goto(`${base}/admin/categories/1`, { waitUntil: 'networkidle' });
    await page.locator('form[action="/admin/categories/save"]').evaluate(form => {
      const forged=document.createElement('input');forged.type='hidden';forged.name='slug';forged.value='forged-category-slug';form.appendChild(forged);
    });
    await page.locator('form[action="/admin/categories/save"] input[name="is_active"]').uncheck();
    await Promise.all([page.waitForURL(`${base}/admin/categories`), page.locator('form[action="/admin/categories/save"] button[type="submit"]').click()]);
    const hiddenProductResponse = await page.goto(`${base}/product/lancome-la-vie-est-belle`, { waitUntil: 'networkidle' });
    assert.equal(hiddenProductResponse.status(),404,'A disabled category product must not resolve by direct URL.');
    await page.goto(`${base}/cart`,{waitUntil:'networkidle'});
    assert.match(await page.locator('body').innerText(),/۲ کالا در سبد شما/,'Hidden items stay in the cart count until the shopper removes them.');
    assert.doesNotMatch(await page.locator('body').innerText(),/ادکلن زنانه لانکوم لا وی است بل|ادکلن شنل کوکو مادموزیل/,'Cart must redact products from a disabled category.');
    assert.match(await page.locator('.cart-summary__total strong').innerText(),/۰ تومان/,'Disabled-category cart lines must not contribute to the total.');
    const hiddenLines=page.locator('.cart-item');
    const protectedLine=hiddenLines.last();
    const protectedId=await protectedLine.locator('input[name="item_id"]').inputValue();
    const cartToken=await protectedLine.locator('input[name="_token"]').first().inputValue();
    const addHidden=await page.evaluate(async token=>{const response=await fetch('/cart/add',{method:'POST',credentials:'same-origin',body:new URLSearchParams({_token:token,product_id:'1',quantity:'1',return_to:'/cart'})});return response.status;},cartToken);
    assert.equal(addHidden,200);
    await page.goto(`${base}/cart`,{waitUntil:'networkidle'});
    assert.match(await page.locator('body').innerText(),/۲ کالا در سبد شما/,'Direct cart-add must not bypass category visibility.');
    const staleHiddenUpdate=await page.evaluate(async ({itemId,token})=>{const response=await fetch('/cart/update',{method:'POST',credentials:'same-origin',body:new URLSearchParams({_token:token,item_id:itemId,quantity:'2',return_to:'/cart'})});return response.status;},{itemId:protectedId,token:cartToken});
    assert.equal(staleHiddenUpdate,200);
    await page.goto(`${base}/cart`,{waitUntil:'networkidle'});
    assert.match(await page.locator('body').innerText(),/۲ کالا در سبد شما/,'Direct edit must not change a retained hidden cart row.');
    await Promise.all([page.waitForNavigation({waitUntil:'networkidle'}),page.locator('.cart-item').first().locator('form[action="/cart/remove"] button').click()]);
    assert.match(await page.locator('body').innerText(),/۱ کالا در سبد شما/,'Explicit removal must remove exactly one hidden line.');

    await page.goto(`${base}/admin/categories/1`,{waitUntil:'networkidle'});
    await page.locator('form[action="/admin/categories/save"] input[name="is_active"]').check();
    await Promise.all([page.waitForURL(`${base}/admin/categories`),page.locator('form[action="/admin/categories/save"] button[type="submit"]').click()]);
    const restoredProductResponse=await page.goto(`${base}/product/lancome-la-vie-est-belle`,{waitUntil:'networkidle'});
    assert.equal(restoredProductResponse.status(),200,'Reactivating category should restore product visibility.');
    const originalCategory=await page.goto(`${base}/category/perfume`,{waitUntil:'networkidle'});
    assert.equal(originalCategory.status(),200,'A forged category slug must not replace the stored slug.');
    const forgedCategory=await page.goto(`${base}/category/forged-category-slug`,{waitUntil:'networkidle'});
    assert.equal(forgedCategory.status(),404);

    await page.goto(`${base}/admin`,  { waitUntil: 'networkidle' });
    assert.match(await page.locator('body').innerText(), /فروش فعلاً بسته است/);

    const guestContext = await browser.newContext();
    const guestPage = await guestContext.newPage();
    await guestPage.goto(`${base}/admin/products`, { waitUntil: 'networkidle' });
    assert.match(new URL(guestPage.url()).pathname, /admin\/login/);
    await guestContext.close();

    await page.goto(`${base}/cart`, { waitUntil: 'networkidle' });
    assert.match(await page.locator('body').innerText(), /ادکلن زنانه لانکوم لا وی است بل/);
    await page.setViewportSize({ width: 390, height: 844 });
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'Guest cart should fit a 390px mobile viewport without page-level horizontal overflow.');

    await page.goto(productUrl, { waitUntil: 'networkidle' });
    assert.equal(
      await page.locator('form.add-to-cart input[name="_token"]').first().inputValue(),
      originalCustomerToken,
      'Admin login changed the customer CSRF token.'
    );

    await page.goto(`${base}/admin`, { waitUntil: 'networkidle' });
    await Promise.all([
      page.waitForURL(`${base}/admin/login`),
      page.locator('form[action="/admin/logout"] button[type="submit"]').first().click(),
    ]);
    const afterLogoutSession = await getSessionId();
    assert.notEqual(afterLogoutSession, adminSession, 'Admin logout did not rotate PHP session ID.');
    await page.goto(`${base}/cart`, { waitUntil: 'networkidle' });
    assert.match(await page.locator('body').innerText(), /ادکلن زنانه لانکوم لا وی است بل/);
    await page.goto(productUrl, { waitUntil: 'networkidle' });
    assert.equal(
      await page.locator('form.add-to-cart input[name="_token"]').first().inputValue(),
      originalCustomerToken,
      'Admin logout changed the customer CSRF token.'
    );

    // Simulate a committed guest-cart rebind whose caller retained the old alias.
    const ambiguousStatus = await page.evaluate(async () => {
      const response = await fetch('/__phase4a/ambiguous-commit', { method: 'POST', credentials: 'same-origin' });
      if (!response.ok) return response.status;
      const payload = await response.json();
      return payload.ok ? response.status : 500;
    });
    assert.equal(ambiguousStatus, 200, 'Could not seed the ambiguous-COMMIT state through the CI-only endpoint.');
    const ambiguousSession = await getSessionId();
    assert.notEqual(ambiguousSession, afterLogoutSession, 'Ambiguous-COMMIT fixture did not rotate the guest session.');
    await page.goto(`${base}/cart`, { waitUntil: 'networkidle' });
    assert.match(await page.locator('body').innerText(), /ادکلن زنانه لانکوم لا وی است بل/);

    const guestTrack = await page.request.get(`${base}/order/track`, { maxRedirects: 0 });
    assert.equal(guestTrack.status(), 302);
    assert.match(guestTrack.headers().location, /\/auth\?return_to=%2Forder%2Ftrack/i);
    await page.goto(`${base}/auth`, { waitUntil: 'networkidle' });
    await page.locator('form.auth-form[action="/auth/login"] input[name="mobile"]').fill(customerMobile);
    await page.locator('form.auth-form[action="/auth/login"] input[name="password"]').fill(customerPassword);
    await Promise.all([
      page.waitForURL(url => url.origin === new URL(base).origin && url.pathname === '/'),
      page.locator('form.auth-form[action="/auth/login"] button[type="submit"]').click(),
    ]);
    const customerTrack = await page.request.get(`${base}/order/track`, { maxRedirects: 0 });
    assert.equal(customerTrack.status(), 302);
    assert.match(customerTrack.headers().location, /\/account\/orders$/);
    await page.goto(`${base}/account`, { waitUntil: 'networkidle' });
    assert.equal(await page.locator('.account-nav a[href="/account/orders"]').innerText(), 'پیگیری سفارش');
    assert.equal(await page.locator('.account-actions a[href="/account/orders"]').innerText(), 'پیگیری سفارش‌ها');
    const reviewOrder = page.locator('.account-order-row').filter({ hasText: 'CI-TRACK-REVIEW' });
    assert.match(await reviewOrder.innerText(), /در حال بررسی رسید/);
    assert.match(await page.locator('.account-order-row').filter({ hasText: 'CI-TRACK-PROCESS' }).innerText(), /در حال آماده‌سازی/);
    const orderHref = await reviewOrder.getAttribute('href');
    await page.locator('.account-actions a[href="/account/orders"]').click();
    assert.equal(await page.locator('h1').innerText(), 'پیگیری سفارش');
    assert.match(await page.locator('.account-heading').innerText(), /شماره سفارش و وضعیت ارسال اینجاست/);
    assert.equal(await page.locator('.account-nav a[aria-current="page"]').innerText(), 'پیگیری سفارش');
    const orderCard = page.locator('.account-order-card').filter({ hasText: 'CI-TRACK-REVIEW' });
    assert.match(await orderCard.innerText(), /در حال بررسی رسید/);
    assert.equal(await orderCard.locator('a').getAttribute('href'), orderHref);
    await orderCard.locator('a').click();
    assert.equal(new URL(page.url()).pathname, orderHref);
    assert.match(await page.locator('h1').innerText(), /جزئیات سفارش/);
    const customerSession = await getSessionId();
    assert.notEqual(customerSession, ambiguousSession, 'Customer login did not rotate the PHP session ID.');
    await page.goto(`${base}/cart`, { waitUntil: 'networkidle' });
    assert.match(
      await page.locator('body').innerText(),
      /ادکلن زنانه لانکوم لا وی است بل/,
      'Guest cart item disappeared after customer login with an ambiguous cart-rebind commit.'
    );
    await page.goto(`${base}/checkout`, { waitUntil: 'networkidle' });
    assert.match(await page.locator('body').innerText(), /به‌زودی/);
    assert.match(await page.locator('body').innerText(), /تا فعال‌شدن روش پرداخت، سفارش ثبت نمی‌شود/);
    assert.equal(await page.locator('button.checkout-submit:not([disabled])').count(), 0, 'Sales must remain closed; checkout cannot submit an order.');
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Checkout fits 390px.');
    assert.ok(await page.evaluate(() => parseFloat(getComputedStyle(document.body).fontSize) <= 14.5), 'Storefront font size.');
    try {
      await page.goto(`${base}/admin/login`, {waitUntil:'networkidle'});
      await page.locator('input[name="username"]').fill(username); await page.locator('input[name="password"]').fill(password);
      await Promise.all([page.waitForURL(`${base}/admin`),page.locator('form[action="/admin/login"] button[type="submit"]').click()]);
      await page.goto(`${base}/admin/settings`, {waitUntil:'networkidle'});
      await page.locator('input[name="sales_enabled"]').check();
      await page.locator('input[name="card_action"][value="replace"]').check();
      await page.locator('input[name="card_number"]').fill('1234567890123456'); await page.locator('input[name="card_owner"]').fill('Test Owner');
      await Promise.all([page.waitForResponse(response => response.url() === `${base}/admin/settings` && response.request().method() === 'POST'),page.locator('form[action="/admin/settings"] button[type="submit"]').click()]);
      await page.goto(`${base}/checkout`, {waitUntil:'networkidle'});
      const mobileBoxes = await page.evaluate(() => {
        const s = document.querySelector('.checkout-summary')?.getBoundingClientRect();
        const m = document.querySelector('.checkout-main-col')?.getBoundingClientRect();
        return { s: s ? { x: s.x, w: s.width } : null, m: m ? { x: m.x, w: m.width } : null, sw: document.documentElement.scrollWidth, iw: window.innerWidth };
      });
      assert.ok(mobileBoxes.sw <= mobileBoxes.iw + 1, 'Active checkout must fit 390px without horizontal overflow.');
      assert.ok(mobileBoxes.s && mobileBoxes.s.x >= 12 && mobileBoxes.s.w >= 340, `Checkout summary should span full mobile width with padding (got ${JSON.stringify(mobileBoxes.s)}).`);
      assert.ok(mobileBoxes.m && mobileBoxes.m.x >= 12 && mobileBoxes.m.w >= 340, `Checkout form should span full mobile width with padding (got ${JSON.stringify(mobileBoxes.m)}).`);
      const shipping=page.locator('[data-shipping-form]'); await page.locator('[data-delivery="ahvaz"]').click();
      assert.equal(await shipping.locator('[name="city"]').inputValue(),'اهواز'); assert.equal(await shipping.locator('[name="postal_code"]').getAttribute('required'),'');
      if (!(await shipping.locator('[data-recipient-details]').evaluate(el => el.open))) await shipping.locator('[data-recipient-details] summary').click();
      await shipping.locator('[name="recipient_name"]').fill('نام گیرنده تست');await shipping.locator('[name="recipient_mobile"]').fill('09123456789');
      await shipping.locator('[name="postal_code"]').fill('1234567890');await shipping.locator('[name="address_line"]').fill('نشانی کامل تست خیابان یک پلاک دو');
      await shipping.locator('button[type="submit"]').click(); await page.locator('[data-step-two]:visible').waitFor();
      assert.equal(new URL(page.url()).pathname,'/checkout'); const receipt=page.locator('[data-receipt-form]'); assert.equal(await receipt.locator('button[type="submit"]').isDisabled(),true);
      await receipt.locator('input[name="receipt"]').setInputFiles({name:'large.jpg',mimeType:'image/jpeg',buffer:Buffer.alloc(1572865)}); assert.match(await page.locator('[data-upload-error]').innerText(),/۱.۵/);
      const token=await receipt.locator('[name="_token"]').inputValue(), previewToken=await receipt.locator('[name="preview_token"]').inputValue();
      const refused=await page.request.post(`${base}/checkout`,{form:{_token:token,preview_token:previewToken},maxRedirects:0});assert.equal(refused.status(),302);assert.match(refused.headers().location,/step=2/);
      await page.goto(`${base}/checkout?step=2`,{waitUntil:'networkidle'});assert.match(await page.locator('body').innerText(),/ابتدا تصویر رسید/);
      await page.locator('[data-receipt-form] input[name="receipt"]').setInputFiles(process.env.PHASE4B_TEST_JPEG);
      await Promise.all([page.waitForURL(/\/order\/success\/GS-/),page.locator('[data-receipt-form] button[type="submit"]').click()]);
      assert.match(await page.locator('body').innerText(),/رسیدت با موفقیت رسید/);
    } finally {
      const result=spawnSync('php',['tests/support/cleanup-phase4f-browser.php'],{encoding:'utf8',env:{...process.env,PHASE4A_TEST_HTTP:'YES'}});
      assert.equal(result.status,0,`CI checkout cleanup failed: ${result.stderr}`);
    }
    console.log('PASS: admin rotations and ambiguous cart-rebind recovery preserve items through customer login; session IDs rotate and customer CSRF survives admin actions.');
  } finally {
    await browser.close();
  }
})().catch(error => {
  console.error(error);
  process.exit(1);
});
