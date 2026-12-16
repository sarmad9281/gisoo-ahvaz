<div class="catalog-filter-overlay" id="catalogFilterOverlay" hidden></div>
<aside class="catalog-filters" id="catalogFilterDrawer" aria-label="فیلتر محصولات">
<form method="get" action="<?= e(url($filterBasePath)) ?>" data-catalog-filter-form>
    <?php if ($sort !== 'newest'): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><?php endif; ?>
    <div class="catalog-filters__head"><strong>فیلترها</strong><button type="button" data-filter-close aria-label="بستن فیلترها">×</button><?php if ($activeChips): ?><a href="<?= e(url($clearFilterUrl)) ?>">پاک کردن همه</a><?php endif; ?></div>
    <div class="catalog-filters__body">
        <label class="filter-option"><input type="checkbox" name="in_stock" value="1" <?= $filterState['in_stock'] ? 'checked' : '' ?>><span>فقط کالاهای موجود</span></label>
        <label class="filter-option"><input type="checkbox" name="on_sale" value="1" <?= $filterState['on_sale'] ? 'checked' : '' ?>><span>فقط کالاهای تخفیف‌دار</span></label>
        <?php if ($filterFacets['categories']): ?><details class="filter-group" open><summary>دسته‌بندی</summary><div class="filter-options<?= count($filterFacets['categories']) > 6 ? ' filter-options--long' : '' ?>">
        <?php foreach ($filterFacets['categories'] as $facet): ?><label class="filter-option"><input type="checkbox" name="category[]" value="<?= e($facet['slug']) ?>" <?= in_array($facet['slug'],$filterState['categories'],true)?'checked':'' ?>><span><?= e($facet['name']) ?></span><small><?= e(fa_num($facet['count'])) ?></small></label><?php endforeach; ?></div></details><?php endif; ?>
        <?php if ($filterFacets['brands']): ?><details class="filter-group" open><summary>برند</summary><div class="filter-options<?= count($filterFacets['brands']) > 6 ? ' filter-options--long' : '' ?>">
        <?php foreach ($filterFacets['brands'] as $facet): ?><label class="filter-option"><input type="checkbox" name="brand[]" value="<?= e($facet['value']) ?>" <?= in_array($facet['value'],$filterState['brands'],true)?'checked':'' ?>><span><?= e($facet['value']) ?></span><small><?= e(fa_num($facet['count'])) ?></small></label><?php endforeach; ?></div></details><?php endif; ?>
        <?php if ($baseTotal > 0 || $filterState['min_price'] !== null || $filterState['max_price'] !== null): ?><details class="filter-group" open><summary>محدوده قیمت</summary><div class="filter-price__row">
            <?php foreach (['min_price'=>'از (تومان)','max_price'=>'تا (تومان)'] as $key=>$label): $hint=$filterFacets['price'][$key === 'min_price' ? 'min' : 'max']; ?><label><?= e($label) ?><input type="text" inputmode="numeric" dir="ltr" autocomplete="off" name="<?= e($key) ?>" value="<?= e($filterState[$key] ?? '') ?>" placeholder="<?= $hint === null ? '' : e(fa_num(number_format($hint))) ?>"></label><?php endforeach; ?>
        </div></details><?php endif; ?>
        <?php foreach ($filterFacets['attributes'] as $i=>$group): ?><details class="filter-group" <?= $i<2 || !empty($filterState['attributes'][$group['name']]) ? 'open' : '' ?>><summary><?= e($group['name']) ?></summary><div class="filter-options<?= count($group['values'])>6 ? ' filter-options--long' : '' ?>">
            <?php foreach ($group['values'] as $option): ?><label class="filter-option"><input type="checkbox" name="attr[<?= e($group['name']) ?>][]" value="<?= e($option['value']) ?>" <?= in_array($option['value'],$filterState['attributes'][$group['name']] ?? [],true)?'checked':'' ?>><span><?= e($option['value']) ?></span><small><?= e(fa_num($option['count'])) ?></small></label><?php endforeach; ?>
        </div></details><?php endforeach; ?>
    </div>
    <div class="catalog-filters__foot"><button class="btn btn--primary" type="submit">اعمال فیلتر</button><?php if ($activeChips): ?><a href="<?= e(url($clearFilterUrl)) ?>">پاک کردن همه</a><?php endif; ?></div>
</form>
</aside>
