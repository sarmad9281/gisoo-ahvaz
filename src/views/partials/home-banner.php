<?php if (is_array($banner ?? null) && !empty($banner['image'])):
    try { $safeBannerLink = HomepageAdmin::normalizeInternalLink($banner['link'] ?? null); } catch (DomainException) { $safeBannerLink = null; }
?>
<section class="container home-banner">
    <div class="home-banner__card">
        <?php if ($safeBannerLink !== null): ?><a class="home-banner__media" href="<?= e(url($safeBannerLink)) ?>"><?php else: ?><div class="home-banner__media"><?php endif; ?>
            <img src="<?= e(asset((string) $banner['image'])) ?>" alt="<?= e($banner['title'] ?? '') ?>" style="object-fit:contain">
        <?php if ($safeBannerLink !== null): ?></a><?php else: ?></div><?php endif; ?>
        <?php if (!empty($banner['title']) || !empty($banner['subtitle'])): ?>
            <div class="home-banner__caption">
                <div class="home-banner__text">
                    <?php if (!empty($banner['title'])): ?><h2><?= e($banner['title']) ?></h2><?php endif; ?>
                    <?php if (!empty($banner['subtitle'])): ?><p><?= e($banner['subtitle']) ?></p><?php endif; ?>
                </div>
                <?php if ($safeBannerLink !== null): ?><a class="home-cta" href="<?= e(url($safeBannerLink)) ?>">مشاهده</a><?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>
