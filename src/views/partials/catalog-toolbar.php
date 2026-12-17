<div class="toolbar">
    <?php if ($showFilters): ?><button type="button" class="catalog-filter-trigger" data-filter-open aria-expanded="false" aria-controls="catalogFilterDrawer"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 7h10m4 0h2M4 17h2m4 0h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/></svg> فیلترها <?php if ($activeChips): ?><small><?= e(fa_num(count($activeChips))) ?></small><?php endif; ?></button><?php endif; ?>
    <span class="toolbar__count"><?= e(fa_num(count($products))) ?> محصول</span>
    <form class="toolbar__sort" method="get" action="<?= e(url($filterBasePath)) ?>">
        <?php foreach (CatalogFilter::hiddenInputs($filterState, ['sort']) as $input): ?><input type="hidden" name="<?= e($input['name']) ?>" value="<?= e($input['value']) ?>"><?php endforeach; ?>
        <label for="<?= e($sortId) ?>">مرتب‌سازی:</label><select name="sort" id="<?= e($sortId) ?>" onchange="this.form.submit()">
        <?php foreach ($sortOptions as $value=>$label): ?><option value="<?= e($value) ?>" <?= $sort === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
    </form>
</div>
<?php if ($activeChips): ?><div class="catalog-chips" aria-label="فیلترهای فعال"><?php foreach ($activeChips as $chip): ?><a class="catalog-chip" href="<?= e(url($chip['remove_url'])) ?>" aria-label="<?= e($chip['remove_aria']) ?>"><span><?= e($chip['label']) ?></span><span class="catalog-chip__x" aria-hidden="true">×</span></a><?php endforeach; ?><a class="catalog-chips__clear" href="<?= e(url($clearFilterUrl)) ?>">پاک کردن همه</a></div><?php endif; ?>
