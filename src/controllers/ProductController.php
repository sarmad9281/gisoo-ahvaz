<?php

declare(strict_types=1);

/**
 * کنترلر صفحه محصول و فهرست همه‌ی محصولات — گیسو بیوتی
 */
final class ProductController extends Controller
{
    public function index(): void
    {
        $basePath = '/products';
        $filterState = CatalogFilter::parse($_GET, true);
        $result = CatalogFilter::search(null, $filterState);
        $products = $result['products'];
        $sort = $filterState['sort'];
        Review::primeSummaries(array_column($products, 'id'));
        ProductVariant::primeCardSummaries(array_column($products, 'id'));
        $this->render('pages/products', [
            'title' => 'همه محصولات | گیسو بیوتی',
            'metaDescription' => 'همه‌ی محصولات آرایشی، بهداشتی، عطر و اکسسوری گیسو بیوتی را یک‌جا ببین و با قیمت و تخفیف روز خرید کن.',
            'canonicalUrl' => url('/products'),
            'products' => $products,
            'sort' => $sort,
            'filterState' => $filterState, 'filterFacets' => $result['facets'], 'baseTotal' => $result['base_total'],
            'activeChips' => CatalogFilter::activeChips($basePath, $filterState, $result['facets']),
            'clearFilterUrl' => CatalogFilter::clearUrl($basePath, $filterState), 'filterBasePath' => $basePath,
            'metaRobots' => ($filterState['has_active'] || $sort !== 'newest') ? 'noindex, follow' : null,
        ]);
    }

    public function show(string $slug): void
    {
        $product = Product::findBySlug($slug);
        if ($product === null) {
            $this->render('pages/404', ['title' => 'محصول پیدا نشد'], 404);
            return;
        }

        $description = trim(strip_tags((string) ($product['short_description'] ?? '')));
        if ($description === '') {
            $description = trim(strip_tags((string) ($product['description'] ?? '')));
        }
        if ($description === '') {
            $description = 'مشاهده و خرید ' . (string) $product['name'] . ' از گیسو بیوتی با ضمانت اصالت کالا.';
        }
        if (function_exists('mb_substr')) {
            $description = mb_substr($description, 0, 160, 'UTF-8');
        } else {
            $characters = preg_match_all('/./us', $description, $matches);
            $description = $characters === false ? substr($description, 0, 160) : implode('', array_slice($matches[0], 0, 160));
        }

        $image = (string) ($product['image'] ?? '');
        $imagePath = (string) (parse_url($image, PHP_URL_PATH) ?: $image);
        $extension = strtolower(pathinfo($imagePath, PATHINFO_EXTENSION));
        if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $image = 'img/hero.jpg';
        }

        $related = Product::related((int) $product['category_id'], (int) $product['id'], 4);
        $productId = (int) $product['id'];
        Review::primeSummaries(array_merge([$productId], array_column($related, 'id')));
        ProductVariant::primeCardSummaries(array_merge([$productId], array_column($related, 'id')));
        $rawUser = $_SESSION['user_id'] ?? null;
        $userId = is_scalar($rawUser) ? filter_var((string) $rawUser, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) : false;
        $this->render('pages/product', [
            'title' => (string) $product['name'] . ' | گیسو بیوتی',
            'metaDescription' => $description,
            'canonicalUrl' => url('/product/' . $slug),
            'ogTitle' => (string) $product['name'],
            'ogType' => 'product',
            'ogImage' => $image,
            'product' => $product,
            'images' => Product::images($product),
            'related' => $related,
            'attributes' => ProductAttribute::forProduct($productId),
            'variants' => ProductVariant::activeForProduct($productId),
            'variantCartQuantities' => Cart::variantQuantitiesForProduct($productId),
            'reviewSummary' => Review::summaryForProduct($productId),
            'reviews' => Review::approvedForProduct($productId),
            'myReview' => $userId !== false ? Review::forUserAndProduct((int) $userId, $productId) : null,
            'reviewUserId' => $userId !== false ? (int) $userId : 0,
        ]);
    }
}
