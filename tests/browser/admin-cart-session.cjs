const assert = require('node:assert/strict');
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

    await page.goto(`${base}/auth`, { waitUntil: 'networkidle' });
    await page.locator('form.auth-form[action="/auth/login"] input[name="mobile"]').fill(customerMobile);
    await page.locator('form.auth-form[action="/auth/login"] input[name="password"]').fill(customerPassword);
    await Promise.all([
      page.waitForURL(url => url.origin === new URL(base).origin && url.pathname === '/'),
      page.locator('form.auth-form[action="/auth/login"] button[type="submit"]').click(),
    ]);
    const customerSession = await getSessionId();
    assert.notEqual(customerSession, ambiguousSession, 'Customer login did not rotate the PHP session ID.');
    await page.goto(`${base}/cart`, { waitUntil: 'networkidle' });
    assert.match(
      await page.locator('body').innerText(),
      /ادکلن زنانه لانکوم لا وی است بل/,
      'Guest cart item disappeared after customer login with an ambiguous cart-rebind commit.'
    );
    console.log('PASS: admin rotations and ambiguous cart-rebind recovery preserve items through customer login; session IDs rotate and customer CSRF survives admin actions.');
  } finally {
    await browser.close();
  }
})().catch(error => {
  console.error(error);
  process.exit(1);
});
