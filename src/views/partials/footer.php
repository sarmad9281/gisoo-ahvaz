<?php
/** Public footer contacts come only from the validated owner support settings. */
$supportChannels = [];
foreach (Support::channels() as $channel) {
    $supportChannels[$channel['key']] = $channel;
}
$footerText = static function (string $key, string $fallback): string {
    $value = setting($key, '');
    $value = is_string($value) ? trim($value) : '';
    return $value !== '' ? $value : $fallback;
};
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
$hasMapUrl = Support::validMapUrl($mapCandidate) && $mapCandidate !== 'https://maps.google.com/?q=Ahvaz';
?>
<footer class="site-footer">
    <div class="container">
        <div class="footer-grid">
            <section class="footer-about-block">
                <a class="brand-wordmark brand-wordmark--footer" href="<?= e(url('/')) ?>" aria-label="Gisoo Beauty">
                    <span>Gisoo</span><small>BEAUTY</small>
                </a>
                <h2 class="footer-title"><?= e($footerText('footer_slogan', 'زیبایی، با انتخابی مطمئن')) ?></h2>
                <p class="footer-about"><?= e($footerText('shop_about', 'گیسو بیوتی، فروشگاه آنلاین محصولات زیبایی و مراقبتی با انتخابی مطمئن.')) ?></p>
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
                    <li><a href="<?= e(url('/about')) ?>"><span class="footer-links__icon" aria-hidden="true"><img src="<?= e(asset('icons/3d/about.svg')) ?>" alt="" width="22" height="22"></span>درباره ما</a></li>
                    <li><a href="<?= e(url('/contact')) ?>"><span class="footer-links__icon" aria-hidden="true"><img src="<?= e(asset('icons/3d/phone.svg')) ?>" alt="" width="22" height="22"></span>تماس با ما</a></li>
                    <li><a href="<?= e(url('/faq')) ?>"><span class="footer-links__icon" aria-hidden="true"><img src="<?= e(asset('icons/3d/faq.svg')) ?>" alt="" width="22" height="22"></span>سوالات متداول</a></li>
                    <li><a href="<?= e(url('/policy/shipping')) ?>"><span class="footer-links__icon" aria-hidden="true"><img src="<?= e(asset('icons/3d/truck.svg')) ?>" alt="" width="22" height="22"></span>راهنمای ارسال</a></li>
                    <li><a href="<?= e(url('/policy/returns')) ?>"><span class="footer-links__icon" aria-hidden="true"><img src="<?= e(asset('icons/3d/return.svg')) ?>" alt="" width="22" height="22"></span>بازگشت کالا</a></li>
                    <li><a href="<?= e(url('/policy/privacy')) ?>"><span class="footer-links__icon" aria-hidden="true"><img src="<?= e(asset('icons/3d/lock.svg')) ?>" alt="" width="22" height="22"></span>حریم خصوصی</a></li>
                </ul>
            </section>

            <section class="footer-contact-block">
                <h2 class="footer-title">ارتباط با گیسو</h2>
                <ul class="footer-contact">
                    <?php if (isset($supportChannels['phone'])): ?>
                        <li>
                            <span class="footer-contact__icon" aria-hidden="true"><img src="<?= e(asset('icons/3d/phone.svg')) ?>" alt="" width="22" height="22"></span>
                            <a href="<?= e($supportChannels['phone']['href']) ?>"><?= e(fa_num(substr($supportChannels['phone']['href'], 4))) ?></a>
                        </li>
                    <?php endif; ?>
                    <?php if (isset($supportChannels['whatsapp'])): ?>
                        <li>
                            <span class="footer-contact__icon" aria-hidden="true"><img src="<?= e(asset('icons/3d/whatsapp.svg')) ?>" alt="" width="22" height="22"></span>
                            <a href="<?= e($supportChannels['whatsapp']['href']) ?>" target="_blank" rel="noopener noreferrer">گفتگو در واتساپ</a>
                        </li>
                    <?php endif; ?>
                    <?php if (!isset($supportChannels['phone']) && !isset($supportChannels['whatsapp'])): ?>
                        <li><span class="footer-contact__icon" aria-hidden="true"><img src="<?= e(asset('icons/3d/about.svg')) ?>" alt="" width="22" height="22"></span><a href="<?= e(url('/contact')) ?>">راه‌های ارتباط با ما</a></li>
                    <?php endif; ?>
                    <?php if ($address !== '' && $address !== $sampleAddress): ?>
                        <li>
                            <span class="footer-contact__icon" aria-hidden="true"><img src="<?= e(asset('icons/3d/support.svg')) ?>" alt="" width="22" height="22"></span>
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
            <p><?= e($footerText('footer_trust', 'خرید مطمئن همراه با پشتیبانی گیسو بیوتی')) ?></p>
            <?php if ((string) setting('footer_enamad_visible', '0') === '1'): ?><div class="footer-enamad" aria-label="نماد اعتماد"></div><?php endif; ?>
        </div>
        <div class="footer-bottom">
            <span>© <?= e(fa_year()) ?> گیسو بیوتی — <?= e($footerText('footer_copyright', 'تمامی حقوق محفوظ است.')) ?></span>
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
