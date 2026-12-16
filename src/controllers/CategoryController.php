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

        $allowedSorts = ['newest', 'cheapest', 'expensive', 'popular'];
        $sort = (string) ($_GET['sort'] ?? 'newest');
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'newest';
        }

        $categoryDescription = trim((string) ($category['description'] ?? ''));
        if ($categoryDescription === '') {
            $categoryDescription = 'محصولات دسته‌ی «' . (string) $category['name'] . '» در گیسو بیوتی.';
        }

        $products = Product::byCategory((int) $category['id'], $sort);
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
        ]);
    }
}
