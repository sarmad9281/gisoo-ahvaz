<?php
/** @var array<int, array{key:string,label:string,href:string,icon:string}> $channels */
$channelCopy = [
    'phone' => ['title' => 'تماس تلفنی', 'subtitle' => '', 'cta' => 'تماس بگیر'],
    'whatsapp' => ['title' => 'واتساپ', 'subtitle' => 'گفتگوی متنی سریع با پشتیبانی', 'cta' => 'شروع گفتگو'],
    'instagram' => ['title' => 'اینستاگرام', 'subtitle' => 'صفحه‌ی گیسو در اینستاگرام', 'cta' => 'مشاهده‌ی صفحه'],
];
?>
<section class="page-shell contact-page">
    <div class="container">
        <header class="page-head">
            <span class="page-eyebrow">همیشه در دسترس</span>
            <h1 class="page-title">با گیسو در ارتباط باش</h1>
            <p class="page-intro">برای مشاوره‌ی خرید، پیگیری سفارش یا هر پرسش دیگری، از راه‌های زیر با ما در تماس باش.</p>
        </header>

        <?php if ($channels !== []): ?>
            <div class="contact-grid">
                <?php foreach ($channels as $channel): ?>
                    <?php $copy = $channelCopy[$channel['key']] ?? null; if ($copy === null) continue; ?>
                    <a class="contact-card" href="<?= e($channel['href']) ?>" aria-label="<?= e($copy['title']) ?>: <?= e($copy['cta']) ?>"<?php if ($channel['key'] !== 'phone'): ?> target="_blank" rel="noopener noreferrer"<?php endif; ?>>
                        <span class="contact-card__art"><img src="<?= e(asset('icons/3d/' . $channel['icon'])) ?>" alt="" aria-hidden="true" width="54" height="54"></span>
                        <span class="contact-card__title"><?= e($copy['title']) ?></span>
                        <span class="contact-card__subtitle"><?php if ($channel['key'] === 'phone'): ?><?= e(fa_num(substr($channel['href'], 4))) ?><?php else: ?><?= e($copy['subtitle']) ?><?php endif; ?></span>
                        <span class="contact-card__cta"><?= e($copy['cta']) ?><span aria-hidden="true">←</span></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state contact-empty">
                <span class="page-eyebrow">پشتیبانی گیسو</span>
                <p>راه‌های ارتباطی به‌زودی در این صفحه قرار می‌گیرد.</p>
                <a class="btn btn--primary" href="<?= e(url('/')) ?>">بازگشت به فروشگاه</a>
            </div>
        <?php endif; ?>
    </div>
</section>
