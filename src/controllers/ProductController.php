<?php

declare(strict_types=1);

/**
 * کنترلر صفحه محصول — گیسو بیوتی
 * مسیر: /product/{slug}
 */

final class ProductController extends Controller
{
    public function show(string $slug): void
    {
        $product = Product::findBySlug($slug);
        if ($product === null) {
            $this->render('pages/404', ['title' => 'محصول پیدا نشد'], 404);
            return;
        }

        $this->render('pages/product', [
            'title'    => (string) $product['name'] . ' | گیسو بیوتی',
            'product'  => $product,
            'images'   => Product::images($product),
            'related'  => Product::related((int) $product['category_id'], (int) $product['id'], 4),
        ]);
    }
}
