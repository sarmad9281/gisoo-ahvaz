<?php
$supportFabChannels = Support::channels();
?>
<?php if ($supportFabChannels !== []): ?>
    <div class="support-fab" data-support-fab>
        <button class="support-fab__toggle" type="button" aria-expanded="false" aria-controls="supportFabMenu" aria-label="راه‌های ارتباط با پشتیبانی">
            <img class="support-fab__toggle-icon" src="<?= e(asset('icons/3d/support.svg')) ?>" alt="" aria-hidden="true">
            <span class="support-fab__close-icon" aria-hidden="true">×</span>
        </button>
        <div class="support-fab__menu" id="supportFabMenu" hidden>
            <?php foreach ($supportFabChannels as $channel): ?>
                <a class="support-fab__item support-fab__item--<?= e($channel['key']) ?>" href="<?= e($channel['href']) ?>" aria-label="<?= e($channel['label']) ?>"<?php if ($channel['key'] !== 'phone'): ?> target="_blank" rel="noopener noreferrer"<?php endif; ?>>
                    <img src="<?= e(asset('icons/3d/' . $channel['icon'])) ?>" alt="" aria-hidden="true">
                </a>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>
