<?php
/**
 * کارت دسته‌بندی با آیکن ۳بعدی — گیسو بیوتی
 * متغیر ورودی: $category (آرایه دسته)
 */
$image = (string) ($category['image'] ?? 'icons/3d/perfume.svg');
?>
<a class="category-card reveal" href="<?= e(url('/category/' . $category['slug'])) ?>">
    <span class="category-card__icon">
        <img src="<?= e(asset($image)) ?>" alt="<?= e($category['name']) ?>" loading="lazy">
    </span>
    <span class="category-card__name"><?= e($category['name']) ?></span>
    <span class="category-card__desc"><?= e($category['description'] ?? '') ?></span>
    <span class="category-card__cta">
        مشاهده محصولات
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
    </span>
</a>
