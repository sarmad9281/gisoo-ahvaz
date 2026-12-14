const assert = require('node:assert/strict');
const { chromium } = require('playwright');

(async () => {
  const base = (process.env.PHASE4A_BASE_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');
  const username = process.env.PHASE4A_ADMIN_USERNAME;
  const password = process.env.PHASE4A_ADMIN_PASSWORD;
  if (!username || !password) throw new Error('Synthetic CI admin credentials are missing from the environment.');

  const browser = await chromium.launch({ headless: true });
  try {
    const context = await browser.newContext();
    const page = await context.newPage();
    const productUrl = `${base}/product/lancome-la-vie-est-belle`;
    await page.goto(productUrl, { waitUntil: 'networkidle' });
    await page.locator('form.add-to-cart button[type="submit"]').first().waitFor();
    const originalCustomerToken = await page.locator('form.add-to-cart input[name="_token"]').first().inputValue();
    await page.locator('form.add-to-cart button[type="submit"]').first().click();
    await page.waitForLoadState('networkidle');
    await page.goto(`${base}/cart`, { waitUntil: 'networkidle' });
    assert.match(await page.locator('body').innerText(), /ادکلن زنانه لانکوم لا وی است بل/);

    const cookieName = process.env.PHP_SESSION_NAME || 'PHPSESSID';
    const getSessionId = async () => {
      const cookie = (await context.cookies(base)).find(item => item.name === cookieName);
      assert.ok(cookie && cookie.value, 'PHP session cookie is missing.');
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
    const adminSession = await getSessionId();
    assert.notEqual(adminSession, guestSession, 'Admin login did not rotate PHP session ID.');
    await page.goto(`${base}/cart`, { waitUntil: 'networkidle' });
    assert.match(await page.locator('body').innerText(), /ادکلن زنانه لانکوم لا وی است بل/);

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
    console.log('PASS: browser guest cart survives admin login/logout; PHP session rotates; customer CSRF remains stable.');
  } finally {
    await browser.close();
  }
})().catch(error => {
  console.error(error);
  process.exit(1);
});
