<?php $cardReviewSummary = class_exists(Review::class, false) ? Review::summaryForProduct((int)$product['id']) : ['count'=>0]; ?>
<?php if ($cardReviewSummary['count'] > 0): ?>
<div class="product-rating-mini" aria-label="امتیاز <?= e(fa_num($cardReviewSummary['avg'])) ?> از ۵ از <?= e(fa_num($cardReviewSummary['count'])) ?> دیدگاه"><span class="product-rating-mini__star" aria-hidden="true">★</span><strong><?= e(fa_num(number_format($cardReviewSummary['avg'],1,'.',''))) ?></strong><span>(<?= e(fa_num($cardReviewSummary['count'])) ?>)</span></div>
<?php endif; ?>
