<?php
/** Public footer contacts come only from the validated owner support settings. */
$supportChannels = [];
foreach (Support::channels() as $channel) {
    $supportChannels[$channel['key']] = $channel;
}
$taglineValue = setting('footer_tagline', '');
$tagline = is_string($taglineValue) ? trim($taglineValue) : '';
if ($tagline === '') $tagline = 'ساخته‌شده با عشق در اهواز';
$makerChannels = [];
foreach (['maker_telegram' => ['تلگرام', 'normalizeTelegram'], 'maker_whatsapp' => ['واتساپ', 'normalizeWhatsApp'], 'maker_instagram' => ['اینستاگرام', 'normalizeInstagram']] as $key => [$label, $normalizer]) {
    $value = setting($key, '');
    $href = is_string($value) ? Support::$normalizer($value) : null;
    if ($href !== null) $makerChannels[$label] = $href;
}
$address = trim((string) setting('shop_address', ''));
$sampleAddress = 'اهواز، خیابان نادری، مجتمع تجاری گیسو، طبقه همکف';
$mapCandidate = trim((string) setting('shop_map_url', ''));
$hasMapUrl = preg_match('#^https?://#i', $mapCandidate) === 1 && $mapCandidate !== 'https://maps.google.com/?q=Ahvaz';
?>
<footer class="site-footer">
    <div class="container">
        <div class="footer-grid">
            <section class="footer-about-block">
                <a class="brand-wordmark brand-wordmark--footer" href="<?= e(url('/')) ?>" aria-label="Gisoo Beauty">
                    <span>Gisoo</span><small>BEAUTY</small>
                </a>
                <h2 class="footer-title">زیبایی، با انتخابی مطمئن</h2>
                <p class="footer-about"><?= e(setting('shop_about', 'گیسو بیوتی، فروشگاه آنلاین محصولات زیبایی و مراقبتی با انتخابی مطمئن.')) ?></p>
                <?php if (isset($supportChannels['instagram'])): ?>
                    <a class="footer-instagram" href="<?= e($supportChannels['instagram']['href']) ?>" target="_blank" rel="noopener noreferrer">
                        <span class="footer-instagram__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.5 6.5h.01"/></svg>
                        </span>
                        ما را در اینستاگرام دنبال کنید
                    </a>
                <?php endif; ?>
            </section>

            <section>
                <h2 class="footer-title">دسترسی سریع</h2>
                <ul class="footer-links">
                    <li><a href="<?= e(url('/about')) ?>"><svg class="footer-links__icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/></svg>درباره ما</a></li>
                    <li><a href="<?= e(url('/contact')) ?>"><svg class="footer-links__icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v12H8l-4 3zM8 9h8M8 13h5"/></svg>تماس با ما</a></li>
                    <li><a href="<?= e(url('/faq')) ?>"><svg class="footer-links__icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M9 9a3 3 0 1 1 4 3c-1 .5-1 1-1 2m0 3h.01"/></svg>سوالات متداول</a></li>
                    <li><a href="<?= e(url('/policy/shipping')) ?>"><svg class="footer-links__icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h12v10H3zM15 10h3l3 3v3h-6M7 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM18 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4z"/></svg>راهنمای ارسال</a></li>
                    <li><a href="<?= e(url('/policy/returns')) ?>"><svg class="footer-links__icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10a8 8 0 1 1 2 8M4 5v5h5"/></svg>بازگشت کالا</a></li>
                    <li><a href="<?= e(url('/policy/privacy')) ?>"><svg class="footer-links__icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3"/></svg>حریم خصوصی</a></li>
                </ul>
            </section>

            <section class="footer-contact-block">
                <h2 class="footer-title">ارتباط با گیسو</h2>
                <ul class="footer-contact">
                    <?php if (isset($supportChannels['phone'])): ?>
                        <li>
                            <span class="footer-contact__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2A19.8 19.8 0 0 1 3 5.2 2 2 0 0 1 5 3h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L9 10.7a16 16 0 0 0 4.3 4.3l1.2-1.2a2 2 0 0 1 2.1-.5c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 1.9z"/></svg></span>
                            <a href="<?= e($supportChannels['phone']['href']) ?>"><?= e(fa_num(substr($supportChannels['phone']['href'], 4))) ?></a>
                        </li>
                    <?php endif; ?>
                    <?php if (isset($supportChannels['whatsapp'])): ?>
                        <li>
                            <span class="footer-contact__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20.5 11.5a8.5 8.5 0 0 1-12.6 7.4L3 20l1.2-4.6A8.5 8.5 0 1 1 20.5 11.5Z"/><path d="M8.5 8.3c.4-.7.8-.5 1.1-.1l.7 1c.2.3.1.6-.1.9l-.5.6c.5 1 1.3 1.8 2.3 2.3l.6-.5c.3-.2.6-.3.9-.1l1 .7c.4.3.6.7-.1 1.1-.5.3-1.1.4-1.7.2-2.6-.8-4.7-2.9-5.5-5.5-.2-.6-.1-1.2.2-1.7Z"/></svg></span>
                            <a href="<?= e($supportChannels['whatsapp']['href']) ?>" target="_blank" rel="noopener noreferrer">گفتگو در واتساپ</a>
                        </li>
                    <?php endif; ?>
                    <?php if (!isset($supportChannels['phone']) && !isset($supportChannels['whatsapp'])): ?>
                        <li><span class="footer-contact__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/></svg></span><a href="<?= e(url('/contact')) ?>">راه‌های ارتباط با ما</a></li>
                    <?php endif; ?>
                    <?php if ($address !== '' && $address !== $sampleAddress): ?>
                        <li>
                            <span class="footer-contact__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg></span>
                            <span><?= e($address) ?></span>
                        </li>
                    <?php endif; ?>
                </ul>
                <?php if ($hasMapUrl): ?>
                    <a class="map-link" href="<?= e($mapCandidate) ?>" target="_blank" rel="noopener noreferrer">
                        مشاهده موقعیت روی نقشه
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7M7 7h10v10"/></svg>
                    </a>
                <?php endif; ?>
            </section>
        </div>

        <div class="footer-trust-row">
            <p>خرید مطمئن همراه با پشتیبانی گیسو بیوتی</p>
            <div class="footer-enamad" aria-label="نماد اعتماد"></div>
        </div>
        <div class="footer-bottom">
            <span>© <?= e(fa_year()) ?> گیسو بیوتی — تمامی حقوق محفوظ است.</span>
            <span class="footer-tagline"><?= e($tagline) ?></span>
            <button type="button" class="footer-maker" data-maker-open aria-haspopup="dialog" aria-controls="maker-dialog" aria-expanded="false">ساخته‌شده توسط SARMAD</button>
        </div>
    </div>
</footer>

<div class="maker-overlay" data-maker-overlay hidden>
    <section class="maker-dialog" id="maker-dialog" role="dialog" aria-modal="true" aria-labelledby="maker-title" tabindex="-1">
        <h2 id="maker-title">ارتباط با سازنده</h2>
        <?php if ($makerChannels === []): ?>
            <p>راه‌های ارتباطی به‌زودی اینجا قرار می‌گیرد.</p>
        <?php else: ?>
            <ul><?php foreach ($makerChannels as $label => $href): ?><li><a href="<?= e($href) ?>" target="_blank" rel="noopener noreferrer"><?= e($label) ?></a></li><?php endforeach; ?></ul>
        <?php endif; ?>
        <button type="button" data-maker-close>بستن</button>
    </section>
</div>
