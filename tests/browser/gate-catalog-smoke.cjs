'use strict';
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
(async () => {
  const base = 'http://127.0.0.1:8129';
  const browser = await chromium.launch({headless: true});
  try {
    const page = await browser.newPage();
    let res = await page.goto(base + '/', {waitUntil: 'networkidle'});
    assert.equal(res.status(), 200);
    const css = await page.locator('link[rel="stylesheet"][href*="/assets/"]').first().getAttribute('href');
    assert.match(new URL(css, base).pathname, /^\/assets\/[a-f0-9]{40}\//);
    assert.equal((await page.request.get(new URL(css, base).href)).status(), 200);
    await page.goto(base + '/admin/login', {waitUntil: 'networkidle'});
    await page.locator('input[name="username"]').fill(process.env.PHASE4A_ADMIN_USERNAME);
    await page.locator('input[name="password"]').fill(process.env.PHASE4A_ADMIN_PASSWORD);
    await Promise.all([page.waitForURL(base + '/admin'), page.locator('form[action="/admin/login"] button[type="submit"]').click()]);
    await page.goto(base + '/admin/products/1', {waitUntil: 'networkidle'});
    await page.locator('input[name="main_image"]').setInputFiles(process.env.PHASE4B_TEST_PNG);
    await Promise.all([page.waitForURL(base + '/admin/products'), page.locator('button[name="image_action"][value="keep"]').click()]);
    await page.goto(base + '/admin/products/1', {waitUntil: 'networkidle'});
    const src = await page.locator('img[alt="ادکلن زنانه لانکوم لا وی است بل"]').first().getAttribute('src');
    assert.match(new URL(src, base).pathname, /^\/uploads\/products\/[a-f0-9]{64}\.jpg$/);
    res = await page.request.get(new URL(src, base).href);
    assert.equal(res.status(), 200);
    assert.match(res.headers()['content-type'], /image\/jpeg/);
    assert.equal((await page.request.get(base + '/uploads/products/not-image.php')).status(), 404);
    console.log('PASS synthetic gate + native PHP + MariaDB + browser: catalog image upload, shared serving and pinned assets');
  } finally { await browser.close(); }
})().catch(e => { console.error(e); process.exit(1); });
