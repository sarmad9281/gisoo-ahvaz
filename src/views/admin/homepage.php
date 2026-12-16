<header class="admin-head"><h1>محتوای صفحه اصلی</h1><a class="admin-button admin-button--quiet" href="<?= e(url('/admin')) ?>">بازگشت</a></header>
<?php if (is_string($notice) && $notice !== ''): ?><p class="admin-alert" role="alert"><?= e($notice) ?></p><?php endif; ?>
<nav class="admin-nav"><?php foreach (['banners'=>'بنرها','highlights'=>'هایلایت‌ها و استوری‌ها','deals'=>'تخفیف‌های ویژه'] as $key=>$label): ?><a class="admin-button <?= $tab === $key ? '' : 'admin-button--quiet' ?>" href="<?= e(url('/admin/homepage?tab='.$key)) ?>"><?= e($label) ?></a><?php endforeach; ?></nav>
<section class="admin-card"><a class="admin-button" href="<?= e(url('/admin/homepage/'.$tab.'/new')) ?>">افزودن</a>
<?php if ($tab==='deals'): ?><p>قیمت فروش از «قیمت با تخفیف» خود محصول خوانده می‌شود تا قیمت صفحه اصلی و سبد خرید همیشه یکسان باشد.</p><?php endif; ?>
<?php if (!$rows): ?><p>موردی ثبت نشده است.</p><?php endif; ?>
<?php foreach ($rows as $row): ?><article class="admin-card" style="overflow-wrap:anywhere">
<?php if ($tab!=='deals'): ?><img src="<?= e(asset((string)$row[$tab==='banners'?'image':'cover_image'])) ?>" alt="" style="width:120px;max-width:100%;height:80px;object-fit:cover;border-radius:8px"><?php endif; ?>
<h2><?= e($row[$tab==='deals'?'product_name':'title']) ?></h2>
<p><?= e(!(int)$row['is_active'] ? 'غیرفعال' : (!empty($row['not_started']) ? 'شروع نشده' : (!empty($row['is_expired']) ? 'منقضی شده' : 'فعال'))) ?> · ترتیب: <?= e(fa_num((int)$row['sort_order'])) ?><?php if ($tab==='highlights'): ?> · تعداد اسلاید: <?= e(fa_num((int)$row['stories_count'])) ?><?php endif; ?></p>
<?php if ($tab==='deals'): ?><p><?php if (!(int)$row['product_is_active']): ?>محصول غیرفعال · <?php endif; ?><?php if ((int)$row['stock']<=0): ?>ناموجود · <?php endif; ?><?php if ((int)$row['sale_price_toman']<=0 || (int)$row['sale_price_toman'] >= (int)$row['price_toman']): ?>بدون قیمت تخفیف<?php endif; ?></p><?php endif; ?>
<div class="admin-actions"><a class="admin-button" href="<?= e(url('/admin/homepage/'.$tab.'/'.$row['id'])) ?>">ویرایش</a>
<?php foreach (['toggle'=>((int)$row['is_active']?'غیرفعال':'فعال'),'delete'=>'حذف'] as $action=>$label): ?><form method="post" action="<?= e(url('/admin/homepage/'.$tab.'/'.$row['id'].'/'.$action)) ?>" <?= $action==='delete' ? 'onsubmit="return confirm(\'حذف شود؟\')"' : '' ?>><?= admin_csrf_field() ?><button class="admin-button admin-button--quiet"><?= e($label) ?></button></form><?php endforeach; ?></div></article><?php endforeach; ?></section>
