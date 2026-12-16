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

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(`${base}/admin/products`, { waitUntil: 'networkidle' });
    assert.match(await page.locator('h1').innerText(), /محصولات/);
    await page.goto(`${base}/admin/categories`, { waitUntil: 'networkidle' });
    assert.match(await page.locator('h1').innerText(), /دسته/);
    await page.goto(`${base}/admin/products/new`, { waitUntil: 'networkidle' });
    assert.ok(await page.locator('input[name="inventory_version"]').count());
    const csrfFailure = await page.evaluate(async () => (await fetch('/admin/categories/save', { method: 'POST', credentials: 'same-origin' })).status);
    assert.equal(csrfFailure, 419, 'Catalogue mutations must reject missing CSRF tokens.');

    const productEditUrl = `${base}/admin/products/1`;
    const duplicateProduct = await context.newPage();
    await duplicateProduct.goto(`${base}/admin/products/new`, { waitUntil: 'networkidle' });
    await duplicateProduct.locator('input[name="name"]').fill('CI duplicate SKU should not persist');
    await duplicateProduct.locator('select[name="category_id"]').selectOption('1');
    await duplicateProduct.locator('input[name="sku"]').fill('PRF-001');
    await duplicateProduct.locator('input[name="price_toman"]').fill('100');
    await duplicateProduct.locator('input[name="stock"]').fill('1');
    await Promise.all([duplicateProduct.waitForURL(`${base}/admin/products`), duplicateProduct.locator('form[action="/admin/products/save"] button[type="submit"]').click()]);
    assert.match(await duplicateProduct.locator('body').innerText(), /SKU یا شناسهٔ یکتا تکراری است/);
    await duplicateProduct.goto(`${base}/admin/products/new`, { waitUntil: 'networkidle' });
    const invalidStockResponse = await duplicateProduct.evaluate(async () => {
      const token = document.querySelector('input[name="_admin_token"]').value;
      const body = new URLSearchParams({ _admin_token: token, id: '0', name: 'invalid stock fixture', category_id: '1', sku: 'CI-INVALID-STOCK', price_toman: '100', stock: '-1' });
      const response = await fetch('/admin/products/save', { method: 'POST', credentials: 'same-origin', body });
      return { status: response.status, body: await response.text() };
    });
    assert.equal(invalidStockResponse.status, 200);
    await duplicateProduct.goto(`${base}/admin/products?q=CI-INVALID-STOCK`, { waitUntil: 'networkidle' });
    assert.equal(await duplicateProduct.locator('tbody tr').count(), 0, 'Negative stock input must not create a product.');
    assert.equal(await duplicateProduct.locator('input[type="file"]').count(), 0, 'Uploads must remain unavailable until secure image processing is verified.');
    await duplicateProduct.close();

    const staleEditor = await context.newPage();
    await staleEditor.goto(productEditUrl, { waitUntil: 'networkidle' });
    for (const stock of [0, 1, 2, 3, 4]) {
      await page.goto(productEditUrl, { waitUntil: 'networkidle' });
      if (stock === 0) await page.locator('form[action="/admin/products/save"]').evaluate(form => {
        const forged = document.createElement('input'); forged.type = 'hidden'; forged.name = 'slug'; forged.value = 'attacker-forged-slug'; form.appendChild(forged);
      });
      await page.locator('form[action="/admin/products/save"] input[name="stock"]').fill(String(stock));
      await Promise.all([
        page.waitForURL(`${base}/admin/products`),
        page.locator('form[action="/admin/products/save"] button[type="submit"]').click(),
      ]);
      await page.goto(`${base}/product/lancome-la-vie-est-belle`, { waitUntil: 'networkidle' });
      const detail = await page.locator('.product-info__meta').innerText();
      if (stock === 0) assert.match(detail, /ناموجود/);
      else if (stock <= 3) assert.match(detail, new RegExp(`فقط ${['','۱','۲','۳'][stock]} عدد موجود`));
      else assert.doesNotMatch(detail, /فقط [۰-۹]+ عدد موجود/);
      await page.goto(`${base}/products`, { waitUntil: 'networkidle' });
      const productCard = page.locator('.product-card').filter({ hasText: 'ادکلن زنانه لانکوم لا وی است بل' }).first();
      if (stock > 0 && stock <= 3) assert.match(await productCard.innerText(), new RegExp(`فقط ${['','۱','۲','۳'][stock]} عدد موجود`));
      else assert.doesNotMatch(await productCard.innerText(), /فقط [۰-۹]+ عدد موجود/);
      if (stock === 0) assert.match(await productCard.innerText(), /ناموجود/);
      await page.goto(`${base}/`, { waitUntil: 'networkidle' });
      const homeCard = page.locator('.home-product-card').filter({ hasText: 'ادکلن زنانه لانکوم لا وی است بل' }).first();
      if (stock > 0 && stock <= 3) assert.match(await homeCard.innerText(), new RegExp(`فقط ${['','۱','۲','۳'][stock]} عدد موجود`));
      else assert.doesNotMatch(await homeCard.innerText(), /فقط [۰-۹]+ عدد موجود/);
      if (stock === 0) {
        assert.match(await homeCard.innerText(), /ناموجود/);
        const forgedSlug = await page.goto(`${base}/product/attacker-forged-slug`, { waitUntil: 'networkidle' });
        assert.equal(forgedSlug.status(), 404, 'Submitted slug tampering must be ignored by the server.');
      }
    }
    await page.goto(productEditUrl, { waitUntil: 'networkidle' });
    await page.locator('form[action="/admin/products/save"] input[name="stock"]').fill('1');
    await Promise.all([page.waitForURL(`${base}/admin/products`), page.locator('form[action="/admin/products/save"] button[type="submit"]').click()]);
    await staleEditor.locator('form[action="/admin/products/save"] input[name="stock"]').fill('2');
    await Promise.all([staleEditor.waitForURL(`${base}/admin/products`), staleEditor.locator('form[action="/admin/products/save"] button[type="submit"]').click()]);
    assert.match(await staleEditor.locator('body').innerText(), /تعارض ویرایش/);
    await staleEditor.close();
    await page.goto(productEditUrl, { waitUntil: 'networkidle' });
    await page.locator('form[action="/admin/products/save"] input[name="stock"]').fill('8');
    await Promise.all([page.waitForURL(`${base}/admin/products`), page.locator('form[action="/admin/products/save"] button[type="submit"]').click()]);

    await page.goto(`${base}/admin/categories/1`, { waitUntil: 'networkidle' });
    await page.locator('form[action="/admin/categories/save"]').evaluate(form => {
      const forged = document.createElement('input'); forged.type = 'hidden'; forged.name = 'slug'; forged.value = 'forged-category-slug'; form.appendChild(forged);
    });
    await page.locator('form[action="/admin/categories/save"] input[name="is_active"]').uncheck();
    await Promise.all([page.waitForURL(`${base}/admin/categories`), page.locator('form[action="/admin/categories/save"] button[type="submit"]').click()]);
    const hiddenProductResponse = await page.goto(`${base}/product/lancome-la-vie-est-belle`, { waitUntil: 'networkidle' });
    assert.equal(hiddenProductResponse.status(), 404, 'A disabled category product must not resolve by direct URL.');
    await page.goto(`${base}/cart`, { waitUntil: 'networkidle' });
    assert.doesNotMatch(await page.locator('body').innerText(), /ادکلن زنانه لانکوم لا وی است بل/, 'Guest cart must not reveal products from disabled categories.');
    await page.goto(`${base}/admin/categories/1`, { waitUntil: 'networkidle' });
    await page.locator('form[action="/admin/categories/save"] input[name="is_active"]').check();
    await Promise.all([page.waitForURL(`${base}/admin/categories`), page.locator('form[action="/admin/categories/save"] button[type="submit"]').click()]);
    const restoredProductResponse = await page.goto(`${base}/product/lancome-la-vie-est-belle`, { waitUntil: 'networkidle' });
    assert.equal(restoredProductResponse.status(), 200, 'Reactivating category should restore product visibility.');
    const originalCategory = await page.goto(`${base}/category/perfume`, { waitUntil: 'networkidle' });
    assert.equal(originalCategory.status(), 200, 'A forged category slug must not replace the stored slug.');
    const forgedCategory = await page.goto(`${base}/category/forged-category-slug`, { waitUntil: 'networkidle' });
    assert.equal(forgedCategory.status(), 404);

    await page.goto(`${base}/admin`,  { waitUntil: 'networkidle' });
    assert.match(await page.locator('body').innerText(), /همیشه بسته است/);

    const guestContext = await browser.newContext();
    const guestPage = await guestContext.newPage();
    await guestPage.goto(`${base}/admin/products`, { waitUntil: 'networkidle' });
    assert.match(new URL(guestPage.url()).pathname, /admin\/login/);
    await guestContext.close();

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
