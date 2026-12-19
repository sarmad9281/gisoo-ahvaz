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
foreach ([
    'maker_telegram' => ['تلگرام', 'normalizeTelegram', 'icons/3d/telegram.svg'],
    'maker_whatsapp' => ['واتساپ', 'normalizeWhatsApp', 'icons/3d/whatsapp.svg'],
    'maker_instagram' => ['اینستاگرام', 'normalizeInstagram', 'icons/3d/instagram.svg'],
] as $key => [$label, $normalizer, $icon]) {
    $value = setting($key, '');
    $href = is_string($value) ? Support::$normalizer($value) : null;
    if ($href !== null) $makerChannels[] = ['label' => $label, 'href' => $href, 'icon' => $icon];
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
                    <li><a href="<?= e(url('/about')) ?>"><span class="footer-links__icon" aria-hidden="true"><svg class="footer-icon--line" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#E8D4B0" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/></svg></span>درباره ما</a></li>
                    <li><a href="<?= e(url('/contact')) ?>"><span class="footer-links__icon" aria-hidden="true"><img src="<?= e(asset('icons/3d/phone.svg')) ?>" alt="" width="22" height="22"></span>تماس با ما</a></li>
                    <li><a href="<?= e(url('/faq')) ?>"><span class="footer-links__icon" aria-hidden="true"><svg class="footer-icon--line" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#E8D4B0" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16v13H11l-5 3v-3H4z"/><path d="M9 9a3 3 0 1 1 4 3c-1 .5-1 1-1 2m0 3h.01"/></svg></span>سوالات متداول</a></li>
                    <li><a href="<?= e(url('/policy/shipping')) ?>"><span class="footer-links__icon" aria-hidden="true"><svg class="footer-icon--line" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#E8D4B0" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h12v10H3zM15 10h3l3 3v3h-6"/><circle cx="7" cy="18" r="2"/><circle cx="18" cy="18" r="2"/></svg></span>راهنمای ارسال</a></li>
                    <li><a href="<?= e(url('/policy/returns')) ?>"><span class="footer-links__icon" aria-hidden="true"><svg class="footer-icon--line" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#E8D4B0" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10a8 8 0 1 1 2 8M4 5v5h5"/><path d="M10 11h6v6h-6z"/></svg></span>بازگشت کالا</a></li>
                    <li><a href="<?= e(url('/policy/privacy')) ?>"><span class="footer-links__icon" aria-hidden="true"><svg class="footer-icon--line" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#E8D4B0" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3"/></svg></span>حریم خصوصی</a></li>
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
                        <li><span class="footer-contact__icon" aria-hidden="true"><svg class="footer-icon--line" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#E8D4B0" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/></svg></span><a href="<?= e(url('/contact')) ?>">راه‌های ارتباط با ما</a></li>
                    <?php endif; ?>
                </ul>
                <?php if ($address !== '' && $address !== $sampleAddress): ?>
                    <?php if ($hasMapUrl): ?><a class="footer-map map-link" href="<?= e($mapCandidate) ?>" target="_blank" rel="noopener noreferrer"><?php else: ?><div class="footer-map"><?php endif; ?>
                        <svg class="footer-map__art" viewBox="0 0 160 76" role="img" aria-label="نقشه">
                            <path d="M10 48 60 23l35 11 39-17 18 12v10l-56 29-38-12-34 15L10 58z" fill="#654A62"/>
                            <path d="M10 48 60 23l35 11 39-17 18 12-56 29-38-12-34 15z" fill="#EDE1C9"/>
                            <path d="m22 51 39-20 36 11 37-16M51 28l14 20m33-14 13 19M25 56l37-12 36 11 33-17" fill="none" stroke="#BEA6AC" stroke-width="3" stroke-linecap="round"/>
                            <path d="M93 23c0 9-11 20-11 20S71 32 71 23a11 11 0 0 1 22 0z" fill="#C99352" stroke="#F3DAB4" stroke-width="2"/>
                            <circle cx="82" cy="23" r="4" fill="#FFF4DD"/>
                        </svg>
                        <span class="footer-map__address"><?= e($address) ?></span>
                    <?php if ($hasMapUrl): ?></a><?php else: ?></div><?php endif; ?>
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
            <ul class="maker-dialog__list"><?php foreach ($makerChannels as $channel): ?><li><a class="maker-dialog__channel" href="<?= e($channel['href']) ?>" target="_blank" rel="noopener noreferrer"><img src="<?= e(asset($channel['icon'])) ?>" alt="" width="40" height="40"><span><?= e($channel['label']) ?></span></a></li><?php endforeach; ?></ul>
        <?php endif; ?>
        <button type="button" data-maker-close>بستن</button>
    </section>
</div>
