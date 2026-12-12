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

        $this->render('pages/category', [
            'title'    => (string) $category['name'] . ' | گیسو بیوتی',
            'category' => $category,
            'products' => Product::byCategory((int) $category['id'], $sort),
            'sort'     => $sort,
        ]);
    }
}
