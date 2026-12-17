<header class="admin-head"><div><a class="admin-brand" href="<?= e(url('/admin')) ?>">گیسو بیوتی · مدیریت فروشگاه</a><h1>مدیریت دیدگاه‌ها</h1></div></header>
<?php if (is_string($notice) && $notice !== ''): ?><div class="admin-notice" role="status"><?= e($notice) ?></div><?php endif; ?>
<section class="admin-card">
    <nav class="admin-tabs" aria-label="وضعیت دیدگاه‌ها">
        <?php foreach (['pending'=>'در انتظار تأیید','approved'=>'تأییدشده','rejected'=>'ردشده','all'=>'همه'] as $key=>$label): ?>
        <a class="<?= $status === $key ? 'is-active' : '' ?>" href="<?= e(url('/admin/reviews?status='.$key)) ?>"><?= e($label) ?> (<?= e(fa_num($counts[$key])) ?>)</a>
        <?php endforeach; ?>
    </nav>
</section>
<?php if (!$rows): ?><section class="admin-card">دیدگاهی یافت نشد.</section><?php endif; ?>
<?php foreach ($rows as $row): $rating = max(0, min(5, (int) $row['rating'])); ?>
<section class="admin-card" style="min-width:0;overflow-wrap:anywhere">
    <h2><a href="<?= e(url('/product/'.rawurlencode((string)$row['product_slug']))) ?>" target="_blank" rel="noopener"><?= e($row['product_name']) ?></a></h2>
    <p><?= e(trim((string)$row['user_name']) ?: 'کاربر گیسو') ?> · <span dir="ltr"><?= e($row['user_mobile']) ?></span> · <?= e(fa_datetime($row['created_at'])) ?></p>
    <p><span style="color:#8A4B00"><?= e(str_repeat("★", $rating).str_repeat("☆", 5 - $rating)) ?></span> <?= e(fa_num($row['rating'])) ?> از ۵ · <span class="admin-badge admin-badge--<?= e(['pending'=>'warning','approved'=>'success','rejected'=>'danger'][$row['status']] ?? 'neutral') ?>"><?= e(['pending'=>'در انتظار تأیید','approved'=>'تأییدشده','rejected'=>'ردشده'][$row['status']] ?? '') ?></span></p>
    <p><strong class="review-badge <?= (int)($row['status']==='approved'?$row['is_verified_buyer']:$row['live_verified_buyer']) === 1 ? 'review-badge--buyer' : 'review-badge--nonbuyer' ?>"><?= (int)($row['status']==='approved'?$row['is_verified_buyer']:$row['live_verified_buyer']) === 1 ? '✓ خریدار این محصول' : '• خریداری نکرده' ?></strong> — بررسی خودکار هنگام انتشار انجام می‌شود.</p>
    <p><?= nl2br(e($row['comment']),false) ?></p>
    <?php if (!empty($row['admin_note'])): ?><p>دلیل رد: <?= e($row['admin_note']) ?></p><?php endif; ?>
    <div class="admin-nav">
        <?php if ($row['status'] !== 'approved'): ?><form method="post" action="<?= e(url('/admin/reviews/'.$row['id'].'/approve')) ?>"><?= admin_csrf_field() ?><input type="hidden" name="status" value="<?= e($status) ?>"><button class="admin-button" type="submit">تأیید و انتشار</button></form><?php endif; ?>
        <?php if ($row['status'] !== 'rejected'): ?><form method="post" action="<?= e(url('/admin/reviews/'.$row['id'].'/reject')) ?>"><?= admin_csrf_field() ?><input type="hidden" name="status" value="<?= e($status) ?>"><label>دلیل رد (اختیاری) <input name="admin_note" maxlength="300" class="admin-input"></label><button class="admin-button admin-button--quiet review-reject-button" type="submit">رد دیدگاه</button></form><?php endif; ?>
        <form method="post" action="<?= e(url('/admin/reviews/'.$row['id'].'/delete')) ?>" onsubmit="return confirm('این دیدگاه برای همیشه حذف شود؟')"><?= admin_csrf_field() ?><input type="hidden" name="status" value="<?= e($status) ?>"><button class="admin-button admin-button--danger" type="submit">حذف</button></form>
    </div>
</section>
<?php endforeach; ?>
<nav class="admin-nav" aria-label="صفحات دیدگاه‌ها">
<?php if ($page>1): ?><a class="admin-button" href="<?= e(url('/admin/reviews?status='.$status.'&page='.($page-1))) ?>">صفحه قبل</a><?php endif; ?>
<?php if ($page*20<$counts[$status]): ?><a class="admin-button" href="<?= e(url('/admin/reviews?status='.$status.'&page='.($page+1))) ?>">صفحه بعد</a><?php endif; ?>
</nav>
