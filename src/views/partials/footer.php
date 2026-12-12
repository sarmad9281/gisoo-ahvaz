<?php
/** فوتر فروشگاه — گیسو بیوتی */
$footerCategories = Category::allActive();
?>
<footer class="site-footer">
    <div class="container">
        <div class="footer-grid">
            <!-- درباره -->
            <div class="footer-col footer-col--about">
                <a class="logo logo--light" href="<?= e(url('/')) ?>">
                    <span class="logo__mark" aria-hidden="true">
                        <svg viewBox="0 0 48 48" fill="none"><defs><linearGradient id="logoGradF" x1="0" y1="0" x2="48" y2="48"><stop offset="0" stop-color="#F7A8C4"/><stop offset=".55" stop-color="#E84C88"/><stop offset="1" stop-color="#C94F9E"/></linearGradient></defs><rect x="2" y="2" width="44" height="44" rx="14" fill="url(#logoGradF)"/><path d="M24 10l2.2 8.6L35 21l-8.8 2.4L24 32l-2.2-8.6L13 21l8.8-2.4L24 10z" fill="#fff" opacity=".95"/><circle cx="34" cy="33" r="2.4" fill="#FFE3EE"/><circle cx="14" cy="33" r="1.8" fill="#FFE3EE"/></svg>
                    </span>
                    <span class="logo__text">
                        <span class="logo__name">گیسو بیوتی</span>
                        <span class="logo__tag">Gisoo Beauty</span>
                    </span>
                </a>
                <p class="footer-about">
                    فروشگاه تخصصی آرایشی، بهداشتی، عطر و اکسسوری در اهواز؛
                    با محصولات اورجینال، ضمانت اصالت کالا و ارسال سریع داخل اهواز و سراسر کشور.
                </p>
                <div class="footer-social">
                    <a href="#" aria-label="اینستاگرام گیسو بیوتی" rel="noopener">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/></svg>
                    </a>
                    <a href="#" aria-label="تلگرام گیسو بیوتی" rel="noopener">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4 20-7z"/></svg>
                    </a>
                    <a href="#" aria-label="واتساپ گیسو بیوتی" rel="noopener">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                    </a>
                </div>
            </div>

            <!-- دسترسی سریع -->
            <div class="footer-col">
                <h3 class="footer-title">دسترسی سریع</h3>
                <ul class="footer-links">
                    <li><a href="<?= e(url('/about')) ?>">درباره گیسو بیوتی</a></li>
                    <li><a href="<?= e(url('/contact')) ?>">تماس با ما</a></li>
                    <li><a href="<?= e(url('/faq')) ?>">سوالات متداول</a></li>
                    <li><a href="<?= e(url('/order/track')) ?>">پیگیری سفارش</a></li>
                    <li><a href="<?= e(url('/policy/shipping')) ?>">ارسال و تحویل</a></li>
                    <li><a href="<?= e(url('/policy/returns')) ?>">شرایط مرجوعی</a></li>
                    <li><a href="<?= e(url('/policy/privacy')) ?>">حریم خصوصی</a></li>
                </ul>
            </div>

            <!-- دسته‌بندی‌ها -->
            <div class="footer-col">
                <h3 class="footer-title">دسته‌بندی‌ها</h3>
                <ul class="footer-links">
                    <?php foreach ($footerCategories as $cat): ?>
                        <li><a href="<?= e(url('/category/' . $cat['slug'])) ?>"><?= e($cat['name']) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <!-- تماس -->
            <div class="footer-col">
                <h3 class="footer-title">تماس با ما</h3>
                <ul class="footer-contact">
                    <li>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                        <span><?= e(setting('shop_address', 'اهواز')) ?></span>
                    </li>
                    <li>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                        <span><?= e(setting('shop_phone', '۰۶۱-۳۳۳۳۳۳۳۳')) ?></span>
                    </li>
                    <li>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg>
                        <span dir="ltr"><?= e(setting('shop_email', 'info@gisooahvaz.ir')) ?></span>
                    </li>
                </ul>
                <!-- جایگاه نماد اعتماد (اینماد) — در فاز ۵ فعال می‌شود -->
                <div class="footer-trust" aria-label="نماد اعتماد الکترونیکی">
                    <span class="trust-badge">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                        نماد اعتماد
                    </span>
                    <span class="trust-badge">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
                        درگاه امن
                    </span>
                </div>
            </div>
        </div>

        <div class="footer-bottom">
            <p>© <?= fa_num(date('Y')) ?> گیسو بیوتی — تمامی حقوق محفوظ است.</p>
            <p class="footer-bottom__made">ساخته‌شده با ♥ در اهواز</p>
        </div>
    </div>
</footer>
