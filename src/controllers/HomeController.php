<?php

declare(strict_types=1);

/** کنترلر صفحه خانه و محتوای اسکرول‌پذیر آن */
final class HomeController extends Controller
{
    public function index(): void
    {
        $rawQuery = $_GET['q'] ?? '';
        $searchQuery = is_string($rawQuery) ? trim($rawQuery) : '';
        $searchQuery = preg_replace('/[\x00-\x1F\x7F]/', '', $searchQuery) ?? '';
        $searchQuery = function_exists('mb_substr')
            ? mb_substr($searchQuery, 0, 100, 'UTF-8')
            : substr($searchQuery, 0, 300);

        $isSearching = $searchQuery !== '';
        $deals = HomepageContent::deals(8);
        $newest = Product::newest(10);
        $searchResults = $isSearching ? Product::search($searchQuery, 30) : [];
        Review::primeSummaries(array_column(array_merge($deals, $newest, $searchResults), 'id'));
        ProductVariant::primeCardSummaries(array_column(array_merge($deals, $newest, $searchResults), 'id'));
        $this->render('pages/home', [
            'title' => $isSearching
                ? 'جستجو برای «' . $searchQuery . '» | گیسو بیوتی'
                : 'گیسو بیوتی | فروشگاه آرایشی، بهداشتی و عطر',
            'canonicalUrl' => $searchQuery === '' ? url('/') : null,
            'ogUrl' => $searchQuery === '' ? null : false,
            'categories' => Category::allActive(),
            'homeBanners' => $isSearching ? [] : Banner::activeAll(),
            'highlights' => HomepageContent::highlights(),
            'deals' => $deals,
            'homeBrands' => $isSearching ? [] : Banner::brands(),
            'newest' => $newest,
            'searchQuery' => $searchQuery,
            'searchResults' => $searchResults,
            'isAuthenticated' => !empty($_SESSION['user_id']),
        ]);
    }
}
