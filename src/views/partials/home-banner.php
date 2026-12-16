<?php if (is_array($banner ?? null) && !empty($banner['image'])):
    try { $safeBannerLink = HomepageAdmin::normalizeInternalLink($banner['link'] ?? null); } catch (DomainException) { $safeBannerLink = null; }
?>
<section class="container" style="max-width:100%;overflow:hidden;margin-top:20px;margin-bottom:20px">
    <div style="overflow:hidden;border-radius:20px;background:#fff3f7;padding:clamp(10px, 2vw, 18px);max-width:100%">
        <?php if ($safeBannerLink !== null): ?><a href="<?= e(url($safeBannerLink)) ?>" style="display:block;width:100%;max-width:100%;overflow:hidden;border-radius:14px"><?php else: ?><div style="display:block;width:100%;max-width:100%;overflow:hidden;border-radius:14px"><?php endif; ?>
        <img src="<?= e(asset((string)$banner['image'])) ?>" alt="<?= e($banner['title'] ?? '') ?>" style="display:block;width:100%;max-width:100%;height:auto;max-height:min(75vh, 720px);object-fit:contain;margin:0 auto;border-radius:14px">
        <?php if ($safeBannerLink !== null): ?></a><?php else: ?></div><?php endif; ?>
        <?php if (!empty($banner['title'])): ?><h2><?= e($banner['title']) ?></h2><?php endif; ?>
        <?php if (!empty($banner['subtitle'])): ?><p><?= e($banner['subtitle']) ?></p><?php endif; ?>
        <?php if ($safeBannerLink !== null): ?><a class="home-cta" href="<?= e(url($safeBannerLink)) ?>">مشاهده</a><?php endif; ?>
    </div>
</section>
<?php endif; ?>
