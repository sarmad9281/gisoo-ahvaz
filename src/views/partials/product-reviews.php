<section class="product-reviews" id="reviews" aria-labelledby="reviews-heading">
    <h2 id="reviews-heading">امتیاز و دیدگاه کاربران <?php if ($reviewSummary['count'] > 0): ?><span class="review-count"><?= e(fa_num($reviewSummary['count'])) ?> دیدگاه</span><?php endif; ?></h2>
    <?php if ($reviewSummary['count'] > 0): ?>
    <div class="review-summary">
        <div><strong class="review-summary__average"><?= e(fa_num(number_format($reviewSummary['avg'],1,'.',''))) ?></strong> از ۵<br><?php $starRating=(int)round($reviewSummary['avg']); require __DIR__.'/review-stars.php'; ?><p><?= e(fa_num($reviewSummary['count'])) ?> دیدگاه</p></div>
        <div class="review-bars"><?php foreach ([5,4,3,2,1] as $i): ?><div class="review-bars__row"><span><?= e(fa_num($i)) ?></span><span class="review-bars__track"><span style="width:<?= (int)round(100*$reviewSummary['stars'][$i]/$reviewSummary['count']) ?>%"></span></span><span><?= e(fa_num($reviewSummary['stars'][$i])) ?></span></div><?php endforeach; ?></div>
    </div>
    <?php endif; ?>
    <?php if (empty($reviewUserId)): ?>
        <div class="review-login"><p>برای ثبت امتیاز و دیدگاه، لطفاً وارد حساب کاربری شوید.</p><a class="btn btn--primary" href="<?= e(url('/auth?return_to='.rawurlencode('/product/'.$product['slug'].'#reviews'))) ?>">ورود / ثبت‌نام</a></div>
    <?php else: ?>
        <?php if ($myReview !== null): ?>
            <div class="review-status-banner review-status-banner--<?= e($myReview['status']) ?>" role="status"><?php if ($myReview['status']==='pending'): ?>دیدگاه شما ثبت شده و در انتظار تأیید مدیریت است.<?php elseif ($myReview['status']==='approved'): ?>دیدگاه شما منتشر شده است. در صورت ویرایش، دوباره برای بررسی ارسال می‌شود.<?php else: ?>دیدگاه قبلی شما منتشر نشد. <?php if (!empty($myReview['admin_note'])): ?><?= e($myReview['admin_note']) ?>. <?php endif; ?>می‌توانید آن را ویرایش و دوباره ارسال کنید.<?php endif; ?></div>
        <?php endif; ?>
        <form class="review-form" method="post" action="<?= e(url('/product/'.(int)$product['id'].'/review')) ?>">
            <?= csrf_field() ?>
            <fieldset class="star-picker"><legend>امتیاز شما</legend><div class="star-picker__choices" dir="ltr"><?php for ($i=5;$i>=1;$i--): ?><input type="radio" name="rating" id="review-star-<?= $i ?>" value="<?= $i ?>" required <?= (int)($myReview['rating']??0)===$i?'checked':'' ?>><label for="review-star-<?= $i ?>" title="<?= e(fa_num($i)) ?> ستاره"><span aria-hidden="true">★</span><span class="visually-hidden"><?= e(fa_num($i)) ?> ستاره</span></label><?php endfor; ?></div></fieldset>
            <label for="review-comment">دیدگاه شما</label><textarea id="review-comment" name="comment" minlength="5" maxlength="1000" required rows="4" placeholder="تجربه یا نظر خود درباره این محصول را بنویسید..."><?= e($myReview['comment']??'') ?></textarea>
            <p>پس از تأیید مدیریت، دیدگاه شما همراه با وضعیت خریدتان (خریدار یا خریداری نکرده) نمایش داده می‌شود.</p><button class="btn btn--primary" type="submit"><?= $myReview !== null ? 'ویرایش و ارسال برای بررسی' : 'ثبت دیدگاه' ?></button>
        </form>
    <?php endif; ?>
    <div class="review-list">
        <?php if ($reviews === []): ?><p>هنوز دیدگاهی برای این محصول ثبت نشده است. اولین نفر باشید!</p><?php endif; ?>
        <?php foreach ($reviews as $r): ?><article class="review-card"><div class="review-card__head"><strong><?= e(trim((string)$r['author_name']) ?: 'کاربر گیسو') ?></strong><time><?= e(fa_date($r['created_at'])) ?></time><span class="review-badge <?= (int)$r['is_verified_buyer']===1?'review-badge--buyer':'review-badge--nonbuyer' ?>"><?= (int)$r['is_verified_buyer']===1?'✓ خریدار این محصول':'• خریداری نکرده' ?></span></div><?php $starRating=(int)$r['rating']; require __DIR__.'/review-stars.php'; ?><p><?= nl2br(e($r['comment']),false) ?></p></article><?php endforeach; ?>
    </div>
</section>
