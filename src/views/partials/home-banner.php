<?php
/** @var array<int,array<string,mixed>> $homeBanners */
$bannerSlides = array_values(array_filter($homeBanners ?? [], static fn($item): bool => is_array($item) && is_string($item['image'] ?? null) && trim($item['image']) !== ''));
?>
<?php if ($bannerSlides !== []): ?>
<section class="container home-banners" aria-label="بنرها">
    <div class="home-banners__rail" data-banner-rail tabindex="0" aria-label="بنرهای فروشگاه">
        <?php foreach ($bannerSlides as $index => $banner):
            try { $safeBannerLink = HomepageAdmin::normalizeInternalLink($banner['link'] ?? null); } catch (DomainException) { $safeBannerLink = null; }
        ?>
        <article class="home-banners__slide">
            <?php if ($safeBannerLink !== null): ?><a class="home-banners__media" href="<?= e(url($safeBannerLink)) ?>"><?php else: ?><div class="home-banners__media"><?php endif; ?>
                <img src="<?= e(asset((string)$banner['image'])) ?>" alt="<?= e($banner['title'] ?? '') ?>" <?= $index === 0 ? 'fetchpriority="high"' : 'loading="lazy"' ?>>
            <?php if ($safeBannerLink !== null): ?></a><?php else: ?></div><?php endif; ?>
            <?php if (!empty($banner['title']) || !empty($banner['subtitle'])): ?>
            <div class="home-banners__caption">
                <div class="home-banners__text">
                    <?php if (!empty($banner['title'])): ?><h2><?= e($banner['title']) ?></h2><?php endif; ?>
                    <?php if (!empty($banner['subtitle'])): ?><p><?= e($banner['subtitle']) ?></p><?php endif; ?>
                </div>
                <?php if ($safeBannerLink !== null): ?><a class="home-cta" href="<?= e(url($safeBannerLink)) ?>">مشاهده</a><?php endif; ?>
            </div>
            <?php endif; ?>
        </article>
        <?php endforeach; ?>
    </div>
    <?php if (count($bannerSlides) > 1): ?>
    <div class="home-banners__nav">
        <button type="button" data-banner-prev aria-label="بنر قبلی">→</button>
        <button type="button" data-banner-next aria-label="بنر بعدی">←</button>
    </div>
    <?php endif; ?>
</section>
<?php endif; ?>
