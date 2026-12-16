<?php if (is_array($banner ?? null) && !empty($banner['image'])):
    try { $safeBannerLink = HomepageAdmin::normalizeInternalLink($banner['link'] ?? null); } catch (DomainException) { $safeBannerLink = null; }
?>
<section class="container" style="max-width:100%;overflow:hidden;margin-top:20px;margin-bottom:20px">
    <div style="overflow:hidden;border-radius:20px;background:#fff3f7;padding:18px;max-width:100%">
        <img src="<?= e(asset((string)$banner['image'])) ?>" alt="" style="display:block;width:100%;max-width:100%;max-height:400px;object-fit:cover;border-radius:14px">
        <h2><?= e($banner['title'] ?? '') ?></h2>
        <?php if (!empty($banner['subtitle'])): ?><p><?= e($banner['subtitle']) ?></p><?php endif; ?>
        <?php if ($safeBannerLink !== null): ?><a class="home-cta" href="<?= e(url($safeBannerLink)) ?>">مشاهده</a><?php endif; ?>
    </div>
</section>
<?php endif; ?>
