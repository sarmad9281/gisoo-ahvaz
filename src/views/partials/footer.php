<?php
/** Shared contact/footer block. Replace placeholder contact values in settings before launch. */
$instagramCandidate = (string) setting('shop_instagram_url', 'https://instagram.com/');
$mapCandidate = (string) setting('shop_map_url', 'https://maps.google.com/?q=Ahvaz');
$instagramUrl = preg_match('#^https?://#i', $instagramCandidate) === 1 ? $instagramCandidate : 'https://instagram.com/';
$mapUrl = preg_match('#^https?://#i', $mapCandidate) === 1 ? $mapCandidate : 'https://maps.google.com/?q=Ahvaz';
?>
<footer class="site-footer">
    <div class="container">
        <div class="footer-grid">
            <section class="footer-about-block">
                <a class="brand-wordmark brand-wordmark--footer" href="<?= e(url('/')) ?>" aria-label="Gisoo Beauty">
                    <span>Gisoo</span><small>BEAUTY</small>
                </a>
                <h2 class="footer-title">زیبایی، با انتخابی مطمئن</h2>
                <p class="footer-about"><?= e(setting('shop_about', 'گیسو بیوتی، همراه تو برای انتخاب محصولات زیبایی باکیفیت و خریدی مطمئن.')) ?></p>
                <a class="footer-instagram" href="<?= e($instagramUrl) ?>" target="_blank" rel="noopener noreferrer">
                    <span class="footer-instagram__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.5 6.5h.01"/></svg>
                    </span>
                    ما را در اینستاگرام دنبال کنید
                </a>
            </section>

            <section>
                <h2 class="footer-title">دسترسی سریع</h2>
                <ul class="footer-links">
                    <li><a href="<?= e(url('/about')) ?>"><img class="footer-links__icon" src="<?= e(asset('icons/3d/about.svg')) ?>" alt="" aria-hidden="true">درباره ما</a></li>
                    <li><a href="<?= e(url('/contact')) ?>"><img class="footer-links__icon" src="<?= e(asset('icons/3d/support.svg')) ?>" alt="" aria-hidden="true">تماس با ما</a></li>
                    <li><a href="<?= e(url('/faq')) ?>"><img class="footer-links__icon" src="<?= e(asset('icons/3d/faq.svg')) ?>" alt="" aria-hidden="true">سوالات متداول</a></li>
                    <li><a href="<?= e(url('/policy/shipping')) ?>"><img class="footer-links__icon" src="<?= e(asset('icons/3d/truck.svg')) ?>" alt="" aria-hidden="true">راهنمای ارسال</a></li>
                    <li><a href="<?= e(url('/policy/returns')) ?>"><img class="footer-links__icon" src="<?= e(asset('icons/3d/return.svg')) ?>" alt="" aria-hidden="true">بازگشت کالا</a></li>
                </ul>
            </section>

            <section class="footer-contact-block">
                <h2 class="footer-title">ارتباط با گیسو</h2>
                <ul class="footer-contact">
                    <li>
                        <span class="footer-contact__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2A19.8 19.8 0 0 1 3 5.2 2 2 0 0 1 5 3h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L9 10.7a16 16 0 0 0 4.3 4.3l1.2-1.2a2 2 0 0 1 2.1-.5c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 1.9z"/></svg></span>
                        <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', (string) setting('shop_mobile', ''))) ?>"><?= e(setting('shop_mobile', '۰۹۱۲۳۴۵۶۷۸۹')) ?></a>
                    </li>
                    <li>
                        <span class="footer-contact__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg></span>
                        <span><?= e(setting('shop_address', 'اهواز')) ?></span>
                    </li>
                </ul>
                <a class="map-link" href="<?= e($mapUrl) ?>" target="_blank" rel="noopener noreferrer">
                    مشاهده موقعیت روی نقشه
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7M7 7h10v10"/></svg>
                </a>
            </section>
        </div>

        <div class="footer-trust-row">
            <p>خریدی زیبا، با پشتیبانی صمیمی گیسو</p>
            <div class="enamad-placeholder" aria-label="جایگاه نماد اعتماد الکترونیکی">
                <span class="enamad-placeholder__seal" aria-hidden="true">✓</span>
                <span>جایگاه نماد اعتماد</span>
            </div>
        </div>
        <div class="footer-bottom">
            <span>© <?= fa_num(date('Y')) ?> گیسو بیوتی — تمامی حقوق محفوظ است.</span>
            <span>ساخته‌شده با عشق در اهواز</span>
        </div>
    </div>
</footer>
