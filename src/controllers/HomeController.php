<?php

declare(strict_types=1);

/**
 * کنترلر صفحه خانه — گیسو بیوتی
 */

final class HomeController extends Controller
{
    public function index(): void
    {
        $rawQuery = $_GET['q'] ?? '';
        $searchQuery = is_string($rawQuery) ? trim($rawQuery) : '';
        $searchQuery = preg_replace('/[\x00-\x1F\x7F]/', '', $searchQuery) ?? '';
        if (function_exists('mb_substr')) {
            $searchQuery = mb_substr($searchQuery, 0, 100, 'UTF-8');
        } else {
            $searchQuery = substr($searchQuery, 0, 300);
        }

        $isSearching = $searchQuery !== '';
        $this->render('pages/home', [
            'title'           => $isSearching ? 'جستجو برای «' . $searchQuery . '» | گیسو بیوتی' : 'گیسو بیوتی | فروشگاه آرایشی، بهداشتی، عطر و اکسسوری',
            'categories'      => Category::allActive(),
            'featured'        => $isSearching ? [] : Product::featured(8),
            'newest'          => $isSearching ? [] : Product::newest(8),
            'searchQuery'     => $searchQuery,
            'searchResults'   => $isSearching ? Product::search($searchQuery) : [],
            'heroBanner'      => Banner::byPosition('hero'),
            'promoBanner'     => Banner::byPosition('promo'),
        ]);
    }
}
