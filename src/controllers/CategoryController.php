<?php

declare(strict_types=1);

/**
 * کنترلر صفحه دسته‌بندی — گیسو بیوتی
 * مسیر: /category/{slug}?sort=newest|cheapest|expensive|popular
 */

final class CategoryController extends Controller
{
    public function show(string $slug): void
    {
        $category = Category::findBySlug($slug);
        if ($category === null) {
            $this->render('pages/404', ['title' => 'دسته‌بندی پیدا نشد'], 404);
            return;
        }

        $basePath = '/category/' . rawurlencode((string)$category['slug']);
        $filterState = CatalogFilter::parse($_GET, false);
        $result = CatalogFilter::search((int)$category['id'], $filterState);
        $products = $result['products'];
        $sort = $filterState['sort'];

        $categoryDescription = trim((string) ($category['description'] ?? ''));
        if ($categoryDescription === '') {
            $categoryDescription = 'محصولات دسته‌ی «' . (string) $category['name'] . '» در گیسو بیوتی.';
        }

        Review::primeSummaries(array_column($products, 'id'));
        ProductVariant::primeCardSummaries(array_column($products, 'id'));
        $this->render('pages/category', [
            'title' => (string) $category['name'] . ' | گیسو بیوتی',
            'metaDescription' => $categoryDescription,
            'canonicalUrl' => url('/category/' . $slug),
            'ogTitle' => (string) $category['name'],
            'category' => $category,
            'products' => $products,
            'sort' => $sort,
            'filterState' => $filterState, 'filterFacets' => $result['facets'], 'baseTotal' => $result['base_total'],
            'activeChips' => CatalogFilter::activeChips($basePath, $filterState, $result['facets']),
            'clearFilterUrl' => CatalogFilter::clearUrl($basePath, $filterState), 'filterBasePath' => $basePath,
            'metaRobots' => ($filterState['has_active'] || $sort !== 'newest') ? 'noindex, follow' : null,
        ]);
    }
}
